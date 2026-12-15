<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Sleep;
use InvalidArgumentException;
use RuntimeException;

class MarketIntelligenceService
{
    private const DEFAULT_OPTION_CHAIN_STRIKE_COUNT = 11;

    public function __construct(
        private readonly AngelOneClient $angelOne,
        private readonly OptionChainAnalyticsService $optionChainAnalytics,
    ) {}

    /**
     * @return array{underlyings: list<string>, expiries: list<string>}
     */
    public function optionMetadata(?string $underlying = null): array
    {
        $instruments = $this->optionInstruments();
        $underlyings = array_values(array_unique(array_map(
            static fn (array $instrument): string => (string) $instrument['name'],
            $instruments,
        )));
        sort($underlyings);
        $underlyings = array_values(array_merge(['NIFTY'], array_diff($underlyings, ['NIFTY'])));
        $selectedUnderlying = $underlying ?? 'NIFTY';

        if (! in_array($selectedUnderlying, $underlyings, true)) {
            throw new InvalidArgumentException('Choose NIFTY or an available F&O stock.');
        }

        $expiries = [];

        foreach ($instruments as $instrument) {
            if ($instrument['name'] !== $selectedUnderlying) {
                continue;
            }

            $expiry = (string) ($instrument['expiry'] ?? '');
            $expiryDate = $this->expiryDate($expiry);

            if ($expiryDate !== null && $expiryDate->greaterThanOrEqualTo(CarbonImmutable::now(config('angelone.timezone'))->startOfDay())) {
                $expiries[$expiry] = $expiryDate;
            }
        }

        uksort($expiries, fn (string $left, string $right): int => $expiries[$left]->getTimestamp() <=> $expiries[$right]->getTimestamp());

        return [
            'underlyings' => $underlyings,
            'expiries' => array_keys($expiries),
        ];
    }

    /**
     * @return array{
     *     gainers: list<array{symbol: string, ltp: float|null, change_pct: float|null, change: float|null, oi: float|null, change_oi: float|null}>,
     *     losers: list<array{symbol: string, ltp: float|null, change_pct: float|null, change: float|null, oi: float|null, change_oi: float|null}>,
     *     pcr: list<array{underlying: string, pcr: float}>
     * }
     */
    public function marketSummary(): array
    {
        return Cache::remember('angelone.market-intelligence.summary', now()->addSeconds(30), function (): array {
            return [
                'gainers' => $this->normalizeMovers($this->angelOne->gainersLosers('PercPriceGainers', 'NEAR')),
                'losers' => $this->normalizeMovers($this->angelOne->gainersLosers('PercPriceLosers', 'NEAR')),
                'pcr' => $this->normalizePutCallRatios($this->angelOne->putCallRatios()),
            ];
        });
    }

    /**
     * @return array{
     *     underlying: string,
     *     expiry: string,
     *     requested_strike_count: int,
     *     spot: float,
     *     strike_window: int,
     *     pcr_visible_strikes: float|null,
     *     calls_oi_visible_strikes: float,
     *     puts_oi_visible_strikes: float,
     *     spot_change: float|null,
     *     calls_change_oi_visible_strikes: float|null,
     *     puts_change_oi_visible_strikes: float|null,
     *     oi_change_coverage: array{calls: int, call_contracts: int, puts: int, put_contracts: int},
     *     change_oi_pcr: float|null,
     *     support_level: array{strike: float, oi: float}|null,
     *     resistance_level: array{strike: float, oi: float}|null,
     *     max_pain_strike: float|null,
     *     oi_quote_coverage: array{available_contracts: int, total_contracts: int},
     *     oi_change_movers: array{
     *         calls: array{addition: array{strike: float, symbol: string, change_oi: float}|null, unwinding: array{strike: float, symbol: string, change_oi: float}|null},
     *         puts: array{addition: array{strike: float, symbol: string, change_oi: float}|null, unwinding: array{strike: float, symbol: string, change_oi: float}|null}
     *     },
     *     five_minute_change_oi: array{calls: float|null, puts: float|null},
     *     option_buildup: array{calls: array<string, int>, puts: array<string, int>},
     *     implied_volatility: array{average_atm_percent: float|null, change_points: float|null},
     *     volume_analysis: array<string, float|int|null>,
     *     market_condition: array<string, mixed>,
     *     short_term_bias: string,
     *     market_state: string,
     *     breakout_confirmation: array{status: string, level: float|null},
     *     support_resistance_shift: array{support: float|null, resistance: float|null},
     *     sampled_at: string,
     *     market_bias: string,
     *     market_read: string,
     *     rows: list<array{strike: float, ce: array{symbol: string, ltp: float|null, oi: float|null, change_oi: float|null, intraday_change_oi: float|null, five_minute_change_oi: float|null, premium_change_five_minute: float|null, volume_change_five_minute: float|null, iv_percent: float|null, buildup: string|null}|null, pe: array{symbol: string, ltp: float|null, oi: float|null, change_oi: float|null, intraday_change_oi: float|null, five_minute_change_oi: float|null, premium_change_five_minute: float|null, volume_change_five_minute: float|null, iv_percent: float|null, buildup: string|null}|null}>
     * }
     */
    public function optionChain(string $underlying, string $expiry, int $strikeCount = self::DEFAULT_OPTION_CHAIN_STRIKE_COUNT): array
    {
        return Cache::remember(
            'angelone.market-intelligence.chain.'.hash('sha256', $underlying.'|'.$expiry.'|'.$strikeCount),
            now()->addSeconds(30),
            fn (): array => $this->buildOptionChain($underlying, $expiry, $strikeCount),
        );
    }

