<?php

namespace App\Services;

use App\Models\OptionChainSnapshot;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

class OptionChainAnalyticsService
{
    private const RETENTION_DAYS = 90;

    private const IMPLIED_VOLATILITY_RISK_FREE_RATE = 0.06;

    /**
     * @param  list<array{symbol: string, strike: float, side: string, oi: float|null, ltp: float|null, volume: float|null, iv: float|null}>  $contracts
     * @param  array{strike: float, oi: float}|null  $support
     * @param  array{strike: float, oi: float}|null  $resistance
     * @param  array<string, mixed>|null  $underlyingMarketData
     * @return array{
     *     contracts: array<string, array{oi_change: float|null, premium_change: float|null, volume_change: float|null, iv_percent: float|null, buildup: string|null}>,
     *     five_minute_change_oi: array{calls: float|null, puts: float|null},
     *     option_buildup: array{calls: array<string, int>, puts: array<string, int>},
     *     implied_volatility: array{average_atm_percent: float|null, change_points: float|null},
     *     volume_analysis: array<string, float|int|null>,
     *     market_bias: string,
     *     market_state: string,
     *     breakout_confirmation: array{status: string, level: float|null},
     *     market_condition: array<string, mixed>,
     *     support_resistance_shift: array{support: float|null, resistance: float|null},
     *     sampled_at: string
     * }
     */
    public function recordAndAnalyze(
        string $underlying,
        string $expiry,
        float $spot,
        array $contracts,
        ?array $support,
        ?array $resistance,
        ?array $underlyingMarketData = null,
        ?float $futuresOi = null,
    ): array {
        $timezone = (string) config('angelone.timezone');
        $now = CarbonImmutable::now($timezone);
        $sampleSlot = $now->startOfMinute()->subMinutes($now->minute % 5);
        $sampleSlotUtc = $sampleSlot->utc();
        $sessionStartUtc = $now->startOfDay()->utc();
        $isTradingSession = $this->isTradingSession($now);
        $previous = $isTradingSession ? OptionChainSnapshot::query()
            ->where('underlying', $underlying)
            ->where('expiry', $expiry)
            ->where('sample_slot', '>=', $sessionStartUtc->toDateTimeString())
            ->where('sample_slot', '<', $sampleSlotUtc->toDateTimeString())
            ->latest('sample_slot')
            ->first() : null;

        $contractData = $this->normalizeContracts($contracts, $spot, $expiry, $now);
        $previousContracts = $this->contractsBySymbol($previous?->contracts ?? []);
        $currentContracts = $this->contractsBySymbol($contractData);
        $contractAnalysis = [];
        $buildupCounts = [
            'calls' => $this->emptyBuildupCounts(),
            'puts' => $this->emptyBuildupCounts(),
        ];
        $buildupWeights = [
            'calls' => $this->emptyBuildupWeights(),
            'puts' => $this->emptyBuildupWeights(),
        ];
        $oiChanges = ['calls' => 0.0, 'puts' => 0.0];
        $oiCoverage = ['available' => 0, 'total' => count($contractData)];

        foreach ($currentContracts as $symbol => $contract) {
            $side = $contract['side'] === 'ce' ? 'calls' : 'puts';
            $oldContract = $previousContracts[$symbol] ?? null;
            $oiChange = $this->difference($contract['oi'], $oldContract['oi'] ?? null);
            $premiumChange = $this->difference($contract['ltp'], $oldContract['ltp'] ?? null);
            $volumeChange = $this->volumeDifference($contract['volume'], $oldContract['volume'] ?? null);
            $classification = $this->classifyBuildup($oiChange, $premiumChange);

            if ($contract['oi'] !== null) {
                $oiCoverage['available']++;
            }

            if ($oiChange !== null) {
                $oiChanges[$side] += $oiChange;
            }

            if ($classification !== null) {
                $buildupCounts[$side][$classification]++;
                $buildupWeights[$side][$classification] += abs((float) $oiChange);
            }

            $contractAnalysis[$symbol] = [
                'oi_change' => $oiChange,
                'premium_change' => $premiumChange,
                'volume_change' => $volumeChange,
                'iv_percent' => $contract['iv_percent'],
                'buildup' => $classification,
            ];
        }

        $hasCompleteCurrentOi = $oiCoverage['available'] === $oiCoverage['total'] && $oiCoverage['total'] > 0;
        $hasCompletePreviousOi = $hasCompleteCurrentOi
            && $previous !== null
            && $previous->oi_contracts_available === $previous->oi_contracts_total
            && $previous->oi_contracts_total === $oiCoverage['total'];
        $callOi = $this->sumForSide($currentContracts, 'ce', 'oi');
        $putOi = $this->sumForSide($currentContracts, 'pe', 'oi');
        $callVolume = $this->sumForSide($currentContracts, 'ce', 'volume', true);
        $putVolume = $this->sumForSide($currentContracts, 'pe', 'volume', true);
        $callVolumeChange = $this->volumeDifference($callVolume, $previous?->call_volume);
        $putVolumeChange = $this->volumeDifference($putVolume, $previous?->put_volume);
        $volumeAnalysis = $this->volumeAnalysis($callVolume, $putVolume, $callVolumeChange, $putVolumeChange);
        $volumeAnalysis += $this->optionVolumeRelativeStrength(
            $underlying,
            $expiry,
            $sampleSlotUtc,
            $callVolumeChange,
            $putVolumeChange,
        );
        $previousVolumePcr = $this->previousIntervalVolumePcr(
            $underlying,
            $expiry,
            $previous,
            $sessionStartUtc,
        );
        $volumeAnalysis['volume_pcr_change'] = $volumeAnalysis['volume_pcr'] !== null && $previousVolumePcr !== null
            ? $volumeAnalysis['volume_pcr'] - $previousVolumePcr
            : null;
        $averageAtmIv = $this->averageAtmImpliedVolatility($contractData, $spot);
        $previousAverageAtmIv = $this->averageAtmImpliedVolatility($previous?->contracts ?? [], $previous?->spot);
        $marketBias = $this->marketBias($buildupCounts, $buildupWeights, $hasCompletePreviousOi);
        $previousSupport = $previous?->support_strike;
        $previousResistance = $previous?->resistance_strike;
        $marketState = $this->marketState($marketBias, $buildupCounts, $hasCompletePreviousOi);
        $underlyingMarketData ??= [];
        $futuresOiChange = $this->difference($futuresOi, $previous?->futures_oi);
        $underlyingCandle = $underlyingMarketData['current_candle'] ?? null;
        $futuresPriceChange = is_array($underlyingCandle) && is_numeric($underlyingCandle['close'] ?? null)
            ? $this->difference((float) $underlyingCandle['close'], $previous?->underlying_close)
            : null;
        $futuresBuildup = is_numeric($underlyingCandle['volume'] ?? null)
            && (float) $underlyingCandle['volume'] > 0
            ? $this->classifyBuildup($futuresOiChange, $futuresPriceChange)
            : null;
        $marketCondition = $this->marketCondition(
            $underlyingMarketData,
            $spot,
            $buildupCounts,
            $futuresBuildup,
            $futuresOiChange,
            $averageAtmIv !== null && $previousAverageAtmIv !== null
                ? $averageAtmIv - $previousAverageAtmIv
                : null,
            $volumeAnalysis,
            $support['strike'] ?? null,
            $resistance['strike'] ?? null,
        );
        $breakout = $marketCondition['breakout_confirmation'];
        $nowUtc = $now->utc();
        $attributes = [
            'underlying' => $underlying,
            'expiry' => $expiry,
            'sample_slot' => $sampleSlotUtc->toDateTimeString(),
            'sampled_at' => $nowUtc->toDateTimeString(),
            'spot' => $spot,
            'call_oi' => $hasCompleteCurrentOi ? $callOi : null,
            'put_oi' => $hasCompleteCurrentOi ? $putOi : null,
            'pcr' => $hasCompleteCurrentOi && $callOi > 0 ? $putOi / $callOi : null,
            'call_volume' => $callVolume,
            'put_volume' => $putVolume,
            'average_atm_iv' => $averageAtmIv,
            'support_strike' => $support['strike'] ?? null,
            'resistance_strike' => $resistance['strike'] ?? null,
            'oi_contracts_available' => $oiCoverage['available'],
            'oi_contracts_total' => $oiCoverage['total'],
            'market_bias' => $marketBias,
            'market_state' => $marketState,
            'underlying_open' => $underlyingCandle['open'] ?? null,
            'underlying_high' => $underlyingCandle['high'] ?? null,
            'underlying_low' => $underlyingCandle['low'] ?? null,
            'underlying_close' => $underlyingCandle['close'] ?? null,
            'underlying_volume' => $underlyingCandle['volume'] ?? null,
            'underlying_vwap' => $underlyingMarketData['vwap'] ?? null,
            'underlying_rvol' => $underlyingMarketData['rvol'] ?? null,
            'underlying_rvol_sessions' => $underlyingMarketData['rvol_sessions'] ?? 0,
            'futures_oi' => $futuresOi,
            'futures_oi_change' => $futuresOiChange,
            'futures_buildup' => $futuresBuildup,
            'market_decision' => $marketCondition['decision'],
            'breakout_status' => $breakout['status'],
            'contracts' => json_encode($contractData, JSON_THROW_ON_ERROR),
            'updated_at' => $nowUtc,
            'created_at' => $nowUtc,
        ];

        if ($isTradingSession) {
            OptionChainSnapshot::query()->upsert(
                [$attributes],
                ['underlying', 'expiry', 'sample_slot'],
                [
                    'sampled_at',
                    'spot',
                    'call_oi',
                    'put_oi',
                    'pcr',
                    'call_volume',
                    'put_volume',
                    'average_atm_iv',
                    'support_strike',
                    'resistance_strike',
                    'oi_contracts_available',
                    'oi_contracts_total',
                    'market_bias',
                    'market_state',
                    'underlying_open',
                    'underlying_high',
                    'underlying_low',
                    'underlying_close',
                    'underlying_volume',
                    'underlying_vwap',
                    'underlying_rvol',
                    'underlying_rvol_sessions',
                    'futures_oi',
                    'futures_oi_change',
                    'futures_buildup',
                    'market_decision',
                    'breakout_status',
                    'contracts',
                    'updated_at',
                ],
            );

            $this->pruneExpiredSnapshots($now);
        }

        return [
            'contracts' => $contractAnalysis,
            'five_minute_change_oi' => $hasCompletePreviousOi
                ? ['calls' => $oiChanges['calls'], 'puts' => $oiChanges['puts']]
                : ['calls' => null, 'puts' => null],
            'option_buildup' => $buildupCounts,
            'implied_volatility' => [
                'average_atm_percent' => $averageAtmIv,
                'change_points' => $averageAtmIv !== null && $previousAverageAtmIv !== null
                    ? $averageAtmIv - $previousAverageAtmIv
                    : null,
            ],
            'volume_analysis' => $volumeAnalysis,
            'market_bias' => $marketBias,
            'market_state' => $marketState,
            'breakout_confirmation' => $breakout,
            'market_condition' => $marketCondition,
            'support_resistance_shift' => [
                'support' => $this->levelShift($support['strike'] ?? null, $previousSupport),
                'resistance' => $this->levelShift($resistance['strike'] ?? null, $previousResistance),
            ],
            'sampled_at' => $now->toIso8601String(),
        ];
    }

