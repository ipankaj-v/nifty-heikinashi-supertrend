<?php

namespace App\Console\Commands;

use App\Services\AngelOneClient;
use App\Services\AtmOptionSupertrendStrategy;
use App\Services\FiveMinuteCandleAggregator;
use App\Services\PaperTradingScanner;
use App\Services\SmartApiLtpPacketDecoder;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;
use WebSocket\Client as WebSocketClient;
use WebSocket\Configuration as WebSocketConfiguration;
use WebSocket\Connection;
use WebSocket\Message\Binary;
use WebSocket\Message\Text;
use WebSocket\Middleware\CloseHandler;
use WebSocket\Middleware\PingInterval;
use WebSocket\Middleware\PingResponder;

#[Signature('angelone:stream')]
#[Description('Stream NIFTY futures and ATM option ticks for paper-trading strategies')]
class StreamAngelOneMarket extends Command
{
    private const LOCK_KEY = 'angelone.stream-worker';

    private const STATUS_KEY = 'angelone.stream.status';

    public function handle(
        AngelOneClient $angelOne,
        PaperTradingScanner $scanner,
        AtmOptionSupertrendStrategy $optionStrategy,
        SmartApiLtpPacketDecoder $decoder,
    ): int {
        if (! $angelOne->isConfigured()) {
            $this->error('Complete the Angel One settings in the server .env file first.');

            return self::FAILURE;
        }

        $lock = Cache::lock(self::LOCK_KEY, 120);

        if (! $lock->get()) {
            $this->error('An Angel One WebSocket worker is already running.');

            return self::FAILURE;
        }

        try {
            $now = CarbonImmutable::now(config('angelone.timezone'));
            $sessionDate = $now->toDateString();
            $historyBackfillStartedAt = $now->startOfMinute()->subMinutes($now->minute % FiveMinuteCandleAggregator::INTERVAL_MINUTES);
            $contract = $scanner->streamContract($now);
            $future = $contract['future'];
            $spot = $contract['spot'];
            $instruments = $contract['instruments'];
            $cacheKey = 'angelone.stream.candles.'.hash('sha256', $now->toDateString().'|'.$future['token']);
            $candles = Cache::get($cacheKey, []);
            $candles = is_array($candles) ? $candles : [];
            $hasCachedCandles = $candles !== [];
            $lastScanAt = Cache::get('angelone.last_scan_at');

            if ($hasCachedCandles) {
                $cachedCandleEnd = CarbonImmutable::parse(
                    (string) $candles[array_key_last($candles)][0],
                    config('angelone.timezone'),
                )->addMinutes(FiveMinuteCandleAggregator::INTERVAL_MINUTES);

                if (is_string($lastScanAt)) {
                    $lastProcessedAt = CarbonImmutable::parse($lastScanAt, config('angelone.timezone'));

                    if ($lastProcessedAt->isSameDay($now)) {
                        $historyBackfillStartedAt = $lastProcessedAt->startOfMinute()->subMinutes(
                            $lastProcessedAt->minute % FiveMinuteCandleAggregator::INTERVAL_MINUTES,
                        );
                    } else {
                        $historyBackfillStartedAt = $cachedCandleEnd;
                    }
                } else {
                    $historyBackfillStartedAt = $cachedCandleEnd;
                }
            }

            $historyError = null;
            $historyRetryAt = null;
            $historyBackfillPending = false;
            $candleGapPending = false;
            $gapCacheKey = 'angelone.stream.candle_gap.'.hash('sha256', $now->toDateString().'|'.$future['token']);
            $cachedGapStart = Cache::get($gapCacheKey);

            if (is_string($cachedGapStart)) {
                $historyBackfillStartedAt = CarbonImmutable::parse($cachedGapStart, config('angelone.timezone'));
                $historyBackfillPending = true;
                $candleGapPending = true;
                $historyError = 'Recovering a NIFTY candle-history gap before resuming 5-minute signals.';
                Cache::forget('angelone.pending_entry');
            }

            $pendingEntry = Cache::get('angelone.pending_entry');

            if (is_array($pendingEntry)
                && ! CarbonImmutable::parse($pendingEntry['signal_time'], config('angelone.timezone'))->isSameDay($now)) {
                Cache::forget('angelone.pending_entry');
            }

            try {
                $historicalCandles = array_slice(
                    $scanner->closedMarketCandles((string) $future['token'], $now),
                    -500,
                );

                if ($historicalCandles !== []) {
                    $candles = $scanner->mergeClosedCandles($candles, $historicalCandles);
                    $candles = array_slice($candles, -500);
                    $historyBackfillPending = false;
                    $candleGapPending = false;
                    $historyError = null;
                    $historyRetryAt = null;
                    Cache::forget($gapCacheKey);
                    Cache::put($cacheKey, $candles, now()->addHours(12));
                    $this->info('Loaded '.count($candles).' closed candles from recent sessions for indicator history.');
                } else {
                    $historyError = 'Angel One returned no closed market candles for indicator history.';
                    $historyRetryAt = $now->addMinutes(15);
                    $historyBackfillPending = true;
                    Log::warning($historyError, [
                        'cached_candle_count' => count($candles),
                        'retry_at' => $historyRetryAt->toIso8601String(),
                    ]);

                    if ($candles === []) {
                        Cache::forget($cacheKey);
                        $this->warn('No historical closed candles were returned; warming up from live candles.');
                    } else {
                        $this->warn('No historical candles were returned; using '.count($candles).' cached closed candles.');
                    }
                }
            } catch (Throwable $exception) {
                $historyError = $exception->getMessage();
                $retryAt = $angelOne->rateLimitRetryAt();
                $historyRetryAt = $retryAt !== null
                    ? CarbonImmutable::parse($retryAt, config('angelone.timezone'))
                    : $now->addMinutes(15);
                $historyBackfillPending = true;
                $fallbackSource = $candles === [] ? 'live candles' : 'cached closed candles';
                Log::warning('Angel One startup candle backfill failed; using '.$fallbackSource.'.', [
                    'error' => $historyError,
                    'cached_candle_count' => count($candles),
                    'retry_at' => $historyRetryAt?->toIso8601String(),
                ]);
                $this->warn('Historical candle backfill failed; using '.$fallbackSource.': '.$historyError);
            }

            if ($historyRetryAt !== null) {
                $this->info('Historical candle backfill will retry automatically after '.$historyRetryAt->format('g:i:s a').'.');
            }

            Cache::forget('angelone.latest_snapshot');
            Cache::forget('angelone.last_scan_at');
            Cache::forget('angelone.open_trade_state');

            if ($candles !== []) {
                if ($hasCachedCandles) {
                    $scanner->processClosedCandlesSince(
                        $candles,
                        $future,
                        $now,
                        $historyBackfillStartedAt,
                    );
                } else {
                    $scanner->processClosedCandles($candles, $future, $now, false);
                }
            }

            $aggregator = new FiveMinuteCandleAggregator;
            $lastStatusUpdate = 0;
            $lastHeartbeatUpdate = 0;
            $lastLockRefresh = 0;
            $retryDelay = 5;
            $sessionChanged = false;
            $atmOptions = null;
            $subscribedOptionTokens = [];
            $optionPrices = [];
            $activeAtmStrike = null;
            $candidateAtmStrike = null;
            $candidateAtmSince = 0;
            $lastAtmLookupAt = 0;
            $lastFuturePrice = null;
            $lastFutureTickTime = null;
            $lastNiftySpotPrice = null;
            $lastNiftySpotTickTime = null;

            $this->info("Streaming {$future['symbol']} ({$future['token']}) and {$spot['symbol']} ({$spot['token']}); paper-only, no orders will be sent.");
            $this->info('Paper signals are evaluated after closed candles: five-minute NIFTY futures and one-minute ATM options.');
            $this->info('ATM CE/PE quotes and the separate option Supertrend strategy follow the live NIFTY spot price.');

            Cache::put(self::STATUS_KEY, [
                'state' => 'connecting',
                'future_symbol' => $future['symbol'],
                'candle_count' => count($candles),
                'ready' => false,
                'heartbeat_at' => now()->toIso8601String(),
                'live_price' => null,
                'last_tick_at' => null,
                'spot_symbol' => $spot['symbol'],
                'spot_token' => (string) $spot['token'],
                'live_spot_price' => null,
                'last_spot_tick_at' => null,
                'atm_reference_price' => null,
                'atm_strike' => null,
                'atm_expiry' => null,
                'atm_ce_symbol' => null,
                'atm_ce_price' => null,
                'atm_ce_time' => null,
                'atm_pe_symbol' => null,
                'atm_pe_price' => null,
                'atm_pe_time' => null,
                'atm_error' => null,
                'pending_entry' => Cache::get('angelone.pending_entry'),
                'last_error' => $historyError,
                'history_retry_at' => $historyRetryAt?->toIso8601String(),
                'history_gap_pending' => $candleGapPending,
            ], now()->addMinutes(2));

            $credentials = $angelOne->websocketCredentials();

            while (true) {
                $atmOptions = null;
                $subscribedOptionTokens = [];
                $optionPrices = [];
                $activeAtmStrike = null;
                $candidateAtmStrike = null;
                $candidateAtmSince = 0;
                $lastAtmLookupAt = 0;
                $lastStatusUpdate = 0;

                try {
                    $client = new WebSocketClient(
                        'wss://smartapisocket.angelone.in/smart-stream',
                        new WebSocketConfiguration(timeout: 90),
                    );
                    $client
                        ->addHeader('Authorization', $credentials['jwt_token'])
                        ->addHeader('x-api-key', (string) config('angelone.api_key'))
                        ->addHeader('x-client-code', (string) config('angelone.client_code'))
                        ->addHeader('x-feed-token', $credentials['feed_token'])
                        ->addMiddleware(new CloseHandler)
                        ->addMiddleware(new PingResponder)
                        ->addMiddleware(new PingInterval(30))
                        ->onTick(function (WebSocketClient $client) use ($lock, &$lastHeartbeatUpdate, &$lastLockRefresh): void {
                            if (time() - $lastLockRefresh >= 30) {
                                if (! $lock->refresh(120)) {
                                    throw new RuntimeException('The WebSocket worker lock could not be refreshed.');
                                }

                                $lastLockRefresh = time();
                            }

                            if (time() - $lastHeartbeatUpdate >= 15) {
                                $this->updateStatus(['heartbeat_at' => now()->toIso8601String()]);
                                $lastHeartbeatUpdate = time();
                            }
                        })
                        ->onText(function (WebSocketClient $client, Connection $connection, Text $message): void {
                            $response = json_decode($message->getContent(), true);

                            if (is_array($response)
                                && (($response['status'] ?? true) === false || isset($response['errorcode']))) {
                                $error = (string) ($response['message'] ?? 'Angel One rejected the WebSocket subscription.');
                                Log::error('Angel One WebSocket returned an error.', ['message' => $error]);
                                $this->updateStatus([
                                    'state' => 'error',
                                    'last_error' => $error,
                                ]);
                            }
                        })
                        ->onBinary(function (WebSocketClient $client, Connection $connection, Binary $message) use (
                            $decoder,
                            $future,
                            $spot,
                            $aggregator,
                            &$candles,
                            &$lastStatusUpdate,
                            &$sessionChanged,
                            &$atmOptions,
                            &$subscribedOptionTokens,
                            &$optionPrices,
                            &$activeAtmStrike,
                            &$candidateAtmStrike,
                            &$candidateAtmSince,
                            &$lastAtmLookupAt,
                            &$lastFuturePrice,
                            &$lastFutureTickTime,
                            &$lastNiftySpotPrice,
                            &$lastNiftySpotTickTime,
                            &$historyError,
                            &$historyRetryAt,
                            &$historyBackfillPending,
                            &$historyBackfillStartedAt,
                            &$candleGapPending,
                            $sessionDate,
                            $cacheKey,
                            $gapCacheKey,
                            $instruments,
                            $scanner,
                            $optionStrategy,
                            $angelOne,
                        ): void {
                            $tick = $decoder->decode($message->getContent());

                            if ($tick === null) {
                                return;
                            }

                            $isFutureTick = $tick['token'] === (string) $future['token'];
                            $isSpotTick = $tick['token'] === (string) $spot['token'];

                            if (! $isFutureTick && ! $isSpotTick && ! in_array($tick['token'], $subscribedOptionTokens, true)) {
                                return;
                            }

                            $tickTime = $tick['time']->setTimezone(config('angelone.timezone'));

                            if ($tickTime->toDateString() !== $sessionDate) {
                                $sessionChanged = true;
                                $this->updateStatus([
                                    'state' => 'stopped',
                                    'heartbeat_at' => now()->toIso8601String(),
                                    'last_error' => 'Market date changed; restart the worker for the new session.',
                                ]);
                                $client->close(1000, 'Market date changed');

                                return;
                            }

                            if ($tickTime->isWeekend()
                                || $tickTime->format('H:i') < '09:15'
                                || $tickTime->format('H:i') > '15:30') {
                                return;
                            }

                            if ($isFutureTick
                                && $historyBackfillPending
                                && $historyRetryAt !== null
                                && $tickTime->greaterThanOrEqualTo($historyRetryAt)
                                && ! $angelOne->isRateLimited()) {
                                try {
                                    $historicalCandles = $scanner->closedMarketCandles((string) $future['token'], $tickTime);

                                    if ($historicalCandles === []) {
                                        throw new RuntimeException('Angel One returned no closed candles when retrying historical backfill.');
                                    }

                                    $candles = $scanner->mergeClosedCandles($candles, $historicalCandles);
                                    $candles = array_slice($candles, -500);
                                    Cache::put($cacheKey, $candles, now()->addHours(12));
                                    Cache::forget('angelone.pending_entry');
                                    $result = $scanner->processClosedCandlesSince(
                                        $candles,
                                        $future,
                                        $tickTime,
                                        $historyBackfillStartedAt,
                                    );

                                    $historyError = null;
                                    $historyRetryAt = null;
                                    $historyBackfillPending = false;
                                    $candleGapPending = false;
                                    Cache::forget($gapCacheKey);
                                    $ready = $result['status'] !== 'warming_up';

                                    Log::info('Angel One historical candle backfill succeeded after cooldown.', [
                                        'candle_count' => count($candles),
                                        'latest_candle_time' => $candles[array_key_last($candles)][0],
                                    ]);
                                    $this->updateStatus([
                                        'state' => $ready ? 'connected' : 'warming_up',
                                        'candle_count' => count($candles),
                                        'ready' => $ready,
                                        'last_error' => null,
                                        'history_retry_at' => null,
                                        'history_gap_pending' => false,
                                        'pending_entry' => Cache::get('angelone.pending_entry'),
                                    ]);
                                } catch (Throwable $exception) {
                                    $historyError = $exception->getMessage();
                                    $retryAt = $angelOne->rateLimitRetryAt();
                                    $historyRetryAt = $retryAt !== null
                                        ? CarbonImmutable::parse($retryAt, config('angelone.timezone'))
                                        : $tickTime->addMinutes(15);
                                    $historyBackfillPending = true;

                                    Log::warning('Angel One deferred historical candle backfill failed.', [
                                        'error' => $historyError,
                                        'retry_at' => $historyRetryAt?->toIso8601String(),
                                    ]);
                                    $this->updateStatus([
                                        'last_error' => $historyError,
                                        'history_retry_at' => $historyRetryAt?->toIso8601String(),
                                    ]);
                                }
                            }

                            if ($isSpotTick) {
                                $lastNiftySpotPrice = $tick['price'];
                                $lastNiftySpotTickTime = $tickTime;
                                $desiredAtmStrike = $scanner->atmStrike($tick['price']);

                                if ($desiredAtmStrike === $activeAtmStrike) {
                                    $candidateAtmStrike = null;
                                } elseif ($desiredAtmStrike !== $candidateAtmStrike) {
                                    $candidateAtmStrike = $desiredAtmStrike;
                                    $candidateAtmSince = time();
                                } elseif (time() - $candidateAtmSince >= 2 && time() - $lastAtmLookupAt >= 5) {
                                    $lastAtmLookupAt = time();

                                    try {
                                        $newAtmOptions = $scanner->weeklyAtmOptions($instruments, $tick['price'], $tickTime);
                                        $optionStrategy->setAtmOptions($newAtmOptions, $tickTime);
                                        $newOptionTokens = $optionStrategy->subscriptionTokens();

                                        if ($subscribedOptionTokens !== $newOptionTokens) {
                                            if ($subscribedOptionTokens !== []) {
                                                $client->text($this->subscriptionMessage(0, $subscribedOptionTokens));
                                            }

                                            $client->text($this->subscriptionMessage(1, $newOptionTokens));
                                            $subscribedOptionTokens = $newOptionTokens;
                                            $optionPrices = [];
                                        }

                                        $atmOptions = $newAtmOptions;
                                        $activeAtmStrike = $newAtmOptions['strike'];
                                        $candidateAtmStrike = null;
                                        $lastStatusUpdate = time();
                                        $this->updateStatus([
                                            'atm_strike' => $newAtmOptions['strike'],
                                            'atm_reference_price' => $tick['price'],
                                            'atm_expiry' => $newAtmOptions['expiry']->format('Y-m-d'),
                                            'atm_ce_symbol' => $newAtmOptions['ce']['symbol'],
                                            'atm_ce_price' => null,
                                            'atm_ce_time' => null,
                                            'atm_pe_symbol' => $newAtmOptions['pe']['symbol'],
                                            'atm_pe_price' => null,
                                            'atm_pe_time' => null,
                                            'atm_error' => null,
                                        ]);
                                    } catch (RuntimeException $exception) {
                                        Log::warning('Unable to select current ATM NIFTY option contracts.', [
                                            'strike' => $desiredAtmStrike,
                                            'error' => $exception->getMessage(),
                                        ]);
                                        $this->updateStatus([
                                            'atm_error' => $exception->getMessage(),
                                            'atm_target_strike' => $desiredAtmStrike,
                                        ]);
                                    }
                                }
                            }

                            if ($isFutureTick) {
                                $lastFuturePrice = $tick['price'];
                                $lastFutureTickTime = $tickTime;
                                $closedCandle = $aggregator->addTick($tickTime, $tick['price']);
                            } elseif ($isSpotTick) {
                                $closedCandle = null;
                            } else {
                                $optionPrices[$tick['token']] = [
                                    'price' => $tick['price'],
                                    'time' => $tickTime->toIso8601String(),
                                ];

                                try {
                                    // Intraday squareoff: force-close any open trade at 15:20 IST.
                                    $squareOffResult = $optionStrategy->squareOffIfDue($tickTime, $tick['price']);

                                    if ($squareOffResult['status'] === 'exit') {
                                        Log::info('ATM option strategy intraday squareoff closed the open position.', [
                                            'option_type' => $squareOffResult['option_type'],
                                            'option_symbol' => $squareOffResult['option_symbol'],
                                            'exit_price' => $squareOffResult['exit_price'],
                                        ]);
                                    }

                                    $optionResult = $optionStrategy->processTick(
                                        $tick['token'],
                                        $tick['price'],
                                        $tickTime,
                                        $lastNiftySpotPrice,
                                    );

                                    if ($optionResult['status'] === 'entry') {
                                        Log::info('ATM option Supertrend paper-trading entry opened.', [
                                            'option_type' => $optionResult['option_type'],
                                            'option_symbol' => $optionResult['option_symbol'],
                                            'entry_price' => $optionResult['entry_price'],
                                        ]);
                                    } elseif ($optionResult['status'] === 'entry_confirmed_waiting_next_tick') {
                                        Log::info('ATM option Supertrend entry confirmed; waiting for next-candle open price.');
                                    } elseif ($optionResult['status'] === 'exit') {
                                        Log::info('ATM option Supertrend paper-trading position closed.', [
                                            'option_type' => $optionResult['option_type'],
                                            'option_symbol' => $optionResult['option_symbol'],
                                            'exit_price' => $optionResult['exit_price'],
                                        ]);
                                    }
                                } catch (Throwable $exception) {
                                    Log::error('ATM option Supertrend processing failed.', [
                                        'token' => $tick['token'],
                                        'error' => $exception->getMessage(),
                                    ]);
                                    $this->updateStatus(['last_error' => $exception->getMessage()]);
                                }

                                $closedCandle = null;
                            }

                            $candleCount = count($candles);
                            $minimumCandles = (int) config('angelone.atr_period') + 2;
                            if (time() - $lastStatusUpdate >= 5) {
                                $marketStatus = [
                                    'state' => ! $candleGapPending && $candleCount >= $minimumCandles
                                        ? 'connected'
                                        : 'warming_up',
                                    'heartbeat_at' => now()->toIso8601String(),
                                    'candle_count' => $candleCount,
                                    'ready' => ! $candleGapPending && $candleCount >= $minimumCandles,
                                    'history_gap_pending' => $candleGapPending,
                                    'pending_entry' => Cache::get('angelone.pending_entry'),
                                ];

                                if ($candleGapPending) {
                                    $marketStatus['last_error'] = $historyError;
                                    $marketStatus['history_retry_at'] = $historyRetryAt?->toIso8601String();
                                }

                                if ($lastFuturePrice !== null && $lastFutureTickTime !== null) {
                                    $marketStatus['live_price'] = $lastFuturePrice;
                                    $marketStatus['last_tick_at'] = $lastFutureTickTime->toIso8601String();
                                }

                                if ($lastNiftySpotPrice !== null && $lastNiftySpotTickTime !== null) {
                                    $marketStatus['live_spot_price'] = $lastNiftySpotPrice;
                                    $marketStatus['last_spot_tick_at'] = $lastNiftySpotTickTime->toIso8601String();
                                    $marketStatus['atm_reference_price'] = $lastNiftySpotPrice;
                                }

                                if ($atmOptions !== null) {
                                    $ceQuote = $optionPrices[(string) $atmOptions['ce']['token']] ?? null;
                                    $peQuote = $optionPrices[(string) $atmOptions['pe']['token']] ?? null;
                                    $marketStatus['atm_ce_price'] = $ceQuote['price'] ?? null;
                                    $marketStatus['atm_ce_time'] = $ceQuote['time'] ?? null;
                                    $marketStatus['atm_pe_price'] = $peQuote['price'] ?? null;
                                    $marketStatus['atm_pe_time'] = $peQuote['time'] ?? null;
                                }

                                $this->updateStatus($marketStatus);
                                $lastStatusUpdate = time();
                            }

                            if ($closedCandle === null) {
                                if ($isFutureTick && ! $candleGapPending) {
                                    // Safety-net squareoff on futures ticks in case option ticks are absent near close.
                                    if ($lastFuturePrice !== null) {
                                        $futureSquareOff = $optionStrategy->squareOffIfDue($tickTime, $lastFuturePrice);

                                        if ($futureSquareOff['status'] === 'exit') {
                                            Log::info('ATM option strategy squareoff triggered via futures tick.', [
                                                'option_symbol' => $futureSquareOff['option_symbol'] ?? null,
                                                'exit_price' => $futureSquareOff['exit_price'] ?? null,
                                            ]);
                                        }
                                    }

                                    $this->processFuturePriceTick($scanner, $tick['price'], $tickTime, $future, $instruments);
                                }

                                return;
                            }

                            if ($candleGapPending) {
                                return;
                            }

                            $historyWasBackfilled = false;
                            $historyError = null;
                            $replayedResult = null;

                            if ($candles !== []) {
                                $lastCandleEnd = CarbonImmutable::parse(
                                    (string) $candles[array_key_last($candles)][0],
                                    config('angelone.timezone'),
                                )->addMinutes(FiveMinuteCandleAggregator::INTERVAL_MINUTES);
                                $closedCandleTime = CarbonImmutable::parse(
                                    (string) $closedCandle[0],
                                    config('angelone.timezone'),
                                );

                                if ($closedCandleTime->lessThan($lastCandleEnd)) {
                                    return;
                                }

                                if ($lastCandleEnd->lessThan($closedCandleTime)) {
                                    Log::warning('Angel One WebSocket candle gap detected; backfilling recent market history.', [
                                        'last_candle_time' => $candles[array_key_last($candles)][0],
                                        'next_candle_time' => $closedCandle[0],
                                    ]);

                                    $historyBackfillStartedAt = $lastCandleEnd;
                                    $historyBackfillPending = true;
                                    $candleGapPending = true;
                                    Cache::forget('angelone.pending_entry');
                                    Cache::put(
                                        $gapCacheKey,
                                        $historyBackfillStartedAt->toIso8601String(),
                                        now()->addHours(12),
                                    );

                                    try {
                                        $historicalCandles = $scanner->closedMarketCandles((string) $future['token'], $tickTime);

                                        if ($historicalCandles === []) {
                                            throw new RuntimeException('Angel One returned no closed market candles to backfill.');
                                        }

                                        $candles = $scanner->mergeClosedCandles($candles, $historicalCandles);
                                        $lastBackfilledCandleTime = CarbonImmutable::parse(
                                            (string) $candles[array_key_last($candles)][0],
                                            config('angelone.timezone'),
                                        );

                                        if ($lastBackfilledCandleTime->lessThan($closedCandleTime)) {
                                            if ($lastBackfilledCandleTime->addMinutes(FiveMinuteCandleAggregator::INTERVAL_MINUTES)
                                                ->lessThan($closedCandleTime)) {
                                                throw new RuntimeException('Backfilled NIFTY candles still contain a gap before the live candle.');
                                            }

                                            $candles = $scanner->mergeClosedCandles($candles, [$closedCandle]);
                                        }

                                        $candles = array_slice($candles, -500);
                                        $historyWasBackfilled = true;
                                        $historyBackfillPending = false;
                                        $candleGapPending = false;
                                        $historyRetryAt = null;
                                        Cache::forget($gapCacheKey);
                                        $replayedResult = $scanner->processClosedCandlesSince(
                                            $candles,
                                            $future,
                                            $tickTime,
                                            $historyBackfillStartedAt,
                                        );
                                        Log::info('Angel One market candle gap was backfilled and replayed.', [
                                            'candle_count' => count($candles),
                                            'latest_candle_time' => $candles[array_key_last($candles)][0],
                                        ]);
                                    } catch (Throwable $exception) {
                                        $historyError = $exception->getMessage();
                                        $retryAt = $angelOne->rateLimitRetryAt();
                                        $historyRetryAt = $retryAt !== null
                                            ? CarbonImmutable::parse($retryAt, config('angelone.timezone'))
                                            : $tickTime->addMinutes(15);
                                        $historyBackfillPending = true;
                                        $candleGapPending = true;
                                        Cache::forget('angelone.pending_entry');
                                        Log::error('Angel One market candle backfill failed; preserving cached candles and pausing signals until recovery.', [
                                            'error' => $historyError,
                                            'retry_at' => $historyRetryAt->toIso8601String(),
                                        ]);
                                        $this->warn('Candle history backfill failed; pausing signals until the missing candles are restored: '.$historyError);
                                        $this->updateStatus([
                                            'state' => 'warming_up',
                                            'ready' => false,
                                            'candle_count' => count($candles),
                                            'last_error' => $historyError,
                                            'history_retry_at' => $historyRetryAt->toIso8601String(),
                                            'history_gap_pending' => true,
                                            'pending_entry' => null,
                                        ]);

                                        return;
                                    }
                                }
                            }

                            if (! $historyWasBackfilled) {
                                $candles[] = $closedCandle;
                                $candles = array_slice($candles, -500);
                            }

                            Cache::put($cacheKey, $candles, now()->addHours(12));

                            try {
                                $result = $replayedResult ?? $scanner->processClosedCandles(
                                    $candles,
                                    $future,
                                    $tickTime,
                                );
                            } catch (Throwable $exception) {
                                Log::error('Angel One WebSocket candle processing failed.', [
                                    'error' => $exception->getMessage(),
                                    'candle_time' => $closedCandle[0],
                                ]);
                                $this->updateStatus([
                                    'state' => 'error',
                                    'last_error' => $exception->getMessage(),
                                    'candle_count' => count($candles),
                                ]);

                                return;
                            }

                            $ready = $result['status'] !== 'warming_up';
                            $this->updateStatus([
                                'state' => $ready ? 'connected' : 'warming_up',
                                'candle_count' => count($candles),
                                'ready' => $ready,
                                'last_error' => $historyError,
                                'history_retry_at' => $historyRetryAt?->toIso8601String(),
                                'history_gap_pending' => $candleGapPending,
                                'pending_entry' => Cache::get('angelone.pending_entry'),
                            ]);

                            if (in_array($result['status'], ['pending_entry', 'pending_reversal'], true)) {
                                Log::info('Angel One Supertrend flip is ready for entry or reversal on the next futures tick.', [
                                    'direction' => $result['direction'],
                                ]);
                                $this->updateStatus([
                                    'pending_entry' => Cache::get('angelone.pending_entry'),
                                ]);
                            }

                            $this->processFuturePriceTick($scanner, $tick['price'], $tickTime, $future, $instruments);
                        });

                    $client->connect();
                    $client->text($this->subscriptionMessage(1, [(string) $future['token']]));
                    $client->text($this->subscriptionMessage(1, [(string) $spot['token']], 1));
                    $this->info('WebSocket connected and NIFTY futures/spot subscriptions sent.');
                    $this->updateStatus([
                        'state' => count($candles) >= (int) config('angelone.atr_period') + 2 ? 'connected' : 'warming_up',
                        'heartbeat_at' => now()->toIso8601String(),
                        'pending_entry' => Cache::get('angelone.pending_entry'),
                    ]);
                    $client->start();

                    if ($sessionChanged) {
                        $this->info('Market date changed. Restart the stream worker for the new session.');

                        return self::SUCCESS;
                    }

                    throw new RuntimeException('Angel One WebSocket connection closed unexpectedly.');
                } catch (Throwable $exception) {
                    if ($sessionChanged) {
                        $this->info('Market date changed. Restart the stream worker for the new session.');

                        return self::SUCCESS;
                    }

                    Log::warning('Angel One WebSocket disconnected; reconnecting.', [
                        'error' => $exception->getMessage(),
                        'retry_seconds' => $retryDelay,
                    ]);
                    $this->warn("WebSocket disconnected; retrying in {$retryDelay} seconds.");
                    $this->updateStatus([
                        'state' => 'reconnecting',
                        'heartbeat_at' => now()->toIso8601String(),
                        'last_error' => $exception->getMessage(),
                    ]);

                    if (! $lock->refresh(120)) {
                        throw new RuntimeException('The WebSocket worker lock could not be refreshed.', previous: $exception);
                    }

                    sleep($retryDelay);
                    $retryDelay = min(60, $retryDelay * 2);
                    $credentials = $angelOne->websocketCredentials();
                }
            }
        } catch (Throwable $exception) {
            $this->updateStatus([
                'state' => 'error',
                'heartbeat_at' => now()->toIso8601String(),
                'last_error' => $exception->getMessage(),
            ]);
            Log::error('Angel One WebSocket worker stopped.', ['error' => $exception->getMessage()]);
            $this->error($exception->getMessage());

            return self::FAILURE;
        } finally {
            $lock->release();
        }
    }