    /**
     * @return array{
     *     underlying: string,
     *     expiry: string,
     *     requested_strike_count: int,
     *     spot: float,
     *     strike_window: int,
     *     pcr_visible_strikes: float|null,
     *     calls_oi_visible_strikes: float,
     *     puts_oi_visible_strikes: float,
     *     spot_change: float|null,
     *     calls_change_oi_visible_strikes: float|null,
     *     puts_change_oi_visible_strikes: float|null,
     *     oi_change_coverage: array{calls: int, call_contracts: int, puts: int, put_contracts: int},
     *     change_oi_pcr: float|null,
     *     support_level: array{strike: float, oi: float}|null,
     *     resistance_level: array{strike: float, oi: float}|null,
     *     max_pain_strike: float|null,
     *     oi_quote_coverage: array{available_contracts: int, total_contracts: int},
     *     oi_change_movers: array{
     *         calls: array{addition: array{strike: float, symbol: string, change_oi: float}|null, unwinding: array{strike: float, symbol: string, change_oi: float}|null},
     *         puts: array{addition: array{strike: float, symbol: string, change_oi: float}|null, unwinding: array{strike: float, symbol: string, change_oi: float}|null}
     *     },
     *     market_bias: string,
     *     market_read: string,
     *     five_minute_change_oi: array{calls: float|null, puts: float|null},
     *     option_buildup: array{calls: array<string, int>, puts: array<string, int>},
     *     implied_volatility: array{average_atm_percent: float|null, change_points: float|null},
     *     volume_analysis: array<string, float|int|null>,
     *     market_condition: array<string, mixed>,
     *     short_term_bias: string,
     *     market_state: string,
     *     breakout_confirmation: array{status: string, level: float|null},
     *     support_resistance_shift: array{support: float|null, resistance: float|null},
     *     sampled_at: string,
     *     rows: list<array{strike: float, ce: array<string, mixed>|null, pe: array<string, mixed>|null}>
     * }
     */
    private function buildOptionChain(string $underlying, string $expiry, int $strikeCount): array
    {
        $metadata = $this->optionMetadata($underlying);

        if (! in_array($expiry, $metadata['expiries'], true)) {
            throw new InvalidArgumentException('Choose a listed, unexpired option expiry.');
        }

        $instruments = $this->optionInstruments();
        $contracts = array_values(array_filter(
            $instruments,
            static fn (array $instrument): bool => $instrument['name'] === $underlying
                && ($instrument['expiry'] ?? null) === $expiry,
        ));

        if ($contracts === []) {
            throw new InvalidArgumentException('No option contracts are listed for this underlying and expiry.');
        }

        $spotInstrument = $this->spotInstrument($underlying);
        $futureInstrument = $this->futureInstrument($underlying);
        $tokensByExchange = [
            (string) $spotInstrument['exch_seg'] => [(string) $spotInstrument['token']],
        ];

        if ($futureInstrument !== null) {
            $tokensByExchange['NFO'][] = (string) $futureInstrument['token'];
        }

        $spotQuotes = $this->angelOne->marketQuotes($tokensByExchange)['fetched'];
        $quotesByToken = [];

        foreach ($spotQuotes as $quote) {
            if (isset($quote['symbolToken'])) {
                $quotesByToken[(string) $quote['symbolToken']] = $quote;
            }
        }

        $spotQuote = $quotesByToken[(string) $spotInstrument['token']] ?? null;

        if (! is_array($spotQuote) || ! is_numeric($spotQuote['ltp'] ?? null)) {
            throw new RuntimeException("Angel One did not return a spot price for {$underlying}.");
        }

        $spot = (float) $spotQuote['ltp'];
        $spotChange = is_numeric($spotQuote['netChange'] ?? null) ? (float) $spotQuote['netChange'] : null;
        $futureQuote = $futureInstrument !== null
            ? ($quotesByToken[(string) $futureInstrument['token']] ?? [])
            : [];
        $futuresOi = is_numeric($futureQuote['opnInterest'] ?? null)
            ? (float) $futureQuote['opnInterest']
            : null;
        $futuresLtp = is_numeric($futureQuote['ltp'] ?? null)
            ? (float) $futureQuote['ltp']
            : null;
        $underlyingMarketData = $futureInstrument !== null
            ? $this->underlyingMarketData($futureInstrument, $futuresOi, $futuresLtp)
            : [
                'status' => 'unavailable',
                'message' => "No current {$underlying} futures contract was found for candle confirmation.",
                'candles' => [],
                'current_candle' => null,
                'vwap' => null,
                'rvol' => null,
                'rvol_sessions' => 0,
                'futures_oi' => null,
                'futures_ltp' => null,
            ];
        $contractsByStrike = [];
        $chainContracts = [];

        foreach ($contracts as $contract) {
            if (! is_numeric($contract['strike'] ?? null)) {
                continue;
            }

            $strike = (float) $contract['strike'] / 100;
            $optionType = str_ends_with((string) ($contract['symbol'] ?? ''), 'CE') ? 'ce' : 'pe';
            $strikeKey = $this->strikeKey($strike);
            $contractsByStrike[$strikeKey][$optionType] = $contract;
            $strikeValues[$strikeKey] = $strike;
            $chainContracts[] = $contract;
        }

        $strikes = array_values($strikeValues ?? []);
        usort($strikes, static function (float $left, float $right) use ($spot): int {
            $distance = abs($left - $spot) <=> abs($right - $spot);

            return $distance !== 0 ? $distance : $left <=> $right;
        });
        $visibleStrikes = array_slice($strikes, 0, $strikeCount);
        sort($visibleStrikes, SORT_NUMERIC);
        $optionQuoteSnapshot = $this->optionQuoteSnapshot($underlying, $expiry, $chainContracts);

        foreach ($optionQuoteSnapshot['quotes'] as $token => $quote) {
            $quotesByToken[(string) $token] = $quote;
        }

        $openInterestByStrike = [];
        $availableOiContracts = 0;
        $totalOiContracts = 0;

        foreach ($contractsByStrike as $strikeKey => $options) {
            $strike = (float) $strikeValues[$strikeKey];
            $openInterestByStrike[$strikeKey] = ['strike' => $strike, 'ce' => null, 'pe' => null];

            foreach (['ce', 'pe'] as $optionType) {
                if (! isset($options[$optionType])) {
                    continue;
                }

                $totalOiContracts++;
                $quote = $quotesByToken[(string) $options[$optionType]['token']] ?? [];
                $openInterest = is_numeric($quote['opnInterest'] ?? null) ? (float) $quote['opnInterest'] : null;
                $openInterestByStrike[$strikeKey][$optionType] = $openInterest;
                $availableOiContracts += $openInterest !== null ? 1 : 0;
            }
        }

        $hasCompleteCurrentOi = $availableOiContracts === $totalOiContracts && $totalOiContracts > 0;
        $openInterestAnalysis = $this->openInterestAnalysis($openInterestByStrike, $spot, $hasCompleteCurrentOi);
        $oiQuoteCoverage = [
            'available_contracts' => $availableOiContracts,
            'total_contracts' => $totalOiContracts,
        ];
        $analyticsContracts = [];

        foreach ($contractsByStrike as $strikeKey => $options) {
            foreach (['ce', 'pe'] as $optionType) {
                $contract = $options[$optionType] ?? null;

                if ($contract === null) {
                    continue;
                }

                $quote = $quotesByToken[(string) $contract['token']] ?? [];
                $analyticsContracts[] = [
                    'symbol' => (string) $contract['symbol'],
                    'strike' => (float) $strikeValues[$strikeKey],
                    'side' => $optionType,
                    'oi' => is_numeric($quote['opnInterest'] ?? null) ? (float) $quote['opnInterest'] : null,
                    'ltp' => is_numeric($quote['ltp'] ?? null) ? (float) $quote['ltp'] : null,
                    'volume' => $this->quoteVolume($quote),
                    'iv' => $this->quoteImpliedVolatility($quote),
                ];
            }
        }

        $optionAnalytics = $this->optionChainAnalytics->recordAndAnalyze(
            $underlying,
            $expiry,
            $spot,
            $analyticsContracts,
            $openInterestAnalysis['support'],
            $openInterestAnalysis['resistance'],
            $underlyingMarketData,
            $futuresOi,
        );

        $rows = [];
        $callsOi = 0.0;
        $putsOi = 0.0;
        $callsChangeOi = 0.0;
        $putsChangeOi = 0.0;
        $oiChangeCoverage = ['calls' => 0, 'call_contracts' => 0, 'puts' => 0, 'put_contracts' => 0];
        $oiHistoryRequests = 0;
        $previousTradingDate = $this->previousTradingDate();

        foreach ($visibleStrikes as $strike) {
            $row = ['strike' => (float) $strike, 'ce' => null, 'pe' => null];
            $strikeKey = $this->strikeKey((float) $strike);

            foreach (['ce', 'pe'] as $optionType) {
                $contract = $contractsByStrike[$strikeKey][$optionType] ?? null;

                if ($contract === null) {
                    continue;
                }

                $coverageKey = $optionType === 'ce' ? 'calls' : 'puts';
                $contractCountKey = $optionType === 'ce' ? 'call_contracts' : 'put_contracts';
                $oiChangeCoverage[$contractCountKey]++;
                $token = (string) $contract['token'];
                $quote = $quotesByToken[$token] ?? [];
                $currentOi = is_numeric($quote['opnInterest'] ?? null) ? (float) $quote['opnInterest'] : null;
                $previousCloseOi = $currentOi !== null
                    ? $this->previousCloseOi($token, $previousTradingDate, $oiHistoryRequests)
                    : null;
                $changeOi = $currentOi !== null && $previousCloseOi !== null
                    ? $currentOi - $previousCloseOi
                    : null;

                if ($changeOi !== null) {
                    $oiChangeCoverage[$coverageKey]++;

                    if ($optionType === 'ce') {
                        $callsChangeOi += $changeOi;
                    } else {
                        $putsChangeOi += $changeOi;
                    }
                }

                if ($currentOi !== null) {
                    if ($optionType === 'ce') {
                        $callsOi += $currentOi;
                    } else {
                        $putsOi += $currentOi;
                    }
                }

                $row[$optionType] = [
                    'symbol' => (string) $contract['symbol'],
                    'ltp' => is_numeric($quote['ltp'] ?? null) ? (float) $quote['ltp'] : null,
                    'oi' => $currentOi,
                    'change_oi' => $changeOi,
                    'intraday_change_oi' => $optionQuoteSnapshot['intraday_change_oi'][$token] ?? null,
                    'five_minute_change_oi' => $optionAnalytics['contracts'][(string) $contract['symbol']]['oi_change'] ?? null,
                    'premium_change_five_minute' => $optionAnalytics['contracts'][(string) $contract['symbol']]['premium_change'] ?? null,
                    'volume_change_five_minute' => $optionAnalytics['contracts'][(string) $contract['symbol']]['volume_change'] ?? null,
                    'iv_percent' => $optionAnalytics['contracts'][(string) $contract['symbol']]['iv_percent'] ?? null,
                    'buildup' => $optionAnalytics['contracts'][(string) $contract['symbol']]['buildup'] ?? null,
                ];
            }

            $rows[] = $row;
        }

        $hasCompleteOiHistory = $oiChangeCoverage['calls'] === $oiChangeCoverage['call_contracts']
            && $oiChangeCoverage['puts'] === $oiChangeCoverage['put_contracts']
            && ($oiChangeCoverage['call_contracts'] + $oiChangeCoverage['put_contracts']) > 0;
        $callsChangeOiTotal = $hasCompleteOiHistory ? $callsChangeOi : null;
        $putsChangeOiTotal = $hasCompleteOiHistory ? $putsChangeOi : null;
        $marketRead = $this->marketRead($callsChangeOiTotal, $putsChangeOiTotal, $spotChange, $oiChangeCoverage);
        $oiChangeMovers = $this->oiChangeMovers($rows, $spot);

        return [
            'underlying' => $underlying,
            'expiry' => $expiry,
            'requested_strike_count' => $strikeCount,
            'spot' => $spot,
            'spot_change' => $spotChange,
            'strike_window' => count($visibleStrikes),
            'pcr_visible_strikes' => $callsOi > 0 ? $putsOi / $callsOi : null,
            'calls_oi_visible_strikes' => $callsOi,
            'puts_oi_visible_strikes' => $putsOi,
            'calls_change_oi_visible_strikes' => $callsChangeOiTotal,
            'puts_change_oi_visible_strikes' => $putsChangeOiTotal,
            'oi_change_coverage' => $oiChangeCoverage,
            'change_oi_pcr' => $callsChangeOiTotal !== null
                && $putsChangeOiTotal !== null
                && $callsChangeOiTotal > 0
                && $putsChangeOiTotal > 0
                ? $putsChangeOiTotal / $callsChangeOiTotal
                : null,
            'support_level' => $openInterestAnalysis['support'],
            'resistance_level' => $openInterestAnalysis['resistance'],
            'max_pain_strike' => $openInterestAnalysis['max_pain'],
            'oi_quote_coverage' => $oiQuoteCoverage,
            'oi_change_movers' => $oiChangeMovers,
            'five_minute_change_oi' => $optionAnalytics['five_minute_change_oi'],
            'option_buildup' => $optionAnalytics['option_buildup'],
            'implied_volatility' => $optionAnalytics['implied_volatility'],
            'volume_analysis' => $optionAnalytics['volume_analysis'],
            'market_condition' => $optionAnalytics['market_condition'],
            'short_term_bias' => $optionAnalytics['market_bias'],
            'market_state' => $optionAnalytics['market_state'],
            'breakout_confirmation' => $optionAnalytics['breakout_confirmation'],
            'support_resistance_shift' => $optionAnalytics['support_resistance_shift'],
            'sampled_at' => $optionAnalytics['sampled_at'],
            'market_bias' => $marketRead['bias'],
            'market_read' => $marketRead['summary'],
            'rows' => $rows,
        ];
    }

