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

    private const HISTORY_CACHE_PREFIX = 'angelone.atm_options_1m.candles.';

    private const HISTORY_RETRY_CACHE_PREFIX = 'angelone.atm_options_1m.history_retry.';

    private const HISTORY_WINDOW_CACHE_PREFIX = 'angelone.atm_options_1m.history_window.';

    private const MAX_CANDLES = 3000;

    private array $candlesByToken = [];

    private array $directionsByToken = [];

    private array $supertrendPricesByToken = [];

    private array $historyReadyByToken = [];

    private array $optionTypesByToken = [];

    private array $aggregators = [];

    private ?CarbonImmutable $analysisHistoryStart = null;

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
            $contract = $atmOptions[$contractKey];
            $token = (string) $contract['token'];
            $activeTokens[] = $token;
            $this->optionTypesByToken[$token] = $optionType;
            $this->ensureTokenState($token, $now);
        }

        $this->alignCurrentOptionHistory();

        $pendingEntry = $this->pendingEntry();
        $pendingSignalTime = $pendingEntry === null
            ? null
            : CarbonImmutable::parse((string) $pendingEntry['signal_time'], config('angelone.timezone'));

        if ($pendingEntry !== null
            && (! in_array((string) $pendingEntry['token'], $activeTokens, true)
                || ! $pendingSignalTime->isSameDay($now))) {
            $this->clearPendingEntry();
        }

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
     * @return array{status: string, option_type?: string, option_symbol?: string, entry_price?: float, exit_price?: float, trade_id?: int}
     */
    public function processTick(string $token, float $price, CarbonImmutable $tickTime, ?float $niftySpotPrice = null): array
    {
        $this->retryHistoryIfDue($tickTime);

        if (! isset($this->aggregators[$token])) {
            return ['status' => 'ignored'];
        }

        $closedCandle = $this->aggregators[$token]->addTick($tickTime, $price);

        if ($closedCandle === null) {
            return ['status' => 'collecting'];
        }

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

        $analysisCandles = $this->candlesForAnalysis($token);
        $analysis = $this->indicator->analyzeRegularCandles(
            $analysisCandles,
            (int) config('angelone.atr_period'),
            (float) config('angelone.supertrend_multiplier'),
        );

        if ($analysis === null) {
            $this->updateStatus($tickTime);

            return ['status' => 'warming_up'];
        }

        $this->directionsByToken[$token] = $analysis['direction'];
        $this->supertrendPricesByToken[$token] = $analysis['supertrend_price'];
        $this->clearHistoryRetryIfReady($token, count($candles), $tickTime);

        $openTrade = $this->openTrade();
        $isHeldOptionFlip = $openTrade !== null
            && (string) $openTrade->token === $token
            && $analysis['previous_direction'] === -1
            && $analysis['direction'] === 1;

        if ($isHeldOptionFlip) {
            return $this->closeTrade(
                $openTrade,
                (float) $closedCandle[4],
                $closedCandleTime->addMinute(),
                $tickTime,
                $niftySpotPrice,
            );
        }

        if ($openTrade !== null) {
            $this->updateStatus($tickTime);

            return ['status' => 'position_open'];
        }

        $optionType = $this->optionTypesByToken[$token] ?? null;

        if ($optionType === null || $this->atmOptions === null) {
            $this->updateStatus($tickTime);

            return ['status' => 'no_action'];
        }

        if (! $this->isCurrentToken($token)) {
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

        if ($analysis['previous_direction'] === 1 && $analysis['direction'] === -1) {
            $this->storePendingEntry([
                'token' => $token,
                'option_type' => $optionType,
                'signal_time' => $analysis['signal_time']->toIso8601String(),
            ]);
        }

        $pendingEntry = $this->pendingEntry();

        if ($pendingEntry !== null
            && $pendingEntry['token'] === $token
            && $analysis['direction'] === 1) {
            $this->clearPendingEntry();
            $pendingEntry = null;
        }

        if ($pendingEntry === null || $pendingEntry['token'] !== $token || $analysis['direction'] !== -1) {
            $this->updateStatus($tickTime);

            return ['status' => $pendingEntry === null ? 'no_action' : 'waiting_for_entry'];
        }

        $oppositeToken = $this->oppositeToken((string) $pendingEntry['option_type']);
        $oppositeIsGreen = $oppositeToken !== null
            && ($this->directionsByToken[$oppositeToken] ?? null) === 1;
        $previousCandle = $analysisCandles[count($analysisCandles) - 2] ?? null;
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
            $closedCandleTime->addMinute(),
            $niftySpotPrice,
            $tickTime,
        );
    }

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

    private function refreshDirection(string $token): void
    {
        $analysis = $this->indicator->analyzeRegularCandles(
            $this->candlesForAnalysis($token),
            (int) config('angelone.atr_period'),
            (float) config('angelone.supertrend_multiplier'),
        );

        if ($analysis !== null) {
            $this->directionsByToken[$token] = $analysis['direction'];
            $this->supertrendPricesByToken[$token] = $analysis['supertrend_price'];
        } else {
            unset($this->directionsByToken[$token], $this->supertrendPricesByToken[$token]);
        }
    }

    private function alignCurrentOptionHistory(): void
    {
        if ($this->atmOptions === null) {
            $this->analysisHistoryStart = null;

            return;
        }

        $firstCandleTimes = [];

        foreach (['ce', 'pe'] as $contractKey) {
            $token = (string) $this->atmOptions[$contractKey]['token'];
            $candles = $this->candlesByToken[$token] ?? [];
            $firstCandle = $candles[0] ?? null;

            if (! is_array($firstCandle) || ! isset($firstCandle[0])) {
                $this->analysisHistoryStart = null;

                foreach (['ce', 'pe'] as $key) {
                    $this->refreshDirection((string) $this->atmOptions[$key]['token']);
                }

                return;
            }

            $firstCandleTimes[] = CarbonImmutable::parse((string) $firstCandle[0], config('angelone.timezone'));
        }

        $this->analysisHistoryStart = $firstCandleTimes[0]->greaterThan($firstCandleTimes[1])
            ? $firstCandleTimes[0]
            : $firstCandleTimes[1];

        foreach (['ce', 'pe'] as $key) {
            $this->refreshDirection((string) $this->atmOptions[$key]['token']);
        }
    }

    /**
     * @return list<array<int, string|int|float|null>>
     */
    private function candlesForAnalysis(string $token): array
    {
        $candles = $this->candlesByToken[$token] ?? [];

        if ($this->analysisHistoryStart === null || ! $this->isCurrentToken($token)) {
            return $candles;
        }

        return array_values(array_filter(
            $candles,
            fn (array $candle): bool => isset($candle[0])
                && CarbonImmutable::parse((string) $candle[0], config('angelone.timezone'))
                    ->greaterThanOrEqualTo($this->analysisHistoryStart),
        ));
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
                $this->alignCurrentOptionHistory();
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
        $pendingEntry = Cache::get(self::PENDING_ENTRY_CACHE_KEY);

        return is_array($pendingEntry) ? $pendingEntry : null;
    }

    private function clearPendingEntry(): void
    {
        Cache::forget(self::PENDING_ENTRY_CACHE_KEY);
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
     * @param  array<string, mixed>  $pendingEntry
     * @param  array<int, string|int|float|null>  $candle
     * @return array{status: string, option_type: string, option_symbol: string, entry_price: float, trade_id: int}
     */
    private function openTradeForSignal(
        array $pendingEntry,
        array $candle,
        CarbonImmutable $entryTime,
        ?float $niftySpotPrice,
        CarbonImmutable $detectedAt,
    ): array {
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
            'signal_time' => CarbonImmutable::parse((string) $pendingEntry['signal_time'], config('angelone.timezone')),
            'entry_time' => $entryTime,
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

    /**
     * @return array{status: string, option_type: string, option_symbol: string, exit_price: float, trade_id: int}
     */
    private function closeTrade(
        PaperTrade $trade,
        float $exitPrice,
        CarbonImmutable $exitTime,
        CarbonImmutable $detectedAt,
        ?float $niftySpotPrice,
    ): array {
        DB::transaction(function () use ($trade, $exitPrice, $exitTime, $niftySpotPrice): void {
            $trade->update([
                'status' => 'closed',
                'exit_price' => $exitPrice,
                'exit_futures_price' => $niftySpotPrice,
                'realized_pnl' => round(((float) $trade->entry_price - $exitPrice) * $trade->quantity, 2),
                'exit_time' => $exitTime,
                'exit_reason' => 'Held option Supertrend flipped red to green on a 1-minute candle close',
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
            $candles = $this->candlesForAnalysis($token);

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
        $trackedTokens = array_merge(
            [(string) $this->atmOptions['ce']['token'], (string) $this->atmOptions['pe']['token']],
            $openTrade === null ? [] : [(string) $openTrade->token],
        );
        $historyRetries = [];
        $historyErrors = [];

        foreach (array_unique($trackedTokens) as $token) {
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