    /**
     * @return array{underlying: string, expiry: string, days: int, horizon_minutes: int, signals: int, evaluated: int, skipped: int, correct: int, accuracy_percent: float|null, average_spot_change_percent: float|null, outcomes: array{up: int, down: int, flat: int}}
     */
    public function backtest(string $underlying, string $expiry, int $days, int $horizonMinutes): array
    {
        $timezone = (string) config('angelone.timezone');
        $from = CarbonImmutable::now($timezone)->subDays($days - 1)->startOfDay()->utc();
        $records = OptionChainSnapshot::query()
            ->where('underlying', $underlying)
            ->where('expiry', $expiry)
            ->where('sampled_at', '>=', $from->toDateTimeString())
            ->orderBy('sampled_at')
            ->get(['sampled_at', 'spot', 'market_bias']);

        $signals = 0;
        $evaluated = 0;
        $correct = 0;
        $outcomes = ['up' => 0, 'down' => 0, 'flat' => 0];
        $spotChanges = [];
        $recordCount = $records->count();
        $futureIndex = 0;

        for ($index = 0; $index < $recordCount; $index++) {
            $signal = $records[$index];

            if (! in_array($signal->market_bias, ['bullish', 'bearish'], true)) {
                continue;
            }

            $signals++;
            $targetTime = $signal->sampled_at->addMinutes($horizonMinutes);
            $futureIndex = max($futureIndex, $index + 1);

            while ($futureIndex < $recordCount
                && $records[$futureIndex]->sampled_at->lessThan($targetTime)) {
                $futureIndex++;
            }

            $future = $futureIndex < $recordCount
                && $records[$futureIndex]->sampled_at->lessThanOrEqualTo($targetTime->addMinutes(2))
                ? $records[$futureIndex]
                : null;

            if ($future === null || $signal->spot <= 0) {
                continue;
            }

            $evaluated++;
            $changePercent = (($future->spot - $signal->spot) / $signal->spot) * 100;
            $spotChanges[] = $changePercent;
            $outcome = $changePercent > 0.05 ? 'up' : ($changePercent < -0.05 ? 'down' : 'flat');
            $outcomes[$outcome]++;
            $correct += ($signal->market_bias === 'bullish' && $outcome === 'up')
                || ($signal->market_bias === 'bearish' && $outcome === 'down')
                ? 1
                : 0;
        }

        return [
            'underlying' => $underlying,
            'expiry' => $expiry,
            'days' => $days,
            'horizon_minutes' => $horizonMinutes,
            'signals' => $signals,
            'evaluated' => $evaluated,
            'skipped' => $signals - $evaluated,
            'correct' => $correct,
            'accuracy_percent' => $evaluated > 0 ? ($correct / $evaluated) * 100 : null,
            'average_spot_change_percent' => $spotChanges !== []
                ? array_sum($spotChanges) / count($spotChanges)
                : null,
            'outcomes' => $outcomes,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function history(string $underlying, string $expiry, int $days, int $limit = 288): array
    {
        $from = CarbonImmutable::now((string) config('angelone.timezone'))
            ->subDays($days - 1)
            ->startOfDay()
            ->utc();
        $records = OptionChainSnapshot::query()
            ->where('underlying', $underlying)
            ->where('expiry', $expiry)
            ->where('sampled_at', '>=', $from->toDateTimeString())
            ->orderByDesc('sampled_at')
            ->limit($limit)
            ->get([
                'sampled_at',
                'spot',
                'call_oi',
                'put_oi',
                'pcr',
                'call_volume',
                'put_volume',
                'average_atm_iv',
                'support_strike',
                'resistance_strike',
                'market_bias',
                'market_state',
                'underlying_close',
                'underlying_volume',
                'underlying_vwap',
                'underlying_rvol',
                'market_decision',
                'breakout_status',
            ])
            ->reverse()
            ->values();

        return $records->map(fn (OptionChainSnapshot $record): array => [
            'sampled_at' => $record->sampled_at
                ->timezone((string) config('angelone.timezone'))
                ->toIso8601String(),
            'spot' => $record->spot,
            'call_oi' => $record->call_oi,
            'put_oi' => $record->put_oi,
            'pcr' => $record->pcr,
            'call_volume' => $record->call_volume,
            'put_volume' => $record->put_volume,
            'average_atm_iv' => $record->average_atm_iv,
            'support' => $record->support_strike,
            'resistance' => $record->resistance_strike,
            'market_bias' => $record->market_bias,
            'market_state' => $record->market_state,
            'underlying_close' => $record->underlying_close,
            'underlying_volume' => $record->underlying_volume,
            'underlying_vwap' => $record->underlying_vwap,
            'underlying_rvol' => $record->underlying_rvol,
            'market_decision' => $record->market_decision,
            'breakout_status' => $record->breakout_status,
        ])->all();
    }

    /**
     * @param  list<array{symbol: string, strike: float, side: string, oi: float|null, ltp: float|null, volume: float|null, iv: float|null}>  $contracts
     * @return list<array{symbol: string, strike: float, side: string, oi: float|null, ltp: float|null, volume: float|null, iv_percent: float|null}>
     */
    private function normalizeContracts(array $contracts, float $spot, string $expiry, CarbonImmutable $now): array
    {
        return array_map(function (array $contract) use ($spot, $expiry, $now): array {
            $ivPercent = is_numeric($contract['iv'] ?? null) && (float) $contract['iv'] > 0
                ? (float) $contract['iv']
                : $this->estimateImpliedVolatility(
                    (string) $contract['side'],
                    $spot,
                    (float) $contract['strike'],
                    $contract['ltp'],
                    $expiry,
                    $now,
                );

            return [
                'symbol' => (string) $contract['symbol'],
                'strike' => (float) $contract['strike'],
                'side' => (string) $contract['side'],
                'oi' => is_numeric($contract['oi'] ?? null) ? (float) $contract['oi'] : null,
                'ltp' => is_numeric($contract['ltp'] ?? null) ? (float) $contract['ltp'] : null,
                'volume' => is_numeric($contract['volume'] ?? null) ? (float) $contract['volume'] : null,
                'iv_percent' => $ivPercent,
            ];
        }, $contracts);
    }

    /**
     * @param  list<array<string, mixed>>  $contracts
     * @return array<string, array<string, mixed>>
     */
    private function contractsBySymbol(array $contracts): array
    {
        $bySymbol = [];

        foreach ($contracts as $contract) {
            if (is_string($contract['symbol'] ?? null)) {
                $bySymbol[$contract['symbol']] = $contract;
            }
        }

        return $bySymbol;
    }

    /**
     * @return array<string, int>
     */
    private function emptyBuildupCounts(): array
    {
        return [
            'long_buildup' => 0,
            'short_buildup' => 0,
            'short_covering' => 0,
            'long_unwinding' => 0,
        ];
    }

    /**
     * @return array<string, float>
     */
    private function emptyBuildupWeights(): array
    {
        return [
            'long_buildup' => 0.0,
            'short_buildup' => 0.0,
            'short_covering' => 0.0,
            'long_unwinding' => 0.0,
        ];
    }

    /**
     * @return array{
     *     calls: float|null,
     *     puts: float|null,
     *     change: float|null,
     *     interval_calls: float|null,
     *     interval_puts: float|null,
     *     interval_total: float|null,
     *     volume_pcr: float|null,
     *     volume_imbalance: float|null
     * }
     */
    private function volumeAnalysis(
        ?float $callVolume,
        ?float $putVolume,
        ?float $callVolumeChange,
        ?float $putVolumeChange,
    ): array {
        $completeInterval = $callVolumeChange !== null && $putVolumeChange !== null;

        return [
            'calls' => $callVolume,
            'puts' => $putVolume,
            'change' => $completeInterval ? $callVolumeChange + $putVolumeChange : null,
            'interval_calls' => $callVolumeChange,
            'interval_puts' => $putVolumeChange,
            'interval_total' => $completeInterval ? $callVolumeChange + $putVolumeChange : null,
            'volume_pcr' => $callVolumeChange !== null && $putVolumeChange !== null && $callVolumeChange > 0
                ? $putVolumeChange / $callVolumeChange
                : null,
            'volume_imbalance' => $completeInterval ? $callVolumeChange - $putVolumeChange : null,
        ];
    }

    private function previousIntervalVolumePcr(
        string $underlying,
        string $expiry,
        ?OptionChainSnapshot $previous,
        CarbonImmutable $sessionStartUtc,
    ): ?float {
        if ($previous === null) {
            return null;
        }

        $older = OptionChainSnapshot::query()
            ->where('underlying', $underlying)
            ->where('expiry', $expiry)
            ->where('sample_slot', '>=', $sessionStartUtc->toDateTimeString())
            ->where('sample_slot', '<', $previous->sample_slot->toDateTimeString())
            ->latest('sample_slot')
            ->first(['call_volume', 'put_volume']);

        if ($older === null || $previous->call_volume === null || $previous->put_volume === null
            || $older->call_volume === null || $older->put_volume === null) {
            return null;
        }

        $callInterval = $this->volumeDifference($previous->call_volume, $older->call_volume);
        $putInterval = $this->volumeDifference($previous->put_volume, $older->put_volume);

        return $callInterval !== null && $putInterval !== null && $callInterval > 0
            ? $putInterval / $callInterval
            : null;
    }

    /**
     * @return array{calls_rvol: float|null, puts_rvol: float|null, total_rvol: float|null, comparable_sessions: int}
     */
    private function optionVolumeRelativeStrength(
        string $underlying,
        string $expiry,
        CarbonImmutable $sampleSlotUtc,
        ?float $callVolumeChange,
        ?float $putVolumeChange,
    ): array {
        $emptyResult = [
            'calls_rvol' => null,
            'puts_rvol' => null,
            'total_rvol' => null,
            'comparable_sessions' => 0,
        ];

        if ($callVolumeChange === null || $putVolumeChange === null) {
            return $emptyResult;
        }

        $timezone = (string) config('angelone.timezone');
        $currentLocalSlot = $sampleSlotUtc->timezone($timezone);
        $records = OptionChainSnapshot::query()
            ->where('underlying', $underlying)
            ->where('expiry', $expiry)
            ->where('sample_slot', '>=', $sampleSlotUtc->subDays(14)->toDateTimeString())
            ->where('sample_slot', '<', $sampleSlotUtc->toDateTimeString())
            ->orderBy('sample_slot')
            ->get(['sample_slot', 'call_volume', 'put_volume']);
        $bySlot = [];

        foreach ($records as $record) {
            $localSlot = $record->sample_slot->timezone($timezone);
            $bySlot[$localSlot->toDateString()][$localSlot->format('H:i')] = $record;
        }

        $comparableCalls = [];
        $comparablePuts = [];

        foreach ($records as $record) {
            $localSlot = $record->sample_slot->timezone($timezone);

            if ($localSlot->toDateString() >= $currentLocalSlot->toDateString()
                || $localSlot->format('H:i') !== $currentLocalSlot->format('H:i')) {
                continue;
            }

            $previousSlot = $localSlot->subMinutes(5);
            $previous = $bySlot[$previousSlot->toDateString()][$previousSlot->format('H:i')] ?? null;

            if ($previous === null
                || $record->call_volume === null || $record->put_volume === null
                || $previous->call_volume === null || $previous->put_volume === null) {
                continue;
            }

            $callInterval = $record->call_volume - $previous->call_volume;
            $putInterval = $record->put_volume - $previous->put_volume;

            if ($callInterval < 0 || $putInterval < 0) {
                continue;
            }

            $comparableCalls[] = $callInterval;
            $comparablePuts[] = $putInterval;
        }

        $sessionCount = count($comparableCalls);

        if ($sessionCount < 3) {
            return [...$emptyResult, 'comparable_sessions' => $sessionCount];
        }

        $averageCalls = array_sum($comparableCalls) / $sessionCount;
        $averagePuts = array_sum($comparablePuts) / $sessionCount;
        $averageTotal = $averageCalls + $averagePuts;

        return [
            'calls_rvol' => $averageCalls > 0 ? $callVolumeChange / $averageCalls : null,
            'puts_rvol' => $averagePuts > 0 ? $putVolumeChange / $averagePuts : null,
            'total_rvol' => $averageTotal > 0
                ? ($callVolumeChange + $putVolumeChange) / $averageTotal
                : null,
            'comparable_sessions' => $sessionCount,
        ];
    }

    /**
     * @param  array<string, mixed>  $underlyingMarketData
     * @param  array<string, array<string, int>>  $buildupCounts
     * @param  array<string, float|int|null>  $volumeAnalysis
     * @return array<string, mixed>
     */
    private function marketCondition(
        array $underlyingMarketData,
        float $spot,
        array $buildupCounts,
        ?string $futuresBuildup,
        ?float $futuresOiChange,
        ?float $impliedVolatilityChange,
        array $volumeAnalysis,
        ?float $support,
        ?float $resistance,
    ): array {
        $candles = is_array($underlyingMarketData['candles'] ?? null)
            ? $underlyingMarketData['candles']
            : [];
        $currentCandle = is_array($underlyingMarketData['current_candle'] ?? null)
            ? $underlyingMarketData['current_candle']
            : null;
        $vwap = is_numeric($underlyingMarketData['vwap'] ?? null)
            ? (float) $underlyingMarketData['vwap']
            : null;
        $rvol = is_numeric($underlyingMarketData['rvol'] ?? null)
            ? (float) $underlyingMarketData['rvol']
            : null;
        $rvolSessions = (int) ($underlyingMarketData['rvol_sessions'] ?? 0);
        $priceStructure = $this->priceStructure($candles);
        $vwapAnalysis = $this->vwapAnalysis($candles, $vwap);
        $callWriting = $buildupCounts['calls']['short_buildup'] ?? 0;
        $putWriting = $buildupCounts['puts']['short_buildup'] ?? 0;
        $putUnwinding = ($buildupCounts['puts']['short_covering'] ?? 0)
            + ($buildupCounts['puts']['long_unwinding'] ?? 0);
        $callShortCovering = $buildupCounts['calls']['short_covering'] ?? 0;
        $putLongUnwinding = $buildupCounts['puts']['long_unwinding'] ?? 0;
        $callVolumeActive = is_numeric($volumeAnalysis['interval_calls'] ?? null)
            && (float) $volumeAnalysis['interval_calls'] > 0;
        $putVolumeActive = is_numeric($volumeAnalysis['interval_puts'] ?? null)
            && (float) $volumeAnalysis['interval_puts'] > 0;
        $futuresLtp = is_numeric($underlyingMarketData['futures_ltp'] ?? null)
            ? (float) $underlyingMarketData['futures_ltp']
            : null;
        $futuresBasis = $futuresLtp !== null ? $futuresLtp - $spot : null;
        $futuresSupport = $support !== null && $futuresBasis !== null ? $support + $futuresBasis : null;
        $futuresResistance = $resistance !== null && $futuresBasis !== null ? $resistance + $futuresBasis : null;
        $volumeIsActive = $rvol !== null && $rvol >= 1.0;
        $volumeIsStrong = $rvol !== null && $rvol >= 1.5;
        $hasRecentCandles = count($candles) >= 2 && $currentCandle !== null;
        $previousCandle = $hasRecentCandles ? $candles[count($candles) - 2] : null;
        $currentClose = is_numeric($currentCandle['close'] ?? null)
            ? (float) $currentCandle['close']
            : null;
        $previousClose = is_numeric($previousCandle['close'] ?? null)
            ? (float) $previousCandle['close']
            : null;
        $crossedResistance = $hasRecentCandles && $futuresResistance !== null
            && $previousClose !== null && $currentClose !== null
            && $previousClose <= $futuresResistance && $currentClose > $futuresResistance;
        $crossedSupport = $hasRecentCandles && $futuresSupport !== null
            && $previousClose !== null && $currentClose !== null
            && $previousClose >= $futuresSupport && $currentClose < $futuresSupport;
        $falseUpsideBreakout = $hasRecentCandles && $futuresResistance !== null
            && $previousClose !== null && $currentClose !== null
            && $previousClose > $futuresResistance && $currentClose <= $futuresResistance
            && $callWriting > 0 && ! $volumeIsStrong;
        $falseDownsideBreakdown = $hasRecentCandles && $futuresSupport !== null
            && $previousClose !== null && $currentClose !== null
            && $previousClose < $futuresSupport && $currentClose >= $futuresSupport
            && $putWriting > 0 && ! $volumeIsStrong;
        $breakoutStatus = match (true) {
            $falseUpsideBreakout => 'false_upside',
            $falseDownsideBreakdown => 'false_downside',
            $crossedResistance && $volumeIsStrong && $vwapAnalysis['sustained_above']
                && $putWriting > 0 && $callShortCovering > 0 => 'confirmed_upside',
            $crossedSupport && $volumeIsStrong && $vwapAnalysis['sustained_below']
                && $callWriting > 0 && $putLongUnwinding > 0 => 'confirmed_downside',
            $crossedResistance => 'unconfirmed_upside',
            $crossedSupport => 'unconfirmed_downside',
            default => 'unconfirmed',
        };
        $dataStatus = (string) ($underlyingMarketData['status'] ?? 'unavailable');

        if ($currentCandle === null || $vwap === null) {
            $dataStatus = in_array($dataStatus, ['unavailable', 'insufficient_data'], true)
                ? $dataStatus
                : 'insufficient_data';
        } elseif ($rvol === null) {
            $dataStatus = 'insufficient_data';
        }

        $hasBullishOptionPositioning = $putWriting > 0 && $callShortCovering > 0;
        $hasBearishOptionPositioning = $callWriting > 0 && $putUnwinding > 0;
        $bullish = $priceStructure === 'higher_highs_higher_lows'
            && $vwapAnalysis['sustained_above']
            && $volumeIsActive
            && $putVolumeActive
            && $hasBullishOptionPositioning;
        $bearish = $priceStructure === 'lower_highs_lower_lows'
            && $vwapAnalysis['sustained_below']
            && $volumeIsActive
            && $callVolumeActive
            && $hasBearishOptionPositioning;
        $ivIsStableOrFalling = $impliedVolatilityChange !== null && $impliedVolatilityChange <= 0.5;
        $sideways = $priceStructure === 'range_bound_or_mixed'
            && $vwapAnalysis['crosses'] >= 2
            && $callVolumeActive && $putVolumeActive
            && $callWriting > 0 && $putWriting > 0
            && $ivIsStableOrFalling;
        $decision = match (true) {
            $dataStatus !== 'ready' => 'no_trade',
            $breakoutStatus === 'false_upside' || $breakoutStatus === 'false_downside' => 'no_trade',
            $breakoutStatus === 'confirmed_upside'
                && $putVolumeActive && $callVolumeActive
                && $putWriting > 0 && $callShortCovering > 0 => 'strong_bullish',
            $breakoutStatus === 'confirmed_downside'
                && $callVolumeActive && $putVolumeActive
                && $callWriting > 0 && $putLongUnwinding > 0 => 'strong_bearish',
            $bullish => 'bullish',
            $bearish => 'bearish',
            $sideways => 'sideways',
            default => 'no_trade',
        };
        $summary = match ($decision) {
            'strong_bullish' => 'Bullish breakout confirmed by a completed futures candle, strong relative volume, VWAP support, call short covering, and put writing.',
            'strong_bearish' => 'Bearish breakdown confirmed by a completed futures candle, strong relative volume, VWAP resistance, put long unwinding, and call writing.',
            'bullish' => 'Price structure, VWAP, relative volume, and option positioning align bullishly; no confirmed breakout is required for this read.',
            'bearish' => 'Price structure, VWAP, relative volume, and option positioning align bearishly; no confirmed breakdown is required for this read.',
            'sideways' => 'Price is crossing VWAP without a directional structure while both call and put writing are present and IV is stable or lower.',
            default => 'No trade: required price, volume, VWAP, or option-position confirmation is missing or conflicting.',
        };
        $reasons = [
            'Price structure: '.str_replace('_', ' ', $priceStructure).'.',
            'VWAP: '.($vwapAnalysis['relation'] ?? 'unavailable').'.',
            'Underlying RVOL: '.($rvol === null ? 'unavailable' : number_format($rvol, 2).'x'),
            'Option writing candidates: CE '.($callWriting > 0 ? 'present' : 'absent')
                .' · PE '.($putWriting > 0 ? 'present' : 'absent').'.',
        ];

        if (filled($underlyingMarketData['message'] ?? null)) {
            $reasons[] = (string) $underlyingMarketData['message'];
        }

        return [
            'status' => $dataStatus,
            'decision' => $decision,
            'summary' => $summary,
            'price_structure' => $priceStructure,
            'vwap' => $vwap,
            'vwap_relation' => $vwapAnalysis['relation'],
            'vwap_crosses' => $vwapAnalysis['crosses'],
            'underlying_close' => $currentClose,
            'underlying_volume' => is_numeric($currentCandle['volume'] ?? null)
                ? (float) $currentCandle['volume']
                : null,
            'rvol' => $rvol,
            'rvol_sessions' => $rvolSessions,
            'option_volume_pcr' => $volumeAnalysis['volume_pcr'] ?? null,
            'option_volume_imbalance' => $volumeAnalysis['volume_imbalance'] ?? null,
            'option_volume_rvol' => [
                'calls' => $volumeAnalysis['calls_rvol'] ?? null,
                'puts' => $volumeAnalysis['puts_rvol'] ?? null,
                'total' => $volumeAnalysis['total_rvol'] ?? null,
                'comparable_sessions' => $volumeAnalysis['comparable_sessions'] ?? 0,
            ],
            'option_interval_volume' => [
                'calls' => $volumeAnalysis['interval_calls'] ?? null,
                'puts' => $volumeAnalysis['interval_puts'] ?? null,
            ],
            'option_writing' => ['calls' => $callWriting > 0, 'puts' => $putWriting > 0],
            'futures_buildup' => $futuresBuildup,
            'futures_oi_change' => $futuresOiChange,
            'breakout_confirmation' => [
                'status' => $breakoutStatus,
                'level' => str_contains($breakoutStatus, 'upside') ? $resistance
                    : (str_contains($breakoutStatus, 'downside') ? $support : null),
            ],
            'false_breakout' => $falseUpsideBreakout || $falseDownsideBreakdown,
            'reasons' => $reasons,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $candles
     */
    private function priceStructure(array $candles): string
    {
        if (count($candles) < 3) {
            return 'insufficient_data';
        }

        $recentCandles = array_slice($candles, -3);
        $higherHighs = $recentCandles[1]['high'] > $recentCandles[0]['high']
            && $recentCandles[2]['high'] > $recentCandles[1]['high'];
        $higherLows = $recentCandles[1]['low'] > $recentCandles[0]['low']
            && $recentCandles[2]['low'] > $recentCandles[1]['low'];
        $lowerHighs = $recentCandles[1]['high'] < $recentCandles[0]['high']
            && $recentCandles[2]['high'] < $recentCandles[1]['high'];
        $lowerLows = $recentCandles[1]['low'] < $recentCandles[0]['low']
            && $recentCandles[2]['low'] < $recentCandles[1]['low'];

        if ($higherHighs && $higherLows) {
            return 'higher_highs_higher_lows';
        }

        if ($lowerHighs && $lowerLows) {
            return 'lower_highs_lower_lows';
        }

        return 'range_bound_or_mixed';
    }

    /**
     * @param  list<array<string, mixed>>  $candles
     * @return array{relation: string, sustained_above: bool, sustained_below: bool, crosses: int}
     */
    private function vwapAnalysis(array $candles, ?float $vwap): array
    {
        if ($candles === [] || $vwap === null) {
            return [
                'relation' => 'unavailable',
                'sustained_above' => false,
                'sustained_below' => false,
                'crosses' => 0,
            ];
        }

        $volumeTotal = 0.0;
        $priceVolumeTotal = 0.0;
        $positions = [];

        foreach ($candles as $candle) {
            $volume = max(0.0, (float) ($candle['volume'] ?? 0));
            $typicalPrice = (
                (float) ($candle['high'] ?? 0)
                + (float) ($candle['low'] ?? 0)
                + (float) ($candle['close'] ?? 0)
            ) / 3;
            $volumeTotal += $volume;
            $priceVolumeTotal += $typicalPrice * $volume;
            $barVwap = $volumeTotal > 0 ? $priceVolumeTotal / $volumeTotal : $vwap;
            $positions[] = (float) $candle['close'] <=> $barVwap;
        }

        $positions = array_slice($positions, -6);
        $crosses = 0;

        for ($index = 1; $index < count($positions); $index++) {
            if ($positions[$index] !== 0 && $positions[$index - 1] !== 0
                && $positions[$index] !== $positions[$index - 1]) {
                $crosses++;
            }
        }

        $lastTwoPositions = array_slice($positions, -2);
        $sustainedAbove = count($lastTwoPositions) === 2
            && $lastTwoPositions[0] > 0 && $lastTwoPositions[1] > 0;
        $sustainedBelow = count($lastTwoPositions) === 2
            && $lastTwoPositions[0] < 0 && $lastTwoPositions[1] < 0;

        return [
            'relation' => end($positions) > 0 ? 'above' : (end($positions) < 0 ? 'below' : 'at'),
            'sustained_above' => $sustainedAbove,
            'sustained_below' => $sustainedBelow,
            'crosses' => $crosses,
        ];
    }

    private function difference(?float $current, ?float $previous): ?float
    {
        return $current !== null && $previous !== null ? $current - $previous : null;
    }

    private function volumeDifference(?float $current, ?float $previous): ?float
    {
        if ($current === null || $previous === null || $current < $previous) {
            return null;
        }

        return $current - $previous;
    }

    private function classifyBuildup(?float $oiChange, ?float $premiumChange): ?string
    {
        if ($oiChange === null || $premiumChange === null || $oiChange === 0.0 || $premiumChange === 0.0) {
            return null;
        }

        if ($oiChange > 0) {
            return $premiumChange > 0 ? 'long_buildup' : 'short_buildup';
        }

        return $premiumChange > 0 ? 'short_covering' : 'long_unwinding';
    }

    /**
     * @param  array<string, array<string, int>>  $counts
     * @param  array<string, array<string, float>>  $weights
     */
    private function marketBias(array $counts, array $weights, bool $hasCompletePreviousOi): string
    {
        if (! $hasCompletePreviousOi) {
            return 'insufficient_data';
        }

        $classifiedContracts = array_sum($counts['calls']) + array_sum($counts['puts']);

        if ($classifiedContracts === 0) {
            return 'insufficient_data';
        }

        $bullish = $weights['calls']['long_buildup']
            + $weights['calls']['short_covering']
            + $weights['puts']['short_buildup']
            + $weights['puts']['long_unwinding'];
        $bearish = $weights['calls']['short_buildup']
            + $weights['calls']['long_unwinding']
            + $weights['puts']['long_buildup']
            + $weights['puts']['short_covering'];

        if ($bullish === $bearish) {
            return 'neutral';
        }

        return $bullish > $bearish ? 'bullish' : 'bearish';
    }

    /**
     * @param  array<string, array<string, int>>  $counts
     */
    private function marketState(string $bias, array $counts, bool $hasCompletePreviousOi): string
    {
        if (! $hasCompletePreviousOi || $bias === 'insufficient_data') {
            return 'insufficient_data';
        }

        $callWriting = $counts['calls']['short_buildup'];
        $putWriting = $counts['puts']['short_buildup'];

        if ($callWriting > 0 && $putWriting > 0 && $bias === 'neutral') {
            return 'range_bound';
        }

        return match ($bias) {
            'bullish' => 'bullish_tilt',
            'bearish' => 'bearish_tilt',
            default => 'mixed',
        };
    }

    private function levelShift(?float $current, ?float $previous): ?float
    {
        return $current !== null && $previous !== null ? $current - $previous : null;
    }

    /**
     * @param  array<string, array<string, mixed>>  $contracts
     */
    private function sumForSide(array $contracts, string $side, string $field, bool $requireComplete = false): ?float
    {
        $total = 0.0;
        $found = false;
        $sideContracts = 0;
        $availableContracts = 0;

        foreach ($contracts as $contract) {
            if ($contract['side'] !== $side) {
                continue;
            }

            $sideContracts++;

            if (! is_numeric($contract[$field] ?? null)) {
                continue;
            }

            $total += (float) $contract[$field];
            $availableContracts++;
            $found = true;
        }

        if ($requireComplete && $availableContracts !== $sideContracts) {
            return null;
        }

        return $found ? $total : null;
    }

    /**
     * @param  list<array<string, mixed>>  $contracts
     */
    private function averageAtmImpliedVolatility(array $contracts, ?float $spot): ?float
    {
        if ($spot === null || $contracts === []) {
            return null;
        }

        $strikes = array_values(array_unique(array_filter(array_map(
            static fn (array $contract): ?float => is_numeric($contract['strike'] ?? null)
                ? (float) $contract['strike']
                : null,
            $contracts,
        ))));
        usort($strikes, static function (float $left, float $right) use ($spot): int {
            $distance = abs($left - $spot) <=> abs($right - $spot);

            return $distance !== 0 ? $distance : $left <=> $right;
        });
        $nearAtmStrikes = array_fill_keys(array_slice($strikes, 0, 11), true);
        $values = [];

        foreach ($contracts as $contract) {
            if (isset($nearAtmStrikes[(float) ($contract['strike'] ?? 0)])
                && is_numeric($contract['iv_percent'] ?? null)) {
                $values[] = (float) $contract['iv_percent'];
            }
        }

        return $values !== [] ? array_sum($values) / count($values) : null;
    }

    private function estimateImpliedVolatility(
        string $side,
        float $spot,
        float $strike,
        mixed $premium,
        string $expiry,
        CarbonImmutable $now,
    ): ?float {
        if ($spot <= 0 || $strike <= 0 || ! is_numeric($premium) || (float) $premium <= 0) {
            return null;
        }

        $expiryDate = CarbonImmutable::createFromFormat('!dMY', strtoupper($expiry), (string) config('angelone.timezone'));

        if ($expiryDate === false) {
            return null;
        }

        $expiryAt = $expiryDate->setTime(15, 30);
        $secondsToExpiry = $now->diffInSeconds($expiryAt, false);

        if ($secondsToExpiry <= 0) {
            return null;
        }

        $timeToExpiry = $secondsToExpiry / (365 * 24 * 60 * 60);
        $marketPrice = (float) $premium;
        $lowerVolatility = 0.005;
        $upperVolatility = 5.0;
        $lowerPrice = $this->blackScholesPrice($side, $spot, $strike, $timeToExpiry, $lowerVolatility);
        $upperPrice = $this->blackScholesPrice($side, $spot, $strike, $timeToExpiry, $upperVolatility);

        if ($marketPrice < $lowerPrice || $marketPrice > $upperPrice) {
            return null;
        }

        for ($iteration = 0; $iteration < 60; $iteration++) {
            $middleVolatility = ($lowerVolatility + $upperVolatility) / 2;
            $modelPrice = $this->blackScholesPrice($side, $spot, $strike, $timeToExpiry, $middleVolatility);

            if ($modelPrice > $marketPrice) {
                $upperVolatility = $middleVolatility;
            } else {
                $lowerVolatility = $middleVolatility;
            }
        }

        return (($lowerVolatility + $upperVolatility) / 2) * 100;
    }

    private function blackScholesPrice(string $side, float $spot, float $strike, float $time, float $volatility): float
    {
        $standardDeviation = $volatility * sqrt($time);
        $d1 = (log($spot / $strike) + (self::IMPLIED_VOLATILITY_RISK_FREE_RATE + ($volatility ** 2 / 2)) * $time) / $standardDeviation;
        $d2 = $d1 - $standardDeviation;
        $discountedStrike = $strike * exp(-self::IMPLIED_VOLATILITY_RISK_FREE_RATE * $time);

        return $side === 'ce'
            ? $spot * $this->normalCumulativeDistribution($d1) - $discountedStrike * $this->normalCumulativeDistribution($d2)
            : $discountedStrike * $this->normalCumulativeDistribution(-$d2) - $spot * $this->normalCumulativeDistribution(-$d1);
    }

    private function normalCumulativeDistribution(float $value): float
    {
        $sign = $value < 0 ? -1.0 : 1.0;
        $absoluteValue = abs($value) / sqrt(2);
        $factor = 1 / (1 + 0.3275911 * $absoluteValue);
        $errorFunction = 1 - (((((1.061405429 * $factor - 1.453152027) * $factor)
            + 1.421413741) * $factor - 0.284496736) * $factor + 0.254829592)
            * $factor * exp(-$absoluteValue ** 2);

        return 0.5 * (1 + $sign * $errorFunction);
    }

    private function pruneExpiredSnapshots(CarbonImmutable $now): void
    {
        $key = 'angelone.option-chain-snapshot-prune.'.$now->toDateString();

        if (Cache::add($key, true, $now->endOfDay())) {
            OptionChainSnapshot::query()
                ->where('sampled_at', '<', $now->subDays(self::RETENTION_DAYS)->utc()->toDateTimeString())
                ->delete();
        }
    }

    private function isTradingSession(CarbonImmutable $now): bool
    {
        $holidays = array_merge([], ...array_values(config('nse.trading_holidays', [])));
        $sessionOpen = $now->startOfDay()->setTime(9, 15);
        $sessionClose = $now->startOfDay()->setTime(15, 30);

        return $now->isWeekday()
            && ! in_array($now->toDateString(), $holidays, true)
            && $now->greaterThanOrEqualTo($sessionOpen)
            && $now->lessThanOrEqualTo($sessionClose);
    }
}