    /**
     * @return array{underlying: string, expiry: string, days: int, snapshots: list<array<string, mixed>>}
     */
    public function optionChainHistory(string $underlying, string $expiry, int $days): array
    {
        $this->validateOptionSelection($underlying, $expiry);

        return [
            'underlying' => $underlying,
            'expiry' => $expiry,
            'days' => $days,
            'snapshots' => $this->optionChainAnalytics->history($underlying, $expiry, $days, $days * 100),
        ];
    }

    /**
     * @return array{underlying: string, expiry: string, days: int, horizon_minutes: int, signals: int, evaluated: int, skipped: int, correct: int, accuracy_percent: float|null, average_spot_change_percent: float|null, outcomes: array{up: int, down: int, flat: int}}
     */
    public function optionChainBacktest(string $underlying, string $expiry, int $days, int $horizonMinutes): array
    {
        $this->validateOptionSelection($underlying, $expiry);

        return $this->optionChainAnalytics->backtest($underlying, $expiry, $days, $horizonMinutes);
    }

    private function validateOptionSelection(string $underlying, string $expiry): void
    {
        $metadata = $this->optionMetadata($underlying);

        if (! in_array($expiry, $metadata['expiries'], true)) {
            throw new InvalidArgumentException('Choose a listed, unexpired option expiry.');
        }
    }