    /**
     * @param  array<string, mixed>  $updates
     */
    private function updateStatus(array $updates): void
    {
        Cache::put(
            self::STATUS_KEY,
            array_merge(Cache::get(self::STATUS_KEY, []), $updates),
            now()->addMinutes(2),
        );
    }

    /**
     * @param  array<string, mixed>  $future
     * @param  list<array<string, mixed>>  $instruments
     */
    private function processFuturePriceTick(
        PaperTradingScanner $scanner,
        float $futuresPrice,
        CarbonImmutable $tickTime,
        array $future,
        array $instruments,
    ): void {
        try {
            $result = $scanner->processFutureTick($futuresPrice, $tickTime, $future, $instruments);

            if (in_array($result['status'], ['signal', 'reversed'], true)) {
                Log::info($result['status'] === 'reversed'
                    ? 'Angel One paper-trading position reversed on the opposite Supertrend flip.'
                    : 'Angel One paper-trading entry triggered by a Supertrend flip.', [
                        'direction' => $result['direction'],
                        'option_symbol' => $result['option_symbol'],
                        'option_price' => $result['option_price'],
                        'futures_entry_price' => $result['entry_futures_price'],
                        'closed_option_symbol' => $result['closed_option_symbol'],
                    ]);
                $this->updateStatus(['pending_entry' => null, 'last_error' => null]);
            } elseif ($result['status'] === 'rolled') {
                Log::info('Angel One monthly paper-trading position rolled into the next expiry.', [
                    'expired_option_symbol' => $result['option_symbol'],
                    'rolled_option_symbol' => $result['rolled_option_symbol'],
                    'next_expiry' => $result['expiry'],
                ]);
                $this->updateStatus(['pending_entry' => null, 'last_error' => null]);
            } elseif ($result['status'] === 'rate_limited') {
                $this->updateStatus([
                    'last_error' => 'Angel One rate limit prevents paper entry, exit, or expiry-roll price retrieval until '.$result['retry_at'].'.',
                ]);
            }
        } catch (Throwable $exception) {
            Log::error('Angel One paper-trading flip processing failed.', [
                'error' => $exception->getMessage(),
                'futures_price' => $futuresPrice,
            ]);
            $this->updateStatus(['last_error' => $exception->getMessage()]);
        }
    }

    /**
     * @param  list<string>  $tokens
     */
    private function subscriptionMessage(int $action, array $tokens, int $exchangeType = 2): string
    {
        return json_encode([
            'correlationID' => 'niftydesk',
            'action' => $action,
            'params' => [
                'mode' => 1,
                'tokenList' => [[
                    'exchangeType' => $exchangeType,
                    'tokens' => $tokens,
                ]],
            ],
        ], JSON_THROW_ON_ERROR);
    }
}
