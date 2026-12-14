<?php

namespace App\Services;

use App\Models\PaperTrade;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class AtmOptionSupertrendStrategy
{
    private const STATUS_CACHE_KEY = 'angelone.atm_options_1m.status';

    private const OPEN_TRADE_CACHE_KEY = 'angelone.atm_options_1m.open_trade';

    private const PENDING_ENTRY_CACHE_KEY = 'angelone.atm_options_1m.pending_entry';

    /** No new entries are accepted at or after this time (HH:MM, IST). */
    private const ENTRY_CUTOFF_TIME = '14:35';

    /** Any open trade is force-closed at or after this time (HH:MM, IST). */
    private const SQUAREOFF_TIME = '15:20';

    private const HISTORY_CACHE_PREFIX = 'angelone.atm_options_1m.candles.';

    private const HISTORY_RETRY_CACHE_PREFIX = 'angelone.atm_options_1m.history_retry.';

    private const HISTORY_WINDOW_CACHE_PREFIX = 'angelone.atm_options_1m.history_window.';

    private const MAX_CANDLES = 3000;

    /** @var array<string, list<array<int, string|int|float|null>>> */
    private array $candlesByToken = [];

    /**
     * Last computed direction per token: 1=green, -1=red.
     *
     * @var array<string, int>
     */
    private array $directionsByToken = [];

    /**
     * Direction from the previous candle — used to detect flips without
     * re-running the full analysis twice.
     *
     * @var array<string, int>
     */
    private array $prevDirectionsByToken = [];

    /** @var array<string, float> */
    private array $supertrendPricesByToken = [];

    /** @var array<string, bool> */
    private array $historyReadyByToken = [];

    /** @var array<string, string> CE or PE */
    private array $optionTypesByToken = [];

    /** @var array<string, OneMinuteCandleAggregator> */
    private array $aggregators = [];

    private ?array $atmOptions = null;

    private ?PaperTrade $cachedOpenTrade = null;

    private bool $openTradeLoaded = false;

    public function __construct(
        private readonly AngelOneClient $angelOne,
        private readonly HeikinAshiSupertrend $indicator,
    ) {}

    /**
     * @param  array{strike: int, expiry: CarbonImmutable, ce: array<string, mixed>, pe: array<string, mixed>}  $atmOptions
     */
    public function setAtmOptions(array $atmOptions, CarbonImmutable $now): void
    {
        $this->atmOptions = $atmOptions;
        $openTrade = $this->openTrade();
        $activeTokens = [];

        foreach (['CE' => 'ce', 'PE' => 'pe'] as $optionType => $contractKey) {
            $token = (string) $atmOptions[$contractKey]['token'];
            $activeTokens[] = $token;
            $this->optionTypesByToken[$token] = $optionType;
            $this->ensureTokenState($token, $now);
        }

        // Clear a pending entry when the ATM strike changes or the day rolls.
        $pendingEntry = $this->pendingEntry();

        if ($pendingEntry !== null) {
            $signalTime = CarbonImmutable::parse((string) $pendingEntry['signal_time'], config('angelone.timezone'));

            if (! in_array((string) $pendingEntry['token'], $activeTokens, true)
                || ! $signalTime->isSameDay($now)) {
                $this->clearPendingEntry();
            }
        }

        // Keep tracking the open-trade token even after the ATM strike changes.
        if ($openTrade !== null && ! in_array((string) $openTrade->token, $activeTokens, true)) {
            $this->optionTypesByToken[(string) $openTrade->token] = $openTrade->direction;
            $this->ensureTokenState((string) $openTrade->token, $now);
        }

        $this->updateStatus($now);
    }

    /**
     * @return list<string>
     */
    public function subscriptionTokens(): array
    {
        $tokens = [];

        if ($this->atmOptions !== null) {
            $tokens[] = (string) $this->atmOptions['ce']['token'];
            $tokens[] = (string) $this->atmOptions['pe']['token'];
        }

        $openTrade = $this->openTrade();

        if ($openTrade !== null) {
            $tokens[] = (string) $openTrade->token;
        }

        return array_values(array_unique($tokens));
    }

    /**
     * Force-close any open position at or after the intraday squareoff time.
     * Call this on every incoming tick so the close fires as soon as a tick
     * arrives at or after SQUAREOFF_TIME.
     *
     * @return array{status: string, option_type?: string, option_symbol?: string, exit_price?: float, trade_id?: int}
     */
    public function squareOffIfDue(CarbonImmutable $tickTime, float $price): array
    {
        if ($tickTime->format('H:i') < self::SQUAREOFF_TIME) {
            return ['status' => 'not_due'];
        }

        $openTrade = $this->openTrade();

        if ($openTrade === null) {
            $this->clearPendingEntry();

            return ['status' => 'no_open_trade'];
        }

        Log::info('ATM option strategy intraday squareoff triggered.', [
            'trade_id' => $openTrade->id,
            'symbol' => $openTrade->symbol,
            'squareoff_time' => self::SQUAREOFF_TIME,
            'tick_time' => $tickTime->toIso8601String(),
        ]);

        return $this->closeTrade(
            $openTrade,
            $price,
            $tickTime,
            $tickTime,
            null,
            'Intraday squareoff at '.self::SQUAREOFF_TIME.' IST',
        );
    }

    /**
     * Process one tick for the given option token.
     *
     * Entry logic (in order):
     *   1. The option's 1-minute candle closes.
     *   2. Supertrend is recomputed on regular OHLC candles (ATR 10, mult 3).
     *   3. If the token's Supertrend flipped green→red on this candle AND the
     *      opposite token is currently green → store a pending entry for this
     *      token (overwrites any previous pending entry for the same token).
     *   4. On every red candle while there is a pending entry for this token:
     *      if close < previous candle low → open a short paper trade.
     *   5. Cancel the pending entry if the token flips back green.
     *
     * Exit logic:
     *   - When the held token's Supertrend flips red→green → close the trade.
     *
     * @return array{status: string, option_type?: string, option_symbol?: string, entry_price?: float, exit_price?: float, trade_id?: int}
     */
    public function processTick(string $token, float $price, CarbonImmutable $tickTime, ?float $niftySpotPrice = null): array
    {
        $this->retryHistoryIfDue($tickTime);

        if (! isset($this->aggregators[$token])) {
            return ['status' => 'ignored'];
        }

        // ── Stage 2: capture first tick of next candle as the entry price ─
        // A confirmed entry was stored when the signal candle closed. The very
        // first price tick that arrives in the new minute is the real open
        // price at which you would be filled, so we use that as entry_price.
        $confirmedEntry = $this->confirmedEntry();

        if ($confirmedEntry !== null && $confirmedEntry['token'] === $token) {
            $signalMinute = CarbonImmutable::parse((string) $confirmedEntry['signal_time'], config('angelone.timezone'))
                ->startOfMinute();
            $tickMinute = $tickTime->startOfMinute();

            // Only fire once we are in a minute strictly after the signal candle.
            if ($tickMinute->greaterThan($signalMinute)) {
                $this->clearConfirmedEntry();

                return $this->openTradeNow(
                    $confirmedEntry,
                    $price,
                    $tickTime,
                    $niftySpotPrice,
                );
            }
        }

        $closedCandle = $this->aggregators[$token]->addTick($tickTime, $price);

        if ($closedCandle === null) {
            return ['status' => 'collecting'];
        }

        // ── Append the closed candle ──────────────────────────────────────
        $candles = $this->candlesByToken[$token] ?? [];
        $closedCandleTime = CarbonImmutable::parse((string) $closedCandle[0], config('angelone.timezone'));
        $lastCandleTime = isset($candles[array_key_last($candles)][0])
            ? CarbonImmutable::parse((string) $candles[array_key_last($candles)][0], config('angelone.timezone'))
            : null;

        if ($lastCandleTime !== null && $closedCandleTime->lessThanOrEqualTo($lastCandleTime)) {
            return ['status' => 'duplicate_candle'];
        }

        $candles[] = $closedCandle;
        $candles = array_slice($candles, -self::MAX_CANDLES);
        $this->candlesByToken[$token] = $candles;
        Cache::put($this->historyCacheKey($token), $candles, now()->addDays(8));

        // ── Recompute Supertrend ──────────────────────────────────────────
        $analysis = $this->indicator->analyzeRegularCandles(
            $candles,
            (int) config('angelone.atr_period'),
            (float) config('angelone.supertrend_multiplier'),
        );

        if ($analysis === null) {
            $this->updateStatus($tickTime);

            return ['status' => 'warming_up'];
        }

        // Track per-token previous direction before updating.
        $this->prevDirectionsByToken[$token] = $analysis['previous_direction'];
        $this->directionsByToken[$token] = $analysis['direction'];
        $this->supertrendPricesByToken[$token] = $analysis['supertrend_price'];
        $this->clearHistoryRetryIfReady($token, count($candles), $tickTime);

        $currentDirection = $analysis['direction'];
        $previousDirection = $analysis['previous_direction'];

        // ── Exit: held option flipped red→green ───────────────────────────
        $openTrade = $this->openTrade();

        if ($openTrade !== null
            && (string) $openTrade->token === $token
            && $previousDirection === -1
            && $currentDirection === 1) {
            return $this->closeTrade(
                $openTrade,
                (float) $closedCandle[4],
                $closedCandleTime->addMinute(),
                $tickTime,
                $niftySpotPrice,
                'Held option Supertrend flipped red to green on a 1-minute candle close',
            );
        }

        if ($openTrade !== null) {
            $this->updateStatus($tickTime);

            return ['status' => 'position_open'];
        }

        // ── Below here: no open trade, look for entries ───────────────────
        $optionType = $this->optionTypesByToken[$token] ?? null;

        if ($optionType === null || $this->atmOptions === null || ! $this->isCurrentToken($token)) {
            $this->updateStatus($tickTime);

            return ['status' => 'no_action'];
        }

        $oppositeToken = $this->oppositeToken($optionType);

        if (! ($this->historyReadyByToken[$token] ?? false)
            || $oppositeToken === null
            || ! ($this->historyReadyByToken[$oppositeToken] ?? false)) {
            $this->updateStatus($tickTime);

            return ['status' => 'history_incomplete'];
        }

        // Cancel this token's pending entry if it flipped back green.
        $pendingEntry = $this->pendingEntry();

        if ($pendingEntry !== null
            && $pendingEntry['token'] === $token
            && $currentDirection === 1) {
            $this->clearPendingEntry();
            $pendingEntry = null;
        }

        // ── Detect green→red flip → store pending entry (before cutoff) ──
        // Also detect "red at open": if the direction is red on the first
        // computable candle of the session (9:15–9:26 window), treat it as
        // an entry signal — the option opened the day already in a downtrend.
        if ($closedCandleTime->format('H:i') < self::ENTRY_CUTOFF_TIME) {
            $oppositeDirection = $this->directionsByToken[$oppositeToken] ?? null;

            $isFlip = $previousDirection === 1 && $currentDirection === -1;
            $isRedAtOpen = $currentDirection === -1
                && $closedCandleTime->format('H:i') <= '09:26'
                && $closedCandleTime->format('H:i') >= '09:15'
                && $pendingEntry === null;

            if (($isFlip || $isRedAtOpen) && $oppositeDirection === 1) {
                $this->storePendingEntry([
                    'token' => $token,
                    'option_type' => $optionType,
                    'signal_time' => $closedCandleTime->toIso8601String(),
                ]);
                $pendingEntry = $this->pendingEntry();
            }
        }

        // ── Entry confirmation: pending token is red, check previous low ──
        if ($pendingEntry === null
            || $pendingEntry['token'] !== $token
            || $currentDirection !== -1) {
            $this->updateStatus($tickTime);

            return ['status' => $pendingEntry === null ? 'no_action' : 'waiting_for_entry'];
        }

        // Block entry at or after cutoff time.
        if ($closedCandleTime->format('H:i') >= self::ENTRY_CUTOFF_TIME) {
            $this->clearPendingEntry();
            $this->updateStatus($tickTime);

            return ['status' => 'entry_cutoff'];
        }

        // The opposite option must still be green at the time of entry.
        $oppositeIsGreen = ($this->directionsByToken[$oppositeToken] ?? null) === 1;

        // Close < previous candle low (index -2 of the candle array).
        $previousCandle = $candles[count($candles) - 2] ?? null;
        $closedBelowPreviousLow = is_array($previousCandle)
            && is_numeric($previousCandle[3])
            && (float) $closedCandle[4] < (float) $previousCandle[3];

        if (! $oppositeIsGreen || ! $closedBelowPreviousLow) {
            $this->updateStatus($tickTime);

            return ['status' => 'waiting_for_entry'];
        }

        return $this->openTradeForSignal(
            $pendingEntry,
            $closedCandle,
            $closedCandleTime,
            $niftySpotPrice,
            $tickTime,
        );
    }

    // ── Private helpers ───────────────────────────────────────────────────

    private function ensureTokenState(string $token, CarbonImmutable $now): void
    {
        $this->aggregators[$token] ??= new OneMinuteCandleAggregator;
        $this->candlesByToken[$token] = $this->loadCandles($token, $now);
        $this->refreshDirection($token);
    }

    /**
     * @return list<array<int, string|int|float|null>>
     */
    private function loadCandles(string $token, CarbonImmutable $now, bool $forceRefresh = false): array
    {
        $cacheKey = $this->historyCacheKey($token);
        $cachedCandles = Cache::get($cacheKey, []);
        $cachedCandles = is_array($cachedCandles) ? $cachedCandles : [];
        $minimumCandles = (int) config('angelone.atr_period') + 2;
        $historyStart = $now->subDays(7)->setTime(9, 15);
        $latestCandleTime = isset($cachedCandles[array_key_last($cachedCandles)][0])
            ? CarbonImmutable::parse((string) $cachedCandles[array_key_last($cachedCandles)][0], config('angelone.timezone'))
            : null;
        $historyWindowStart = Cache::get($this->historyWindowCacheKey($token));
        $historyWindowIsVerified = is_string($historyWindowStart)
            && CarbonImmutable::parse($historyWindowStart, config('angelone.timezone'))->lessThanOrEqualTo($historyStart);
        $cacheIsFresh = count($cachedCandles) >= $minimumCandles
            && $latestCandleTime !== null
            && $latestCandleTime->greaterThanOrEqualTo($now->startOfMinute()->subMinute())
            && ($historyWindowIsVerified || count($cachedCandles) < 500);

        if (! $forceRefresh && $cacheIsFresh) {
            $this->historyReadyByToken[$token] = $historyWindowIsVerified || count($cachedCandles) < 500;

            return $cachedCandles;
        }

        $scheduledRetry = Cache::get($this->historyRetryCacheKey($token, $now));

        if (! $forceRefresh && is_array($scheduledRetry) && isset($scheduledRetry['retry_at'])
            && $now->lessThan(CarbonImmutable::parse((string) $scheduledRetry['retry_at'], config('angelone.timezone')))) {
            $this->historyReadyByToken[$token] = $historyWindowIsVerified || count($cachedCandles) < 500;

            return $cachedCandles;
        }

        try {
            if ($this->angelOne->isRateLimited()) {
                throw new \RuntimeException('Angel One historical candle cooldown is active until '.$this->angelOne->rateLimitRetryAt().'.');
            }

            $historicalCandles = $this->closedOptionCandles(
                $this->angelOne->candles(
                    $token,
                    $historyStart->format('Y-m-d H:i'),
                    $now->format('Y-m-d H:i'),
                    'ONE_MINUTE',
                ),
                $historyStart,
                $now,
            );
            $candles = $this->mergeCandles($historicalCandles, $cachedCandles);

            if (count($candles) < $minimumCandles) {
                $message = $historicalCandles === []
                    ? 'Angel One returned no closed 1-minute option candles.'
                    : 'Only '.count($candles).' closed 1-minute option candles are available; '.$minimumCandles.' are required.';
                $this->scheduleHistoryRetry($token, $now, $message);
            } else {
                Cache::forget($this->historyRetryCacheKey($token, $now));

                if ($historicalCandles !== []) {
                    Cache::put(
                        $this->historyWindowCacheKey($token),
                        $historyStart->toIso8601String(),
                        now()->addDays(8),
                    );
                    $historyWindowIsVerified = true;
                }
            }

            Cache::put($cacheKey, $candles, now()->addDays(8));
            $this->historyReadyByToken[$token] = $historyWindowIsVerified || count($candles) < 500;

            return $candles;
        } catch (Throwable $exception) {
            $this->scheduleHistoryRetry($token, $now, $exception->getMessage());
            Log::warning('ATM option Supertrend candle backfill failed.', [
                'token' => $token,
                'error' => $exception->getMessage(),
                'cached_candle_count' => count($cachedCandles),
            ]);
            $this->historyReadyByToken[$token] = $historyWindowIsVerified || count($cachedCandles) < 500;

            return $cachedCandles;
        }
    }

    /**
     * @param  list<array<int, string|int|float|null>>  $candles
     * @return list<array<int, string|int|float|null>>
     */
    private function closedOptionCandles(array $candles, CarbonImmutable $historyStart, CarbonImmutable $now): array
    {
        $closedCandles = [];

        foreach ($candles as $candle) {
            if (! isset($candle[0])) {
                continue;
            }

            $candleTime = CarbonImmutable::parse((string) $candle[0], config('angelone.timezone'));
            $candleEnd = $candleTime->addMinute();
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

        return array_slice(array_values($closedCandles), -self::MAX_CANDLES);
    }

    /**
     * @param  list<array<int, string|int|float|null>>  $first
     * @param  list<array<int, string|int|float|null>>  $second
     * @return list<array<int, string|int|float|null>>
     */
    private function mergeCandles(array $first, array $second): array
    {
        $candlesByTime = [];

        foreach (array_merge($first, $second) as $candle) {
            if (isset($candle[0])) {
                $candlesByTime[(string) $candle[0]] = $candle;
            }
        }

        uasort($candlesByTime, fn (array $left, array $right): int => strcmp((string) $left[0], (string) $right[0]));

        return array_slice(array_values($candlesByTime), -self::MAX_CANDLES);
    }

    /**
     * Recompute and store the current direction for a token from its full
     * candle history.  Used on startup and after history retries.
     */
    private function refreshDirection(string $token): void
    {
        $candles = $this->candlesByToken[$token] ?? [];
        $analysis = $this->indicator->analyzeRegularCandles(
            $candles,
            (int) config('angelone.atr_period'),
            (float) config('angelone.supertrend_multiplier'),
        );

        if ($analysis !== null) {
            $this->prevDirectionsByToken[$token] = $analysis['previous_direction'];
            $this->directionsByToken[$token] = $analysis['direction'];
            $this->supertrendPricesByToken[$token] = $analysis['supertrend_price'];
        } else {
            unset(
                $this->prevDirectionsByToken[$token],
                $this->directionsByToken[$token],
                $this->supertrendPricesByToken[$token],
            );
        }
    }

    private function retryHistoryIfDue(CarbonImmutable $now): void
    {
        foreach ($this->subscriptionTokens() as $token) {
            $retry = Cache::get($this->historyRetryCacheKey($token, $now));

            if (! is_array($retry) || ! isset($retry['retry_at'])) {
                continue;
            }

            $retryAt = CarbonImmutable::parse((string) $retry['retry_at'], config('angelone.timezone'));

            if ($now->greaterThanOrEqualTo($retryAt)) {
                $this->candlesByToken[$token] = $this->loadCandles($token, $now, true);
                $this->refreshDirection($token);
                $this->updateStatus($now);
            }
        }
    }

    private function scheduleHistoryRetry(string $token, CarbonImmutable $now, string $error): void
    {
        $retryAt = $this->angelOne->rateLimitRetryAt();
        $retryAt = $retryAt !== null
            ? CarbonImmutable::parse($retryAt, config('angelone.timezone'))
            : $now->addMinutes(15);

        Cache::put($this->historyRetryCacheKey($token, $now), [
            'retry_at' => $retryAt->toIso8601String(),
            'error' => $error,
        ], now()->addDay());
    }

    private function clearHistoryRetryIfReady(string $token, int $candleCount, CarbonImmutable $now): void
    {
        if (($this->historyReadyByToken[$token] ?? false)
            && $candleCount >= (int) config('angelone.atr_period') + 2) {
            Cache::forget($this->historyRetryCacheKey($token, $now));
        }
    }

    private function historyCacheKey(string $token): string
    {
        return self::HISTORY_CACHE_PREFIX.hash('sha256', $token);
    }

    private function historyWindowCacheKey(string $token): string
    {
        return self::HISTORY_WINDOW_CACHE_PREFIX.hash('sha256', $token);
    }

    private function historyRetryCacheKey(string $token, CarbonImmutable $now): string
    {
        return self::HISTORY_RETRY_CACHE_PREFIX.hash('sha256', $now->toDateString().'|'.$token);
    }

    private function storePendingEntry(array $pendingEntry): void
    {
        Cache::put(self::PENDING_ENTRY_CACHE_KEY, $pendingEntry, now()->addHours(12));
    }

    private function pendingEntry(): ?array
    {
        $entry = Cache::get(self::PENDING_ENTRY_CACHE_KEY);

        return is_array($entry) ? $entry : null;
    }

    private function clearPendingEntry(): void
    {
        Cache::forget(self::PENDING_ENTRY_CACHE_KEY);
    }

    /**
     * @param  array<string, mixed>  $pendingEntry
     * @param  array<int, string|int|float|null>  $candle
     * @return array{status: string, option_type: string, option_symbol: string, entry_price: float, trade_id: int}
     */
    private function openTradeForSignal(
        array $pendingEntry,
        array $candle,
        CarbonImmutable $signalCandleTime,
        ?float $niftySpotPrice,
        CarbonImmutable $detectedAt,
    ): array {
        if ($this->atmOptions === null) {
            return ['status' => 'no_action'];
        }

        $optionType = (string) $pendingEntry['option_type'];
        $contract = $this->atmOptions[$optionType === 'CE' ? 'ce' : 'pe'];

        $trade = PaperTrade::query()->create([
            'strategy' => PaperTrade::STRATEGY_ATM_OPTIONS_1M,
            'direction' => $optionType,
            'symbol' => (string) $contract['symbol'],
            'token' => (string) $contract['token'],
            'expiry' => $this->atmOptions['expiry']->format('Y-m-d'),
            'strike' => (int) $this->atmOptions['strike'],
            'quantity' => max(1, (int) config('angelone.paper_lots')) * max(1, (int) ($contract['lotsize'] ?? 1)),
            'entry_price' => (float) $candle[4],
            'entry_futures_price' => $niftySpotPrice,
            'signal_time' => $signalCandleTime,
            'entry_time' => $signalCandleTime,
            'status' => 'open',
        ]);

        $this->cachedOpenTrade = $trade;
        $this->openTradeLoaded = true;
        Cache::put(self::OPEN_TRADE_CACHE_KEY, $trade->id, now()->addDay());
        $this->clearPendingEntry();
        $this->updateStatus($detectedAt);

        return [
            'status' => 'entry',
            'option_type' => $optionType,
            'option_symbol' => $trade->symbol,
            'entry_price' => (float) $candle[4],
            'trade_id' => $trade->id,
        ];
    }

    private function oppositeToken(string $optionType): ?string
    {
        if ($this->atmOptions === null) {
            return null;
        }

        return (string) $this->atmOptions[$optionType === 'CE' ? 'pe' : 'ce']['token'];
    }

    private function isCurrentToken(string $token): bool
    {
        return $this->atmOptions !== null
            && in_array($token, [
                (string) $this->atmOptions['ce']['token'],
                (string) $this->atmOptions['pe']['token'],
            ], true);
    }

    private function openTrade(): ?PaperTrade
    {
        if ($this->openTradeLoaded) {
            return $this->cachedOpenTrade;
        }

        $cachedTradeId = Cache::get(self::OPEN_TRADE_CACHE_KEY);

        $this->cachedOpenTrade = is_numeric($cachedTradeId)
            ? PaperTrade::query()->whereKey((int) $cachedTradeId)->where('status', 'open')->first()
            : PaperTrade::query()
                ->where('strategy', PaperTrade::STRATEGY_ATM_OPTIONS_1M)
                ->where('status', 'open')
                ->latest('signal_time')
                ->first();

        if ($this->cachedOpenTrade !== null) {
            Cache::put(self::OPEN_TRADE_CACHE_KEY, $this->cachedOpenTrade->id, now()->addDay());
        } else {
            Cache::put(self::OPEN_TRADE_CACHE_KEY, [], now()->addDay());
        }

        $this->openTradeLoaded = true;

        return $this->cachedOpenTrade;
    }

    /**
     * @return array{status: string, option_type: string, option_symbol: string, exit_price: float, trade_id: int}
     */
    private function closeTrade(
        PaperTrade $trade,
        float $exitPrice,
        CarbonImmutable $exitTime,
        CarbonImmutable $detectedAt,
        ?float $niftySpotPrice,
        string $exitReason = 'Held option Supertrend flipped red to green on a 1-minute candle close',
    ): array {
        DB::transaction(function () use ($trade, $exitPrice, $exitTime, $niftySpotPrice, $exitReason): void {
            $trade->update([
                'status' => 'closed',
                'exit_price' => $exitPrice,
                'exit_futures_price' => $niftySpotPrice,
                'realized_pnl' => round(((float) $trade->entry_price - $exitPrice) * $trade->quantity, 2),
                'exit_time' => $exitTime,
                'exit_reason' => $exitReason,
            ]);
        });

        $this->cachedOpenTrade = null;
        $this->openTradeLoaded = true;
        Cache::put(self::OPEN_TRADE_CACHE_KEY, [], now()->addDay());
        $this->clearPendingEntry();
        $this->updateStatus($detectedAt);

        return [
            'status' => 'exit',
            'option_type' => $trade->direction,
            'option_symbol' => $trade->symbol,
            'exit_price' => $exitPrice,
            'trade_id' => $trade->id,
        ];
    }

    private function updateStatus(CarbonImmutable $now): void
    {
        if ($this->atmOptions === null) {
            return;
        }

        $minimumCandles = (int) config('angelone.atr_period') + 2;

        $contractState = function (string $key) use ($minimumCandles): array {
            $token = (string) $this->atmOptions[$key]['token'];
            $candles = $this->candlesByToken[$token] ?? [];

            return [
                'token' => $token,
                'symbol' => (string) $this->atmOptions[$key]['symbol'],
                'direction' => match ($this->directionsByToken[$token] ?? null) {
                    1 => 'green',
                    -1 => 'red',
                    default => null,
                },
                'supertrend_price' => $this->supertrendPricesByToken[$token] ?? null,
                'lot_size' => (int) ($this->atmOptions[$key]['lotsize'] ?? 65),
                'candle_count' => count($candles),
                'ready' => ($this->historyReadyByToken[$token] ?? false)
                    && count($candles) >= $minimumCandles,
                'candle_time' => $candles === [] ? null : $candles[array_key_last($candles)][0],
            ];
        };

        $openTrade = $this->openTrade();
        $pendingEntry = $this->pendingEntry();
        $trackedTokens = array_unique(array_merge(
            [(string) $this->atmOptions['ce']['token'], (string) $this->atmOptions['pe']['token']],
            $openTrade === null ? [] : [(string) $openTrade->token],
        ));
        $historyRetries = [];
        $historyErrors = [];

        foreach ($trackedTokens as $token) {
            $retry = Cache::get($this->historyRetryCacheKey($token, $now));

            if (is_array($retry)) {
                if (isset($retry['retry_at'])) {
                    $historyRetries[] = $retry['retry_at'];
                }

                if (isset($retry['error'])) {
                    $historyErrors[] = $retry['error'];
                }
            }
        }

        Cache::put(self::STATUS_CACHE_KEY, [
            'timeframe' => '1-minute',
            'atr_period' => (int) config('angelone.atr_period'),
            'multiplier' => (float) config('angelone.supertrend_multiplier'),
            'minimum_candles' => $minimumCandles,
            'atm_strike' => (int) $this->atmOptions['strike'],
            'expiry' => $this->atmOptions['expiry']->format('Y-m-d'),
            'entry_cutoff_time' => self::ENTRY_CUTOFF_TIME,
            'squareoff_time' => self::SQUAREOFF_TIME,
            'ce' => $contractState('ce'),
            'pe' => $contractState('pe'),
            'pending_entry' => $pendingEntry,
            'history_retry_at' => $historyRetries === [] ? null : min($historyRetries),
            'history_error' => $historyErrors === [] ? null : implode('; ', array_unique($historyErrors)),
            'open_position' => $openTrade === null ? null : [
                'id' => $openTrade->id,
                'option_type' => $openTrade->direction,
                'symbol' => $openTrade->symbol,
            ],
            'updated_at' => $now->toIso8601String(),
        ], now()->addDay());
    }
}