    /**
     * @param  array<string, mixed>  $quote
     */
    private function quoteVolume(array $quote): ?float
    {
        foreach (['tradeVolume', 'totalTradedVolume', 'volume'] as $field) {
            if (is_numeric($quote[$field] ?? null)) {
                return (float) $quote[$field];
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $quote
     */
    private function quoteImpliedVolatility(array $quote): ?float
    {
        $impliedVolatility = $quote['impliedVolatility'] ?? null;

        if (! is_numeric($impliedVolatility) || (float) $impliedVolatility <= 0) {
            return null;
        }

        $value = (float) $impliedVolatility;

        return $value <= 5 ? $value * 100 : $value;
    }

    /**
     * @param  list<array<string, mixed>>  $contracts
     * @return array{quotes: array<string, array<string, mixed>>, intraday_change_oi: array<string, float|null>}
     */
    private function optionQuoteSnapshot(string $underlying, string $expiry, array $contracts): array
    {
        $date = CarbonImmutable::now(config('angelone.timezone'))->toDateString();
        $snapshotHash = hash('sha256', $underlying.'|'.$expiry);

        return Cache::remember(
            "angelone.market-intelligence.quotes.{$date}.{$snapshotHash}",
            now()->addSeconds(30),
            function () use ($contracts, $date, $snapshotHash): array {
                $quotesByToken = [];
                $tokens = array_values(array_unique(array_map(
                    static fn (array $contract): string => (string) $contract['token'],
                    $contracts,
                )));

                foreach (array_chunk($tokens, 50) as $tokenBatch) {
                    foreach ($this->angelOne->marketQuotes(['NFO' => $tokenBatch])['fetched'] as $quote) {
                        if (isset($quote['symbolToken'])) {
                            $quotesByToken[(string) $quote['symbolToken']] = $quote;
                        }
                    }
                }

                $snapshotKey = "angelone.market-intelligence.intraday-oi.{$date}.{$snapshotHash}";
                $previousOiByToken = Cache::get($snapshotKey, []);
                $currentOiByToken = [];
                $intradayChangeByToken = [];

                foreach ($quotesByToken as $token => $quote) {
                    if (! is_numeric($quote['opnInterest'] ?? null)) {
                        continue;
                    }

                    $currentOi = (float) $quote['opnInterest'];
                    $currentOiByToken[$token] = $currentOi;
                    $intradayChangeByToken[$token] = is_numeric($previousOiByToken[$token] ?? null)
                        ? $currentOi - (float) $previousOiByToken[$token]
                        : null;
                }

                Cache::put($snapshotKey, $currentOiByToken, now()->addHours(12));

                return [
                    'quotes' => $quotesByToken,
                    'intraday_change_oi' => $intradayChangeByToken,
                ];
            },
        );
    }

    /**
     * @param  array<string, array{strike: float, ce: float|null, pe: float|null}>  $openInterestByStrike
     * @return array{support: array{strike: float, oi: float}|null, resistance: array{strike: float, oi: float}|null, max_pain: float|null}
     */
    private function openInterestAnalysis(array $openInterestByStrike, float $spot, bool $hasCompleteOi): array
    {
        if (! $hasCompleteOi) {
            return ['support' => null, 'resistance' => null, 'max_pain' => null];
        }

        $support = null;
        $resistance = null;
        $totalOi = 0.0;

        foreach ($openInterestByStrike as $openInterest) {
            $totalOi += (float) $openInterest['ce'] + (float) $openInterest['pe'];

            if ($openInterest['strike'] <= $spot && $openInterest['pe'] !== null
                && ($support === null
                    || $openInterest['pe'] > $support['oi']
                    || ($openInterest['pe'] === $support['oi']
                        && abs($openInterest['strike'] - $spot) < abs($support['strike'] - $spot)))) {
                $support = ['strike' => $openInterest['strike'], 'oi' => $openInterest['pe']];
            }

            if ($openInterest['strike'] >= $spot && $openInterest['ce'] !== null
                && ($resistance === null
                    || $openInterest['ce'] > $resistance['oi']
                    || ($openInterest['ce'] === $resistance['oi']
                        && abs($openInterest['strike'] - $spot) < abs($resistance['strike'] - $spot)))) {
                $resistance = ['strike' => $openInterest['strike'], 'oi' => $openInterest['ce']];
            }
        }

        if ($totalOi <= 0) {
            return ['support' => null, 'resistance' => null, 'max_pain' => null];
        }

        $maxPainStrike = null;
        $minimumPayout = null;

        foreach ($openInterestByStrike as $candidate) {
            $payout = 0.0;

            foreach ($openInterestByStrike as $contractStrike) {
                $payout += max(0.0, $candidate['strike'] - $contractStrike['strike']) * (float) $contractStrike['ce'];
                $payout += max(0.0, $contractStrike['strike'] - $candidate['strike']) * (float) $contractStrike['pe'];
            }

            if ($minimumPayout === null
                || $payout < $minimumPayout
                || ($payout === $minimumPayout && abs($candidate['strike'] - $spot) < abs($maxPainStrike - $spot))) {
                $minimumPayout = $payout;
                $maxPainStrike = $candidate['strike'];
            }
        }

        return ['support' => $support, 'resistance' => $resistance, 'max_pain' => $maxPainStrike];
    }

    /**
     * @param  list<array{strike: float, ce: array{symbol: string, ltp: float|null, oi: float|null, change_oi: float|null, intraday_change_oi: float|null}|null, pe: array{symbol: string, ltp: float|null, oi: float|null, change_oi: float|null, intraday_change_oi: float|null}|null}>  $rows
     * @return array{
     *     calls: array{addition: array{strike: float, symbol: string, change_oi: float}|null, unwinding: array{strike: float, symbol: string, change_oi: float}|null},
     *     puts: array{addition: array{strike: float, symbol: string, change_oi: float}|null, unwinding: array{strike: float, symbol: string, change_oi: float}|null}
     * }
     */
    private function oiChangeMovers(array $rows, float $spot): array
    {
        $movers = [
            'calls' => ['addition' => null, 'unwinding' => null],
            'puts' => ['addition' => null, 'unwinding' => null],
        ];

        foreach ($rows as $row) {
            foreach (['ce' => 'calls', 'pe' => 'puts'] as $optionType => $side) {
                $option = $row[$optionType];
                $changeOi = $option['change_oi'] ?? null;

                if ($option === null || $changeOi === null || $changeOi === 0.0) {
                    continue;
                }

                $kind = $changeOi > 0 ? 'addition' : 'unwinding';
                $currentMover = $movers[$side][$kind];
                $isStrongerMove = $currentMover === null
                    || ($kind === 'addition' && $changeOi > $currentMover['change_oi'])
                    || ($kind === 'unwinding' && $changeOi < $currentMover['change_oi']);
                $isCloserTie = $currentMover !== null
                    && $changeOi === $currentMover['change_oi']
                    && abs($row['strike'] - $spot) < abs($currentMover['strike'] - $spot);

                if ($isStrongerMove || $isCloserTie) {
                    $movers[$side][$kind] = [
                        'strike' => $row['strike'],
                        'symbol' => $option['symbol'],
                        'change_oi' => $changeOi,
                    ];
                }
            }
        }

        return $movers;
    }

    /**
     * @param  array{calls: int, call_contracts: int, puts: int, put_contracts: int}  $coverage
     * @return array{bias: string, summary: string}
     */
    private function marketRead(?float $callsChangeOi, ?float $putsChangeOi, ?float $spotChange, array $coverage): array
    {
        if ($callsChangeOi === null || $putsChangeOi === null) {
            $missingCallBaselines = $coverage['call_contracts'] - $coverage['calls'];
            $missingPutBaselines = $coverage['put_contracts'] - $coverage['puts'];

            return [
                'bias' => 'insufficient_data',
                'summary' => "OI history is incomplete ({$missingCallBaselines} call and {$missingPutBaselines} put baselines missing); no directional read.",
            ];
        }

        if ($putsChangeOi > 0 && $putsChangeOi > $callsChangeOi) {
            $bias = 'bullish_tilt';
            $side = 'Put-side';
        } elseif ($callsChangeOi > 0 && $callsChangeOi > $putsChangeOi) {
            $bias = 'bearish_tilt';
            $side = 'Call-side';
        } else {
            return [
                'bias' => 'neutral',
                'summary' => 'No clear call- or put-side OI buildup in the visible strikes; wait for price confirmation.',
            ];
        }

        if (($bias === 'bullish_tilt' && $spotChange !== null && $spotChange < 0)
            || ($bias === 'bearish_tilt' && $spotChange !== null && $spotChange > 0)) {
            return [
                'bias' => 'mixed',
                'summary' => "{$side} OI buildup conflicts with the spot move; treat the chain as mixed rather than directional.",
            ];
        }

        $spotContext = $spotChange === null
            ? ' Spot change is unavailable for confirmation.'
            : ($spotChange === 0.0 ? ' Spot is unchanged.' : ' Spot is '.($spotChange > 0 ? 'up' : 'down').' versus its previous close.');

        return [
            'bias' => $bias,
            'summary' => "{$side} OI additions lead in the visible strikes, often read as a potential ".($bias === 'bullish_tilt' ? 'support/bullish' : 'resistance/bearish')." tilt, not a prediction.{$spotContext}",
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function optionInstruments(): array
    {
        return array_values(array_filter(
            $this->angelOne->instruments(),
            static fn (array $instrument): bool => ($instrument['exch_seg'] ?? null) === 'NFO'
                && (
                    (($instrument['name'] ?? null) === 'NIFTY' && ($instrument['instrumenttype'] ?? null) === 'OPTIDX')
                    || ($instrument['instrumenttype'] ?? null) === 'OPTSTK'
                )
                && filled($instrument['expiry'] ?? null)
                && filled($instrument['token'] ?? null),
        ));
    }

    /**
     * @return array<string, mixed>
     */
    private function spotInstrument(string $underlying): array
    {
        foreach ($this->angelOne->instruments() as $instrument) {
            if ($underlying === 'NIFTY'
                && ($instrument['name'] ?? null) === 'NIFTY'
                && ($instrument['instrumenttype'] ?? null) === 'AMXIDX') {
                return $instrument;
            }

            if ($underlying !== 'NIFTY'
                && ($instrument['exch_seg'] ?? null) === 'NSE'
                && ($instrument['symbol'] ?? null) === $underlying.'-EQ') {
                return $instrument;
            }
        }

        throw new RuntimeException("Unable to find the NSE spot instrument for {$underlying}.");
    }

    /**
     * @return array<string, mixed>|null
     */
    private function futureInstrument(string $underlying): ?array
    {
        $futureType = $underlying === 'NIFTY' ? 'FUTIDX' : 'FUTSTK';
        $now = CarbonImmutable::now((string) config('angelone.timezone'));
        $futures = array_values(array_filter(
            $this->angelOne->instruments(),
            fn (array $instrument): bool => ($instrument['exch_seg'] ?? null) === 'NFO'
                && ($instrument['name'] ?? null) === $underlying
                && ($instrument['instrumenttype'] ?? null) === $futureType
                && filled($instrument['token'] ?? null)
                && ($this->expiryDate((string) ($instrument['expiry'] ?? ''))?->greaterThanOrEqualTo($now->startOfDay()) ?? false),
        ));

        usort($futures, fn (array $left, array $right): int => $this->expiryDate((string) $left['expiry'])
            ->getTimestamp() <=> $this->expiryDate((string) $right['expiry'])->getTimestamp());

        return $futures[0] ?? null;
    }

    /**
     * @param  array<string, mixed>  $future
     * @return array{
     *     status: string,
     *     message: string|null,
     *     candles: list<array{time: string, open: float, high: float, low: float, close: float, volume: float}>,
     *     current_candle: array{time: string, open: float, high: float, low: float, close: float, volume: float}|null,
     *     vwap: float|null,
     *     rvol: float|null,
     *     rvol_sessions: int,
     *     futures_oi: float|null,
     *     futures_ltp: float|null
     * }
     */
    private function underlyingMarketData(array $future, ?float $futuresOi, ?float $futuresLtp): array
    {
        $timezone = (string) config('angelone.timezone');
        $now = CarbonImmutable::now($timezone);
        $today = $now->toDateString();
        $sampleSlot = $now->startOfMinute()->subMinutes($now->minute % 5);
        $cacheKey = 'angelone.market-intelligence.futures-candles.'
            .$today.'.'.(string) $future['token'];

        try {
            $candles = Cache::remember($cacheKey, now()->addSeconds(30), fn (): array => $this->angelOne->candles(
                (string) $future['token'],
                $now->subDays(10)->startOfDay()->addHours(9)->addMinutes(15)->format('Y-m-d H:i'),
                $now->format('Y-m-d H:i'),
                'FIVE_MINUTE',
                'NFO',
            ));
        } catch (RuntimeException $exception) {
            return [
                'status' => 'unavailable',
                'message' => $exception->getMessage(),
                'candles' => [],
                'current_candle' => null,
                'vwap' => null,
                'rvol' => null,
                'rvol_sessions' => 0,
                'futures_oi' => $futuresOi,
                'futures_ltp' => $futuresLtp,
            ];
        }

        $normalizedCandles = [];

        foreach ($candles as $candle) {
            if (! is_array($candle)
                || ! isset($candle[0])
                || ! is_numeric($candle[1] ?? null)
                || ! is_numeric($candle[2] ?? null)
                || ! is_numeric($candle[3] ?? null)
                || ! is_numeric($candle[4] ?? null)
                || ! is_numeric($candle[5] ?? null)) {
                continue;
            }

            try {
                $time = CarbonImmutable::parse((string) $candle[0], $timezone);
            } catch (InvalidArgumentException) {
                continue;
            }

            if ($time->format('H:i') < '09:15'
                || $time->format('H:i') >= '15:30'
                || $time->addMinutes(5)->greaterThan($sampleSlot)) {
                continue;
            }

            $normalizedCandles[] = [
                'time' => $time->toIso8601String(),
                'open' => (float) $candle[1],
                'high' => (float) $candle[2],
                'low' => (float) $candle[3],
                'close' => (float) $candle[4],
                'volume' => (float) $candle[5],
            ];
        }

        usort($normalizedCandles, static fn (array $left, array $right): int => strcmp($left['time'], $right['time']));

        if ($normalizedCandles === []) {
            return [
                'status' => 'insufficient_data',
                'message' => 'No completed futures candles were returned for the current session.',
                'candles' => [],
                'current_candle' => null,
                'vwap' => null,
                'rvol' => null,
                'rvol_sessions' => 0,
                'futures_oi' => $futuresOi,
                'futures_ltp' => $futuresLtp,
            ];
        }

        $sessionCandles = array_values(array_filter(
            $normalizedCandles,
            static fn (array $candle): bool => CarbonImmutable::parse($candle['time'], $timezone)->toDateString() === $today,
        ));

        if ($sessionCandles === []) {
            return [
                'status' => 'insufficient_data',
                'message' => 'No completed futures candles were returned for the current session.',
                'candles' => [],
                'current_candle' => null,
                'vwap' => null,
                'rvol' => null,
                'rvol_sessions' => 0,
                'futures_oi' => $futuresOi,
                'futures_ltp' => $futuresLtp,
            ];
        }

        $currentCandle = $sessionCandles[array_key_last($sessionCandles)];
        $vwapVolume = 0.0;
        $sessionVolume = 0.0;

        foreach ($sessionCandles as $candle) {
            $typicalPrice = ($candle['high'] + $candle['low'] + $candle['close']) / 3;
            $vwapVolume += $typicalPrice * $candle['volume'];
            $sessionVolume += $candle['volume'];
        }

        $currentTime = CarbonImmutable::parse($currentCandle['time'], $timezone);
        $comparableVolumes = array_values(array_map(
            static fn (array $candle): float => $candle['volume'],
            array_filter($normalizedCandles, static function (array $candle) use ($currentTime, $timezone, $today): bool {
                $candleTime = CarbonImmutable::parse($candle['time'], $timezone);

                return $candleTime->toDateString() < $today
                    && $candleTime->format('H:i') === $currentTime->format('H:i');
            }),
        ));
        $averageComparableVolume = count($comparableVolumes) >= 3
            ? array_sum($comparableVolumes) / count($comparableVolumes)
            : null;

        return [
            'status' => 'ready',
            'message' => $averageComparableVolume === null
                ? 'At least three previous sessions at this time are required to calculate relative volume.'
                : null,
            'candles' => $sessionCandles,
            'current_candle' => $currentCandle,
            'vwap' => $sessionVolume > 0 ? $vwapVolume / $sessionVolume : null,
            'rvol' => $averageComparableVolume !== null && $averageComparableVolume > 0
                ? $currentCandle['volume'] / $averageComparableVolume
                : null,
            'rvol_sessions' => count($comparableVolumes),
            'futures_oi' => $futuresOi,
            'futures_ltp' => $futuresLtp,
        ];
    }

    private function previousCloseOi(string $token, string $date, int &$historyRequests): ?float
    {
        $cacheKey = "angelone.market-intelligence.previous-close-oi.{$date}.{$token}";
        $cached = Cache::get($cacheKey);

        if (is_array($cached) && array_key_exists('oi', $cached)) {
            return is_numeric($cached['oi']) ? (float) $cached['oi'] : null;
        }

        if ($historyRequests > 0) {
            Sleep::for(400)->milliseconds();
        }

        $historyRequests++;
        $history = $this->angelOne->openInterestHistory(
            $token,
            "{$date} 15:25",
            "{$date} 15:30",
        );
        $previousCloseOi = null;

        foreach ($history as $record) {
            $value = $record['oi'] ?? $record['openInterest'] ?? null;

            if (is_numeric($value)) {
                $previousCloseOi = (float) $value;
            }
        }

        Cache::put(
            $cacheKey,
            ['oi' => $previousCloseOi],
            now()->addMinutes($previousCloseOi === null ? 1 : 1440),
        );

        return $previousCloseOi;
    }

    private function previousTradingDate(): string
    {
        $date = CarbonImmutable::now(config('angelone.timezone'))->startOfDay()->subDay();
        $holidays = array_merge(...array_values(config('nse.trading_holidays', [])));

        while ($date->isWeekend() || in_array($date->toDateString(), $holidays, true)) {
            $date = $date->subDay();
        }

        return $date->toDateString();
    }

    private function strikeKey(float $strike): string
    {
        return number_format($strike, 4, '.', '');
    }

    private function expiryDate(string $expiry): ?CarbonImmutable
    {
        $date = CarbonImmutable::createFromFormat('!dMY', strtoupper($expiry), config('angelone.timezone'));

        return $date === false ? null : $date->startOfDay();
    }

    /**
     * @param  list<array<string, mixed>>  $records
     * @return list<array{symbol: string, ltp: float|null, change_pct: float|null, change: float|null, oi: float|null, change_oi: float|null}>
     */
    private function normalizeMovers(array $records): array
    {
        return array_values(array_filter(array_map(static function (array $record): ?array {
            $symbol = (string) ($record['tradingSymbol'] ?? $record['symbol'] ?? $record['name'] ?? '');

            if ($symbol === '') {
                return null;
            }

            return [
                'symbol' => $symbol,
                'ltp' => is_numeric($record['ltp'] ?? null) ? (float) $record['ltp'] : null,
                'change_pct' => is_numeric($record['percentChange'] ?? null) ? (float) $record['percentChange'] : null,
                'change' => is_numeric($record['netChange'] ?? null) ? (float) $record['netChange'] : null,
                'oi' => is_numeric($record['opnInterest'] ?? null) ? (float) $record['opnInterest'] : null,
                'change_oi' => is_numeric($record['netChangeOpnInterest'] ?? null) ? (float) $record['netChangeOpnInterest'] : null,
            ];
        }, $records)));
    }

    /**
     * @param  list<array<string, mixed>>  $records
     * @return list<array{underlying: string, pcr: float}>
     */
    private function normalizePutCallRatios(array $records): array
    {
        $ratios = [];

        foreach ($records as $record) {
            $underlying = (string) ($record['tradingSymbol'] ?? $record['symbol'] ?? $record['name'] ?? '');
            $ratio = $record['pcr'] ?? $record['putCallRatio'] ?? null;

            if ($underlying !== '' && is_numeric($ratio)) {
                $ratios[] = ['underlying' => $underlying, 'pcr' => (float) $ratio];
            }
        }

        return $ratios;
    }
}
