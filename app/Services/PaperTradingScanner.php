<?php

namespace App\Services;

use App\Models\PaperAlert;
use App\Models\PaperTrade;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class PaperTradingScanner
{
    private const PENDING_ENTRY_CACHE_KEY = 'angelone.pending_entry';

    private const OPEN_TRADE_CACHE_KEY = 'angelone.open_trade_state';

    private const ENTRY_PRICE_ATTEMPT_CACHE_KEY = 'angelone.paper_entry_price_attempt';

    private const REVERSAL_PRICE_ATTEMPT_CACHE_KEY = 'angelone.paper_reversal_price_attempt';

    private const ROLL_PRICE_ATTEMPT_CACHE_KEY = 'angelone.paper_roll_price_attempt';

    private const FLIP_EVENTS_CACHE_KEY = 'angelone.flip_events';

    private const FLIP_EVENTS_LIMIT = 50;

    public function __construct(
        private readonly AngelOneClient $angelOne,
        private readonly HeikinAshiSupertrend $indicator,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function scan(): array
    {
        if (! $this->angelOne->isConfigured()) {
            throw new RuntimeException('Complete the Angel One settings in the server .env file first.');
        }

        if ($this->angelOne->isRateLimited()) {
            return [
                'status' => 'rate_limited',
                'retry_at' => $this->angelOne->rateLimitRetryAt(),
            ];
        }

        $now = CarbonImmutable::now(config('angelone.timezone'));

        if ($now->isWeekend() || $now->format('H:i') < '09:15' || $now->format('H:i') > '15:30') {
            return ['status' => 'market_closed'];
        }

        $instruments = $this->angelOne->instruments();
        $future = $this->nearestInstrument($instruments, 'FUTIDX', $now);
        $closedCandles = $this->closedMarketCandles((string) $future['token'], $now);

        return $this->processClosedCandles($closedCandles, $future, $now);
    }

    /**
     * @param  list<array<int, string|int|float|null>>  $closedCandles
     * @param  array<string, mixed>  $future
     * @return array<string, mixed>
     */
    public function processClosedCandles(
        array $closedCandles,
        array $future,
        CarbonImmutable $now,
        bool $allowSignalProcessing = true,
    ): array {
        Cache::put('angelone.last_scan_at', $now->toIso8601String(), now()->addDay());

        $analysis = $this->indicator->analyze(
            $closedCandles,
            (int) config('angelone.atr_period'),
            (float) config('angelone.supertrend_multiplier'),
            (float) config('angelone.reference_offset_percent'),
        );

        if ($analysis === null) {
            return ['status' => 'warming_up'];
        }

        $snapshot = [
            'futures_symbol' => $future['symbol'],
            'futures_token' => (string) $future['token'],
            'futures_price' => $analysis['close'],
            'supertrend_price' => $analysis['supertrend_price'],
            'reference_price' => $analysis['reference_price'],
            'direction' => $analysis['direction'] === 1 ? 'bullish' : 'bearish',
            'candle_time' => $analysis['signal_time']->toIso8601String(),
        ];
        Cache::put('angelone.latest_snapshot', $snapshot, now()->addDay());

        if (! $allowSignalProcessing || $analysis['direction'] === $analysis['previous_direction']) {
            return ['status' => 'no_signal', 'snapshot' => $snapshot];
        }

        $signalTime = $analysis['signal_time'];
        $direction = $analysis['direction'] === -1 ? 'bearish' : 'bullish';
        $optionType = $direction === 'bearish' ? 'CE' : 'PE';
        $this->recordSupertrendFlip(
            $direction,
            $optionType,
            $signalTime,
            $analysis['close'],
            $analysis['supertrend_price'],
            $analysis['reference_price'],
            $now,
        );

        $openTrade = $this->openTradeState();
        $pendingEntry = [
            'direction' => $direction,
            'option_type' => $optionType,
            'futures_symbol' => $future['symbol'],
            'futures_token' => (string) $future['token'],
            'futures_price' => $analysis['close'],
            'reference_price' => $analysis['reference_price'],
            'signal_time' => $signalTime->toIso8601String(),
        ];
        Cache::forget(self::ENTRY_PRICE_ATTEMPT_CACHE_KEY);
        Cache::put(self::PENDING_ENTRY_CACHE_KEY, $pendingEntry, now()->addHours(12));

        return [
            'status' => $openTrade === null ? 'pending_entry' : 'pending_reversal',
            'direction' => $direction,
            'option_type' => $optionType,
            'snapshot' => $snapshot,
        ];
    }

    /**
     * @param  list<array<int, string|int|float|null>>  $closedCandles
     * @param  array<string, mixed>  $future
     * @return array<string, mixed>
     */
    public function processClosedCandlesSince(
        array $closedCandles,
        array $future,
        CarbonImmutable $now,
        CarbonImmutable $from,
    ): array {
        $result = null;

        foreach ($closedCandles as $index => $candle) {
            $candleTime = CarbonImmutable::parse((string) $candle[0], config('angelone.timezone'));

            if ($candleTime->lessThan($from)) {
                continue;
            }

            $result = $this->processClosedCandles(
                array_slice($closedCandles, 0, $index + 1),
                $future,
                $now,
            );
        }

        if ($result !== null) {
            return $result;
        }

        return $this->processClosedCandles($closedCandles, $future, $now, false);
    }

    /**
     * @param  array<string, mixed>  $future
     * @param  list<array<string, mixed>>  $instruments
     * @return array<string, mixed>
     */
    public function processFutureTick(
        float $futuresPrice,
        CarbonImmutable $tickTime,
        array $future,
        array $instruments,
    ): array {
        $openTradeState = $this->openTradeState();
        $openTrade = $openTradeState === null
            ? null
            : PaperTrade::query()->findOrFail($openTradeState['id']);

        if ($openTrade !== null && $openTrade->status !== 'open') {
            Cache::put(self::OPEN_TRADE_CACHE_KEY, [], now()->addDay());
            $openTrade = null;
        }

        $pendingEntry = Cache::get(self::PENDING_ENTRY_CACHE_KEY);
        $pendingEntry = is_array($pendingEntry) ? $pendingEntry : null;

        if ($pendingEntry !== null) {
            $signalTime = CarbonImmutable::parse($pendingEntry['signal_time'], config('angelone.timezone'));

            if (! $signalTime->isSameDay($tickTime)) {
                Cache::forget(self::PENDING_ENTRY_CACHE_KEY);
                Cache::forget(self::ENTRY_PRICE_ATTEMPT_CACHE_KEY);
                $pendingEntry = null;
            }
        }

        if ($openTrade !== null && $pendingEntry !== null) {
            $pendingSignalTime = CarbonImmutable::parse($pendingEntry['signal_time'], config('angelone.timezone'));
            $tradeSignalTime = CarbonImmutable::parse((string) $openTrade->signal_time, config('angelone.timezone'));

            if (! $pendingSignalTime->greaterThan($tradeSignalTime)
                || $pendingEntry['option_type'] === $openTrade->direction) {
                Cache::forget(self::PENDING_ENTRY_CACHE_KEY);
                $pendingEntry = null;
            } else {
                return $this->enterFromFlip(
                    $pendingEntry,
                    $futuresPrice,
                    $tickTime,
                    $future,
                    $instruments,
                    $openTrade,
                );
            }
        }

        if ($openTrade !== null) {
            if ($this->isMonthlyRolloverDue($openTrade, $tickTime)) {
                return $this->rollMonthlyPosition($openTrade, $futuresPrice, $tickTime, $instruments);
            }

            return ['status' => 'position_open'];
        }

        if ($pendingEntry === null) {
            return ['status' => 'no_action'];
        }

        return $this->enterFromFlip($pendingEntry, $futuresPrice, $tickTime, $future, $instruments);
    }

    /**
     * @param  array<string, mixed>  $pendingEntry
     * @param  array<string, mixed>  $future
     * @param  list<array<string, mixed>>  $instruments
     * @return array<string, mixed>
     */
    private function enterFromFlip(
        array $pendingEntry,
        float $futuresPrice,
        CarbonImmutable $tickTime,
        array $future,
        array $instruments,
        ?PaperTrade $previousTrade = null,
    ): array {
        if ($this->angelOne->isRateLimited()) {
            return ['status' => 'rate_limited', 'retry_at' => $this->angelOne->rateLimitRetryAt()];
        }

        $attemptCacheKey = $previousTrade === null
            ? self::ENTRY_PRICE_ATTEMPT_CACHE_KEY
            : self::REVERSAL_PRICE_ATTEMPT_CACHE_KEY;

        if (! Cache::add($attemptCacheKey, true, now()->addSeconds(15))) {
            return ['status' => 'retry_wait'];
        }

        $signalTime = CarbonImmutable::parse($pendingEntry['signal_time'], config('angelone.timezone'));
        $existingAlert = PaperAlert::query()
            ->where('signal_time', $signalTime)
            ->where('direction', $pendingEntry['direction'])
            ->first();

        if ($existingAlert !== null) {
            Cache::forget(self::PENDING_ENTRY_CACHE_KEY);

            return ['status' => 'duplicate_signal'];
        }

        $options = $this->atmOptions($instruments, $futuresPrice, $tickTime, true);
        $option = $options[$pendingEntry['option_type'] === 'CE' ? 'ce' : 'pe'];
        $exitPrice = $previousTrade === null
            ? null
            : $this->angelOne->ltp('NFO', $previousTrade->symbol, $previousTrade->token);
        $entryPrice = $this->angelOne->ltp('NFO', (string) $option['symbol'], (string) $option['token']);
        $exitReason = $pendingEntry['direction'] === 'bullish'
            ? 'NIFTY futures Supertrend flipped red to green; reversed into short PE'
            : 'NIFTY futures Supertrend flipped green to red; reversed into short CE';

        $result = DB::transaction(function () use (
            $previousTrade,
            $pendingEntry,
            $signalTime,
            $future,
            $option,
            $options,
            $entryPrice,
            $exitPrice,
            $exitReason,
            $futuresPrice,
            $tickTime,
        ): array {
            if ($previousTrade !== null && $exitPrice !== null) {
                $previousTrade->update([
                    'status' => 'closed',
                    'exit_price' => $exitPrice,
                    'exit_futures_price' => $futuresPrice,
                    'realized_pnl' => round(((float) $previousTrade->entry_price - $exitPrice) * $previousTrade->quantity, 2),
                    'exit_time' => $tickTime,
                    'exit_reason' => $exitReason,
                ]);
            }

            $trade = PaperTrade::query()->create([
                'strategy' => PaperTrade::STRATEGY_FUTURES_5M,
                'direction' => $pendingEntry['option_type'],
                'symbol' => (string) $option['symbol'],
                'token' => (string) $option['token'],
                'expiry' => $options['expiry']->format('Y-m-d'),
                'strike' => $options['strike'],
                'quantity' => max(1, (int) config('angelone.paper_lots')) * max(1, (int) ($option['lotsize'] ?? 1)),
                'entry_price' => $entryPrice,
                'entry_futures_price' => $futuresPrice,
                'futures_target_price' => null,
                'signal_time' => $signalTime,
                'entry_time' => $tickTime,
                'status' => 'open',
            ]);

            $alert = PaperAlert::query()->create([
                'direction' => $pendingEntry['direction'],
                'futures_symbol' => (string) $future['symbol'],
                'futures_token' => (string) $future['token'],
                'futures_price' => (float) $pendingEntry['futures_price'],
                'reference_price' => (float) $pendingEntry['reference_price'],
                'entry_futures_price' => $futuresPrice,
                'entry_trigger_price' => null,
                'option_type' => $pendingEntry['option_type'],
                'option_symbol' => (string) $option['symbol'],
                'option_token' => (string) $option['token'],
                'expiry' => $options['expiry']->format('Y-m-d'),
                'strike' => $options['strike'],
                'option_price' => $entryPrice,
                'signal_time' => $signalTime,
                'entry_time' => $tickTime,
                'paper_trade_id' => $trade->id,
            ]);

            return ['trade' => $trade, 'alert' => $alert];
        });

        Cache::forget(self::PENDING_ENTRY_CACHE_KEY);
        Cache::forget(self::ENTRY_PRICE_ATTEMPT_CACHE_KEY);
        Cache::forget(self::REVERSAL_PRICE_ATTEMPT_CACHE_KEY);
        Cache::forget(self::ROLL_PRICE_ATTEMPT_CACHE_KEY);
        Cache::put(self::OPEN_TRADE_CACHE_KEY, [
            'id' => $result['trade']->id,
            'direction' => $result['trade']->direction,
            'target_price' => null,
        ], now()->addDay());

        return [
            'status' => $previousTrade === null ? 'signal' : 'reversed',
            'direction' => $pendingEntry['direction'],
            'option_type' => $pendingEntry['option_type'],
            'option_symbol' => $result['trade']->symbol,
            'closed_option_symbol' => $previousTrade?->symbol,
            'option_price' => $entryPrice,
            'entry_futures_price' => $futuresPrice,
            'alert_id' => $result['alert']->id,
        ];
    }

    private function isMonthlyRolloverDue(PaperTrade $trade, CarbonImmutable $tickTime): bool
    {
        $expiryDate = CarbonImmutable::parse($trade->expiry, config('angelone.timezone'))->startOfDay();

        return $expiryDate->lessThan($tickTime->startOfDay())
            || ($expiryDate->isSameDay($tickTime) && $tickTime->format('H:i') >= '15:25');
    }

    /**
     * @param  list<array<string, mixed>>  $instruments
     * @return array<string, mixed>
     */
    private function rollMonthlyPosition(
        PaperTrade $trade,
        float $futuresPrice,
        CarbonImmutable $tickTime,
        array $instruments,
    ): array {
        if ($this->angelOne->isRateLimited()) {
            return ['status' => 'rate_limited', 'retry_at' => $this->angelOne->rateLimitRetryAt()];
        }

        if (! Cache::add(self::ROLL_PRICE_ATTEMPT_CACHE_KEY, true, now()->addSeconds(15))) {
            return ['status' => 'retry_wait'];
        }

        $options = $this->atmOptions($instruments, $futuresPrice, $tickTime, true);

        if ($options['expiry']->lessThanOrEqualTo(CarbonImmutable::parse($trade->expiry, config('angelone.timezone')))) {
            throw new RuntimeException('The next monthly NIFTY option expiry is not available for rollover.');
        }

        $nextOption = $options[$trade->direction === 'CE' ? 'ce' : 'pe'];
        $exitPrice = $this->angelOne->ltp('NFO', $trade->symbol, $trade->token);
        $entryPrice = $this->angelOne->ltp('NFO', (string) $nextOption['symbol'], (string) $nextOption['token']);
        $nextTrade = DB::transaction(function () use ($trade, $futuresPrice, $tickTime, $exitPrice, $entryPrice, $nextOption, $options): PaperTrade {
            $trade->update([
                'status' => 'closed',
                'exit_price' => $exitPrice,
                'exit_futures_price' => $futuresPrice,
                'realized_pnl' => round(((float) $trade->entry_price - $exitPrice) * $trade->quantity, 2),
                'exit_time' => $tickTime,
                'exit_reason' => 'Rolled into the next monthly expiry before expiry close',
            ]);

            return PaperTrade::query()->create([
                'strategy' => PaperTrade::STRATEGY_FUTURES_5M,
                'direction' => $trade->direction,
                'symbol' => (string) $nextOption['symbol'],
                'token' => (string) $nextOption['token'],
                'expiry' => $options['expiry']->format('Y-m-d'),
                'strike' => $options['strike'],
                'quantity' => max(1, (int) config('angelone.paper_lots')) * max(1, (int) ($nextOption['lotsize'] ?? 1)),
                'entry_price' => $entryPrice,
                'entry_futures_price' => $futuresPrice,
                'futures_target_price' => null,
                'signal_time' => $tickTime,
                'entry_time' => $tickTime,
                'status' => 'open',
            ]);
        });

        Cache::forget(self::ROLL_PRICE_ATTEMPT_CACHE_KEY);
        Cache::put(self::OPEN_TRADE_CACHE_KEY, [
            'id' => $nextTrade->id,
            'direction' => $nextTrade->direction,
            'target_price' => null,
        ], now()->addDay());

        return [
            'status' => 'rolled',
            'trade_id' => $nextTrade->id,
            'option_symbol' => $trade->symbol,
            'rolled_option_symbol' => $nextTrade->symbol,
            'expiry' => $nextTrade->expiry,
        ];
    }

    /**
     * @return array{future: array<string, mixed>, spot: array<string, mixed>, instruments: list<array<string, mixed>>}
     */
    public function streamContract(CarbonImmutable $now): array
    {
        $instruments = $this->angelOne->instruments();

        return [
            'future' => $this->nearestInstrument($instruments, 'FUTIDX', $now),
            'spot' => $this->niftySpotInstrument($instruments),
            'instruments' => $instruments,
        ];
    }

    /**
     * @return list<array<int, string|int|float|null>>
     */
    public function closedMarketCandles(string $token, CarbonImmutable $now): array
    {
        $historyStart = $now->subDays(7)->setTime(9, 15);
        $candles = $this->angelOne->candles(
            $token,
            $historyStart->format('Y-m-d H:i'),
            $now->format('Y-m-d H:i'),
        );
        $closedCandles = [];

        foreach ($candles as $candle) {
            if (! isset($candle[0])) {
                continue;
            }

            $candleTime = CarbonImmutable::parse((string) $candle[0], config('angelone.timezone'));
            $candleEnd = $candleTime->addMinutes(FiveMinuteCandleAggregator::INTERVAL_MINUTES);
            $sessionOpen = $candleTime->setTime(9, 15);
            $sessionClose = $candleTime->setTime(15, 30);

            if ($candleTime->lessThan($historyStart)
                || $candleTime->lessThan($sessionOpen)
                || $candleEnd->greaterThan($sessionClose)
                || $candleEnd->greaterThan($now)) {
                continue;
            }

            $closedCandles[$candleTime->getTimestamp()] = $candle;
        }

        ksort($closedCandles, SORT_NUMERIC);

        return array_values($closedCandles);
    }

    /**
     * @param  list<array<int, string|int|float|null>>  $cachedCandles
     * @param  list<array<int, string|int|float|null>>  $historicalCandles
     * @return list<array<int, string|int|float|null>>
     */
    public function mergeClosedCandles(array $cachedCandles, array $historicalCandles): array
    {
        $candlesByTime = [];

        foreach (array_merge($cachedCandles, $historicalCandles) as $candle) {
            if (! isset($candle[0])) {
                continue;
            }

            $timestamp = CarbonImmutable::parse((string) $candle[0], config('angelone.timezone'))->getTimestamp();
            $candlesByTime[$timestamp] = $candle;
        }

        ksort($candlesByTime, SORT_NUMERIC);

        return array_slice(array_values($candlesByTime), -500);
    }

    /**
     * @param  list<array<string, mixed>>  $instruments
     * @return array{strike: int, expiry: CarbonImmutable, ce: array<string, mixed>, pe: array<string, mixed>}
     */
    public function atmOptions(
        array $instruments,
        float $niftySpotPrice,
        CarbonImmutable $now,
        bool $useNextMonthlyInFinalSessions = false,
    ): array {
        $expiry = $this->nearestMonthlyExpiry($instruments, $now, $useNextMonthlyInFinalSessions);
        $strike = $this->atmStrike($niftySpotPrice);

        return [
            'strike' => $strike,
            'expiry' => $expiry,
            'ce' => $this->findOption($instruments, $expiry, $strike, 'CE'),
            'pe' => $this->findOption($instruments, $expiry, $strike, 'PE'),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $instruments
     * @return array{strike: int, expiry: CarbonImmutable, ce: array<string, mixed>, pe: array<string, mixed>}
     */
    public function weeklyAtmOptions(array $instruments, float $niftySpotPrice, CarbonImmutable $now): array
    {
        $expiry = $this->nearestWeeklyExpiry($instruments, $now);
        $strike = $this->atmStrike($niftySpotPrice);

        return [
            'strike' => $strike,
            'expiry' => $expiry,
            'ce' => $this->findOption($instruments, $expiry, $strike, 'CE'),
            'pe' => $this->findOption($instruments, $expiry, $strike, 'PE'),
        ];
    }

    public function atmStrike(float $niftyPrice): int
    {
        return (int) (round($niftyPrice / 50) * 50);
    }

    /**
     * @param  list<array<string, mixed>>  $instruments
     * @return array<string, mixed>
     */
    private function niftySpotInstrument(array $instruments): array
    {
        foreach ($instruments as $instrument) {
            if (($instrument['name'] ?? null) === 'NIFTY'
                && ($instrument['exch_seg'] ?? null) === 'NSE'
                && ($instrument['instrumenttype'] ?? null) === 'AMXIDX'
                && isset($instrument['token'], $instrument['symbol'])) {
                return $instrument;
            }
        }

        throw new RuntimeException('No NIFTY spot index instrument was found.');
    }

    /**
     * @param  list<array<string, mixed>>  $instruments
     * @return array<string, mixed>
     */
    private function nearestInstrument(array $instruments, string $instrumentType, CarbonImmutable $now): array
    {
        $eligible = array_values(array_filter($instruments, function (array $instrument) use ($instrumentType, $now): bool {
            return ($instrument['name'] ?? null) === 'NIFTY'
                && ($instrument['exch_seg'] ?? null) === 'NFO'
                && ($instrument['instrumenttype'] ?? null) === $instrumentType
                && $this->expiryDate((string) ($instrument['expiry'] ?? ''))?->greaterThanOrEqualTo($now->startOfDay());
        }));

        usort($eligible, fn (array $left, array $right): int => $this->expiryDate((string) $left['expiry'])->getTimestamp() <=> $this->expiryDate((string) $right['expiry'])->getTimestamp());

        if (! isset($eligible[0]['token'], $eligible[0]['symbol'])) {
            throw new RuntimeException("No current NIFTY {$instrumentType} contract was found.");
        }

        return $eligible[0];
    }

    /**
     * @param  list<array<string, mixed>>  $instruments
     */
    private function nearestMonthlyExpiry(
        array $instruments,
        CarbonImmutable $now,
        bool $useNextMonthlyInFinalSessions = false,
    ): CarbonImmutable {
        $expiriesByMonth = [];

        foreach ($instruments as $instrument) {
            if (($instrument['name'] ?? null) !== 'NIFTY'
                || ($instrument['exch_seg'] ?? null) !== 'NFO'
                || ($instrument['instrumenttype'] ?? null) !== 'OPTIDX') {
                continue;
            }

            $expiry = $this->expiryDate((string) ($instrument['expiry'] ?? ''));

            if ($expiry === null || $expiry->lessThan($now->startOfDay())) {
                continue;
            }

            $month = $expiry->format('Y-m');

            if (! isset($expiriesByMonth[$month]) || $expiry->greaterThan($expiriesByMonth[$month])) {
                $expiriesByMonth[$month] = $expiry;
            }
        }

        if ($expiriesByMonth === []) {
            throw new RuntimeException('No current NIFTY monthly option expiry was found.');
        }

        ksort($expiriesByMonth);
        $monthlyExpiries = array_values($expiriesByMonth);
        $expiry = $monthlyExpiries[0];

        if ($useNextMonthlyInFinalSessions && $this->isWithinFinalMonthlySessions($now, $expiry)) {
            foreach ($monthlyExpiries as $monthlyExpiry) {
                if ($monthlyExpiry->greaterThan($expiry)) {
                    return $monthlyExpiry;
                }
            }

            throw new RuntimeException('The next monthly NIFTY option expiry is not available for entry.');
        }

        return $expiry;
    }

    /**
     * @param  list<array<string, mixed>>  $instruments
     */
    private function nearestWeeklyExpiry(array $instruments, CarbonImmutable $now): CarbonImmutable
    {
        $eligibleExpiries = [];

        foreach ($instruments as $instrument) {
            if (($instrument['name'] ?? null) !== 'NIFTY'
                || ($instrument['exch_seg'] ?? null) !== 'NFO'
                || ($instrument['instrumenttype'] ?? null) !== 'OPTIDX') {
                continue;
            }

            $expiry = $this->expiryDate((string) ($instrument['expiry'] ?? ''));

            if ($expiry !== null && $expiry->greaterThanOrEqualTo($now->startOfDay())) {
                $eligibleExpiries[$expiry->format('Y-m-d')] = $expiry;
            }
        }

        if ($eligibleExpiries === []) {
            throw new RuntimeException('No upcoming NIFTY weekly option expiry was found.');
        }

        usort($eligibleExpiries, fn (CarbonImmutable $left, CarbonImmutable $right): int => $left->getTimestamp() <=> $right->getTimestamp());

        return $eligibleExpiries[0];
    }

    private function isWithinFinalMonthlySessions(CarbonImmutable $today, CarbonImmutable $expiry): bool
    {
        if ($today->isSameDay($expiry)) {
            return true;
        }

        if ($today->greaterThan($expiry)) {
            return false;
        }

        $sessionCount = 0;
        $date = $today->startOfDay();

        while ($date->lessThan($expiry)) {
            if ($this->isNseTradingSession($date)) {
                $sessionCount++;
            }

            $date = $date->addDay();
        }

        return $sessionCount <= 5;
    }

    private function isNseTradingSession(CarbonImmutable $date): bool
    {
        if ($date->isWeekend()) {
            return false;
        }

        $holidays = config('nse.trading_holidays.'.$date->format('Y'));

        if (! is_array($holidays)) {
            throw new RuntimeException(
                'NSE trading holiday calendar is missing for '.$date->format('Y').'; update config/nse.php.',
            );
        }

        return ! in_array($date->format('Y-m-d'), $holidays, true);
    }

    /**
     * @param  list<array<string, mixed>>  $instruments
     * @return array<string, mixed>
     */
    private function findOption(array $instruments, CarbonImmutable $expiry, int $strike, string $optionType): array
    {
        foreach ($instruments as $instrument) {
            $instrumentStrike = isset($instrument['strike']) ? (int) round(((float) $instrument['strike']) / 100) : null;

            if (($instrument['name'] ?? null) === 'NIFTY'
                && ($instrument['exch_seg'] ?? null) === 'NFO'
                && ($instrument['instrumenttype'] ?? null) === 'OPTIDX'
                && ($instrument['symbol'] ?? null) !== null
                && str_ends_with((string) $instrument['symbol'], $optionType)
                && $instrumentStrike === $strike
                && $this->expiryDate((string) ($instrument['expiry'] ?? ''))?->isSameDay($expiry)) {
                return $instrument;
            }
        }

        throw new RuntimeException("The monthly-expiry NIFTY {$strike} {$optionType} contract was not found.");
    }

    /**
     * @return array{id: int, direction: string, target_price: float|null}|null
     */
    private function openTradeState(): ?array
    {
        $cachedTrade = Cache::get(self::OPEN_TRADE_CACHE_KEY);

        if (is_array($cachedTrade)) {
            return $cachedTrade === [] ? null : $cachedTrade;
        }

        $trade = PaperTrade::query()
            ->where('strategy', PaperTrade::STRATEGY_FUTURES_5M)
            ->where('status', 'open')
            ->latest('signal_time')
            ->first();

        if ($trade === null) {
            Cache::put(self::OPEN_TRADE_CACHE_KEY, [], now()->addDay());

            return null;
        }

        $tradeState = [
            'id' => $trade->id,
            'direction' => $trade->direction,
            'target_price' => $trade->futures_target_price === null
                ? null
                : (float) $trade->futures_target_price,
        ];
        Cache::put(self::OPEN_TRADE_CACHE_KEY, $tradeState, now()->addDay());

        return $tradeState;
    }

    private function expiryDate(string $expiry): ?CarbonImmutable
    {
        if ($expiry === '') {
            return null;
        }

        foreach (['dMY', 'Y-m-d'] as $format) {
            $date = CarbonImmutable::createFromFormat('!'.$format, strtoupper($expiry), config('angelone.timezone'));

            if ($date !== false) {
                return $date;
            }
        }

        return null;
    }

    private function recordSupertrendFlip(
        string $direction,
        string $optionType,
        CarbonImmutable $signalTime,
        float $futuresClose,
        float $supertrendPrice,
        float $referencePrice,
        CarbonImmutable $detectedAt,
    ): void {
        $eventId = hash('sha256', $direction.'|'.$signalTime->toIso8601String());
        $events = Cache::get(self::FLIP_EVENTS_CACHE_KEY, []);
        $events = is_array($events) ? $events : [];

        foreach ($events as $event) {
            if (is_array($event) && ($event['id'] ?? null) === $eventId) {
                return;
            }
        }

        $events[] = [
            'id' => $eventId,
            'direction' => $direction,
            'option_type' => $optionType,
            'signal_time' => $signalTime->toIso8601String(),
            'detected_at' => $detectedAt->toIso8601String(),
            'futures_close' => $futuresClose,
            'supertrend_price' => $supertrendPrice,
            'reference_price' => $referencePrice,
        ];

        Cache::put(
            self::FLIP_EVENTS_CACHE_KEY,
            array_slice($events, -self::FLIP_EVENTS_LIMIT),
            now()->addDay(),
        );
    }
}
