<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;
use RuntimeException;

class RsiBacktest
{
    public const TIMEFRAME_GROUPS = [
        'Minutes' => [
            '1m' => '1 minute',
            '3m' => '3 minutes',
            '5m' => '5 minutes',
            '15m' => '15 minutes',
            '30m' => '30 minutes',
            '45m' => '45 minutes',
        ],
        'Hours' => [
            '1h' => '1 hour',
            '2h' => '2 hours',
            '4h' => '4 hours',
        ],
        'Days' => [
            '1d' => '1 day',
            '2d' => '2 days',
            '3d' => '3 days',
            '4d' => '4 days',
            '5d' => '5 days',
        ],
        'Weeks' => [
            '1w' => '1 week',
            '2w' => '2 weeks',
            '3w' => '3 weeks',
        ],
        'Months' => [
            '1mo' => '1 month',
            '2mo' => '2 months',
            '3mo' => '3 months',
            '4mo' => '4 months',
            '5mo' => '5 months',
            '6mo' => '6 months',
            '7mo' => '7 months',
            '8mo' => '8 months',
            '9mo' => '9 months',
            '10mo' => '10 months',
        ],
    ];

    /**
     * @var array<string, array{base: string, base_minutes: int|null, factor: int, unit: string}>
     */
    public const TIMEFRAMES = [
        '1m' => ['base' => 'ONE_MINUTE', 'base_minutes' => 1, 'factor' => 1, 'unit' => 'minute'],
        '3m' => ['base' => 'THREE_MINUTE', 'base_minutes' => 3, 'factor' => 1, 'unit' => 'minute'],
        '5m' => ['base' => 'FIVE_MINUTE', 'base_minutes' => 5, 'factor' => 1, 'unit' => 'minute'],
        '15m' => ['base' => 'FIFTEEN_MINUTE', 'base_minutes' => 15, 'factor' => 1, 'unit' => 'minute'],
        '30m' => ['base' => 'THIRTY_MINUTE', 'base_minutes' => 30, 'factor' => 1, 'unit' => 'minute'],
        '45m' => ['base' => 'FIFTEEN_MINUTE', 'base_minutes' => 15, 'factor' => 3, 'unit' => 'minute'],
        '1h' => ['base' => 'ONE_HOUR', 'base_minutes' => 60, 'factor' => 1, 'unit' => 'hour'],
        '2h' => ['base' => 'ONE_HOUR', 'base_minutes' => 60, 'factor' => 2, 'unit' => 'hour'],
        '4h' => ['base' => 'ONE_HOUR', 'base_minutes' => 60, 'factor' => 4, 'unit' => 'hour'],
        '1d' => ['base' => 'ONE_DAY', 'base_minutes' => null, 'factor' => 1, 'unit' => 'day'],
        '2d' => ['base' => 'ONE_DAY', 'base_minutes' => null, 'factor' => 2, 'unit' => 'day'],
        '3d' => ['base' => 'ONE_DAY', 'base_minutes' => null, 'factor' => 3, 'unit' => 'day'],
        '4d' => ['base' => 'ONE_DAY', 'base_minutes' => null, 'factor' => 4, 'unit' => 'day'],
        '5d' => ['base' => 'ONE_DAY', 'base_minutes' => null, 'factor' => 5, 'unit' => 'day'],
        '1w' => ['base' => 'ONE_DAY', 'base_minutes' => null, 'factor' => 1, 'unit' => 'week'],
        '2w' => ['base' => 'ONE_DAY', 'base_minutes' => null, 'factor' => 2, 'unit' => 'week'],
        '3w' => ['base' => 'ONE_DAY', 'base_minutes' => null, 'factor' => 3, 'unit' => 'week'],
        '1mo' => ['base' => 'ONE_DAY', 'base_minutes' => null, 'factor' => 1, 'unit' => 'month'],
        '2mo' => ['base' => 'ONE_DAY', 'base_minutes' => null, 'factor' => 2, 'unit' => 'month'],
        '3mo' => ['base' => 'ONE_DAY', 'base_minutes' => null, 'factor' => 3, 'unit' => 'month'],
        '4mo' => ['base' => 'ONE_DAY', 'base_minutes' => null, 'factor' => 4, 'unit' => 'month'],
        '5mo' => ['base' => 'ONE_DAY', 'base_minutes' => null, 'factor' => 5, 'unit' => 'month'],
        '6mo' => ['base' => 'ONE_DAY', 'base_minutes' => null, 'factor' => 6, 'unit' => 'month'],
        '7mo' => ['base' => 'ONE_DAY', 'base_minutes' => null, 'factor' => 7, 'unit' => 'month'],
        '8mo' => ['base' => 'ONE_DAY', 'base_minutes' => null, 'factor' => 8, 'unit' => 'month'],
        '9mo' => ['base' => 'ONE_DAY', 'base_minutes' => null, 'factor' => 9, 'unit' => 'month'],
        '10mo' => ['base' => 'ONE_DAY', 'base_minutes' => null, 'factor' => 10, 'unit' => 'month'],
    ];

    public function __construct(private readonly AngelOneClient $angelOne) {}

    /**
     * @return list<array{id: string, symbol: string, label: string, type: string, exchange: string, token: string}>
     */
    public function instruments(): array
    {
        $instruments = $this->angelOne->instruments();
        $fnoStocks = [];

        foreach ($instruments as $instrument) {
            if (($instrument['exch_seg'] ?? null) === 'NFO'
                && in_array($instrument['instrumenttype'] ?? null, ['OPTSTK', 'FUTSTK'], true)
                && filled($instrument['name'] ?? null)) {
                $fnoStocks[strtoupper((string) $instrument['name'])] = true;
            }
        }

        $catalog = [];

        foreach ($instruments as $instrument) {
            $exchange = (string) ($instrument['exch_seg'] ?? '');
            $token = (string) ($instrument['token'] ?? '');
            $name = strtoupper((string) ($instrument['name'] ?? ''));

            if (($instrument['instrumenttype'] ?? null) === 'AMXIDX'
                && in_array($exchange, ['NSE', 'BSE'], true)
                && $name !== ''
                && $token !== '') {
                $catalog[] = [
                    'id' => "index:{$exchange}:{$token}",
                    'symbol' => $name,
                    'label' => $name.' ('.$exchange.' index)',
                    'type' => 'Index',
                    'exchange' => $exchange,
                    'token' => $token,
                ];

                continue;
            }

            $symbol = (string) ($instrument['symbol'] ?? '');
            $stockName = str_ends_with($symbol, '-EQ') ? strtoupper(substr($symbol, 0, -3)) : '';

            if ($exchange === 'NSE'
                && ($instrument['instrumenttype'] ?? null) !== 'AMXIDX'
                && $stockName !== ''
                && isset($fnoStocks[$stockName])
                && $token !== '') {
                $catalog[] = [
                    'id' => 'stock:'.$symbol,
                    'symbol' => $stockName,
                    'label' => $stockName.' (NSE F&O stock)',
                    'type' => 'F&O stock',
                    'exchange' => $exchange,
                    'token' => $token,
                ];
            }
        }

        $catalog = collect($catalog)
            ->unique('id')
            ->all();

        $indexPriority = ['NIFTY' => 0, 'BANKNIFTY' => 1, 'SENSEX' => 2];

        usort($catalog, static function (array $left, array $right) use ($indexPriority): int {
            $priorityDifference = ($indexPriority[$left['symbol']] ?? 3) <=> ($indexPriority[$right['symbol']] ?? 3);

            return $priorityDifference !== 0
                ? $priorityDifference
                : strnatcasecmp($left['label'], $right['label']);
        });

        return $catalog;
    }

    /**
     * @return array{
     *     instrument: string,
     *     instrument_label: string,
     *     timeframe: string,
     *     timeframe_label: string,
     *     start_date: string,
     *     end_date: string,
     *     candles_count: int,
     *     history_candles_count: int,
     *     rsi_ready: bool,
     *     entries: list<array{
     *         direction: string,
     *         entry_time: string,
     *         entry_price: float,
     *         initial_stop: float,
     *         stop_loss: float,
     *         target_price: float,
     *         target_reached_time: ?string,
     *         trailing_active: bool,
     *         exit_time: ?string,
     *         exit_price: ?float,
     *         exit_reason: ?string,
     *         points: ?float,
     *         status: string,
     *         rsi_7: float,
     *         rsi_14: float,
     *         rsi_21: float
     *     }>
     * }
     */
    public function run(string $instrumentId, string $timeframeCode, string $startDate, string $endDate): array
    {
        $timeframe = self::TIMEFRAMES[$timeframeCode] ?? null;

        if ($timeframe === null) {
            throw new InvalidArgumentException('Choose a supported RSI timeframe.');
        }

        if (! $this->angelOne->isConfigured()) {
            throw new RuntimeException('Complete the Angel One settings in the server .env file first.');
        }

        $instrument = $this->findInstrument($instrumentId);
        $timezone = (string) config('angelone.timezone');
        $now = CarbonImmutable::now($timezone);
        $rangeStart = CarbonImmutable::parse($startDate, $timezone)->startOfDay();
        $rangeEnd = CarbonImmutable::parse($endDate, $timezone)->endOfDay();
        $historyStart = $rangeStart->subDays($this->warmupDays($timeframe));
        $historyStart = $this->alignHistoryStart($historyStart, $timeframe, $timezone);

        $rawCandles = $this->fetchCandles($instrument, $timeframe['base'], $historyStart, $rangeEnd, $now, $timezone);
        $baseCandles = $this->normalizeCandles(
            $rawCandles,
            $timeframe['base'],
            $historyStart,
            $rangeEnd,
            $now,
            $timezone,
        );
        $timeframeCandles = $this->aggregateCandles($baseCandles, $timeframe, $rangeEnd, $now, $timezone);
        $rangeCandles = array_values(array_filter(
            $timeframeCandles,
            static fn (array $candle): bool => $candle['time']->betweenIncluded($rangeStart, $rangeEnd),
        ));

        return [
            'instrument' => $instrument['symbol'],
            'instrument_label' => $instrument['label'],
            'timeframe' => $timeframeCode,
            'timeframe_label' => self::TIMEFRAME_GROUPS[$this->timeframeGroup($timeframeCode)][$timeframeCode],
            'start_date' => $startDate,
            'end_date' => $endDate,
            'candles_count' => count($rangeCandles),
            'history_candles_count' => count($timeframeCandles),
            'rsi_ready' => count($timeframeCandles) >= 22,
            'entries' => $this->entries(
                $timeframeCandles,
                $rangeStart,
                $rangeEnd,
                in_array($timeframe['unit'], ['minute', 'hour'], true),
            ),
        ];
    }

    private function timeframeGroup(string $timeframeCode): string
    {
        foreach (self::TIMEFRAME_GROUPS as $group => $timeframes) {
            if (array_key_exists($timeframeCode, $timeframes)) {
                return $group;
            }
        }

        throw new InvalidArgumentException('Choose a supported RSI timeframe.');
    }

    /**
     * @return array{id: string, symbol: string, label: string, exchange: string, token: string}
     */
    private function findInstrument(string $instrumentId): array
    {
        foreach ($this->instruments() as $instrument) {
            if ($instrument['id'] === $instrumentId) {
                return [
                    'id' => $instrument['id'],
                    'symbol' => $instrument['symbol'],
                    'label' => $instrument['label'],
                    'exchange' => $instrument['exchange'],
                    'token' => $instrument['token'],
                ];
            }
        }

        throw new InvalidArgumentException('Choose an index or F&O stock from the instrument list.');
    }

    /**
     * @param  array{id: string, symbol: string, label: string, exchange: string, token: string}  $instrument
     * @return list<array<int, string|int|float|null>>
     */
    private function fetchCandles(
        array $instrument,
        string $interval,
        CarbonImmutable $from,
        CarbonImmutable $to,
        CarbonImmutable $now,
        string $timezone,
    ): array {
        $chunkDays = $interval === 'ONE_DAY' ? 1800 : 25;
        $candles = [];
        $chunkStart = $from->startOfDay();

        while ($chunkStart->lessThanOrEqualTo($to)) {
            $chunkEnd = $chunkStart->addDays($chunkDays - 1);

            if ($chunkEnd->greaterThan($to)) {
                $chunkEnd = $to;
            }

            $requestStart = CarbonImmutable::parse($chunkStart->toDateString().' 09:15:00', $timezone);
            $requestEnd = CarbonImmutable::parse($chunkEnd->toDateString().' 15:30:00', $timezone);

            if ($chunkEnd->toDateString() === $now->toDateString() && $now->lessThan($requestEnd)) {
                $requestEnd = $now->greaterThan($requestStart)
                    ? $now
                    : $requestStart->addMinutes($interval === 'ONE_DAY' ? 1 : $this->baseMinutes($interval));
            }

            $cacheKey = 'angelone.rsi-backtest.v2.'.hash('sha256', implode('|', [
                $instrument['token'],
                $instrument['exchange'],
                $interval,
                $requestStart->format('Y-m-d H:i'),
                $requestEnd->format('Y-m-d H:i'),
            ]));
            $cacheExpiry = $chunkEnd->toDateString() < $now->toDateString()
                ? now()->addHours(6)
                : now()->addSeconds(30);
            $chunkCandles = Cache::remember(
                $cacheKey,
                $cacheExpiry,
                fn (): array => $this->angelOne->candles(
                    $instrument['token'],
                    $requestStart->format('Y-m-d H:i'),
                    $requestEnd->format('Y-m-d H:i'),
                    $interval,
                    $instrument['exchange'],
                ),
            );
            $candles = array_merge($candles, $chunkCandles);
            $chunkStart = $chunkEnd->addDay();
        }

        return $candles;
    }

    private function baseMinutes(string $interval): int
    {
        return match ($interval) {
            'ONE_MINUTE' => 1,
            'THREE_MINUTE' => 3,
            'FIVE_MINUTE' => 5,
            'FIFTEEN_MINUTE' => 15,
            'THIRTY_MINUTE' => 30,
            'ONE_HOUR' => 60,
            default => throw new InvalidArgumentException('Unsupported candle interval.'),
        };
    }

    private function warmupDays(array $timeframe): int
    {
        return match ($timeframe['unit']) {
            'minute', 'hour' => (int) ceil((21 * (int) $timeframe['base_minutes'] * $timeframe['factor']) / 375 * 1.5) + 3,
            'day' => 21 * $timeframe['factor'] * 2 + 10,
            'week' => 21 * $timeframe['factor'] * 7 + 7,
            'month' => 21 * $timeframe['factor'] * 31 + 31,
            default => throw new InvalidArgumentException('Unsupported RSI timeframe unit.'),
        };
    }

    /**
     * @param  array{base: string, base_minutes: int|null, factor: int, unit: string}  $timeframe
     */
    private function alignHistoryStart(
        CarbonImmutable $historyStart,
        array $timeframe,
        string $timezone,
    ): CarbonImmutable {
        if ($timeframe['unit'] === 'day' && $timeframe['factor'] > 1) {
            return $historyStart->startOfYear();
        }

        if ($timeframe['unit'] === 'week') {
            $weekAnchor = CarbonImmutable::parse('1970-01-05 00:00:00', $timezone)->getTimestamp();
            $weekStart = $historyStart->startOfWeek(CarbonImmutable::MONDAY)->startOfDay();
            $weekIndex = intdiv($weekStart->getTimestamp() - $weekAnchor, 604800);
            $groupIndex = intdiv($weekIndex, $timeframe['factor']);

            return CarbonImmutable::createFromTimestamp(
                $weekAnchor + ($groupIndex * $timeframe['factor'] * 604800),
                $timezone,
            );
        }

        if ($timeframe['unit'] === 'month') {
            $monthIndex = ($historyStart->year * 12) + $historyStart->month - 1;
            $groupStartIndex = intdiv($monthIndex, $timeframe['factor']) * $timeframe['factor'];

            return CarbonImmutable::create(
                intdiv($groupStartIndex, 12),
                ($groupStartIndex % 12) + 1,
                1,
                0,
                0,
                0,
                $timezone,
            );
        }

        return $historyStart;
    }

    /**
     * @param  list<array<int, string|int|float|null>>  $rawCandles
     * @return list<array{time: CarbonImmutable, open: float, high: float, low: float, close: float}>
     */
    private function normalizeCandles(
        array $rawCandles,
        string $interval,
        CarbonImmutable $historyStart,
        CarbonImmutable $rangeEnd,
        CarbonImmutable $now,
        string $timezone,
    ): array {
        $candles = [];
        $isDaily = $interval === 'ONE_DAY';
        $baseMinutes = $isDaily ? null : $this->baseMinutes($interval);

        foreach ($rawCandles as $candle) {
            if (! is_array($candle)
                || ! is_string($candle[0] ?? null)
                || ! is_numeric($candle[1] ?? null)
                || ! is_numeric($candle[2] ?? null)
                || ! is_numeric($candle[3] ?? null)
                || ! is_numeric($candle[4] ?? null)) {
                continue;
            }

            try {
                $time = CarbonImmutable::parse($candle[0], $timezone);
            } catch (InvalidArgumentException) {
                continue;
            }

            if ($time->toDateString() < $historyStart->toDateString()
                || $time->toDateString() > $rangeEnd->toDateString()) {
                continue;
            }

            if ($isDaily) {
                $sessionClose = CarbonImmutable::parse($time->toDateString().' 15:30:00', $timezone);

                if ($sessionClose->greaterThan($now)) {
                    continue;
                }

                $time = $sessionClose;
            } else {
                $sessionStart = CarbonImmutable::parse($time->toDateString().' 09:15:00', $timezone);
                $sessionClose = CarbonImmutable::parse($time->toDateString().' 15:30:00', $timezone);
                $elapsedMinutes = (int) $sessionStart->diffInMinutes($time, false);

                if ($elapsedMinutes < 0
                    || $time->format('H:i') >= '15:30'
                    || $elapsedMinutes % $baseMinutes !== 0) {
                    continue;
                }

                $candleEnd = $time->addMinutes($baseMinutes);

                if ($candleEnd->greaterThan($sessionClose) || $candleEnd->greaterThan($now)) {
                    continue;
                }
            }

            $candles[$time->getTimestamp()] = [
                'time' => $time,
                'open' => (float) $candle[1],
                'high' => (float) $candle[2],
                'low' => (float) $candle[3],
                'close' => (float) $candle[4],
            ];
        }

        ksort($candles);

        return array_values($candles);
    }

    /**
     * @param  list<array{time: CarbonImmutable, open: float, high: float, low: float, close: float}>  $candles
     * @param  array{base: string, base_minutes: int|null, factor: int, unit: string}  $timeframe
     * @return list<array{time: CarbonImmutable, open: float, high: float, low: float, close: float}>
     */
    private function aggregateCandles(
        array $candles,
        array $timeframe,
        CarbonImmutable $rangeEnd,
        CarbonImmutable $now,
        string $timezone,
    ): array {
        if (in_array($timeframe['unit'], ['minute', 'hour'], true)) {
            return $timeframe['factor'] === 1
                ? $candles
                : $this->aggregateIntradayCandles($candles, $timeframe, $now, $timezone);
        }

        if ($timeframe['unit'] === 'day') {
            return $timeframe['factor'] === 1
                ? $candles
                : $this->aggregateTradingDayCandles($candles, $timeframe['factor']);
        }

        return $this->aggregateCalendarCandles(
            $candles,
            $timeframe['unit'],
            $timeframe['factor'],
            $rangeEnd,
            $now,
            $timezone,
        );
    }

    /**
     * @param  list<array{time: CarbonImmutable, open: float, high: float, low: float, close: float}>  $candles
     * @param  array{base: string, base_minutes: int|null, factor: int, unit: string}  $timeframe
     * @return list<array{time: CarbonImmutable, open: float, high: float, low: float, close: float}>
     */
    private function aggregateIntradayCandles(
        array $candles,
        array $timeframe,
        CarbonImmutable $now,
        string $timezone,
    ): array {
        $baseMinutes = (int) $timeframe['base_minutes'];
        $groupMinutes = $baseMinutes * $timeframe['factor'];
        $candlesByTimestamp = [];

        foreach ($candles as $candle) {
            $sessionStart = CarbonImmutable::parse($candle['time']->toDateString().' 09:15:00', $timezone);
            $elapsedMinutes = (int) $sessionStart->diffInMinutes($candle['time']);
            $bucketStartMinute = intdiv($elapsedMinutes, $groupMinutes) * $groupMinutes;
            $groupStart = $sessionStart->addMinutes($bucketStartMinute);
            $groupEnd = $groupStart->addMinutes($groupMinutes);
            $sessionClose = CarbonImmutable::parse($candle['time']->toDateString().' 15:30:00', $timezone);

            if ($groupEnd->greaterThan($sessionClose) || $groupEnd->greaterThan($now)) {
                continue;
            }

            $candlesByTimestamp[$groupStart->getTimestamp()][$candle['time']->getTimestamp()] = $candle;
        }

        $aggregated = [];

        foreach ($candlesByTimestamp as $startTimestamp => $groupCandles) {
            $groupStart = CarbonImmutable::createFromTimestamp((int) $startTimestamp, $timezone);
            $lastCandle = null;
            $firstCandle = null;
            $complete = true;
            $high = -INF;
            $low = INF;

            for ($offset = 0; $offset < $timeframe['factor']; $offset++) {
                $expectedTimestamp = $groupStart->addMinutes($baseMinutes * $offset)->getTimestamp();
                $lastCandle = $groupCandles[$expectedTimestamp] ?? null;

                if ($lastCandle === null) {
                    $complete = false;

                    break;
                }

                if ($offset === 0) {
                    $firstCandle = $lastCandle;
                }

                $high = max($high, $lastCandle['high']);
                $low = min($low, $lastCandle['low']);
            }

            if ($complete && $firstCandle !== null && $lastCandle !== null) {
                $aggregated[] = [
                    'time' => $groupStart,
                    'open' => $firstCandle['open'],
                    'high' => $high,
                    'low' => $low,
                    'close' => $lastCandle['close'],
                ];
            }
        }

        return $aggregated;
    }

    /**
     * @param  list<array{time: CarbonImmutable, open: float, high: float, low: float, close: float}>  $candles
     * @return list<array{time: CarbonImmutable, open: float, high: float, low: float, close: float}>
     */
    private function aggregateTradingDayCandles(array $candles, int $factor): array
    {
        $aggregated = [];

        $candlesByYear = [];

        foreach ($candles as $candle) {
            $candlesByYear[$candle['time']->year][] = $candle;
        }

        foreach ($candlesByYear as $yearCandles) {
            foreach (array_chunk($yearCandles, $factor) as $group) {
                if (count($group) !== $factor) {
                    continue;
                }

                $lastCandle = $group[array_key_last($group)];
                $firstCandle = $group[0];
                $aggregated[] = [
                    'time' => $lastCandle['time'],
                    'open' => $firstCandle['open'],
                    'high' => max(array_column($group, 'high')),
                    'low' => min(array_column($group, 'low')),
                    'close' => $lastCandle['close'],
                ];
            }
        }

        return $aggregated;
    }

    /**
     * @param  list<array{time: CarbonImmutable, open: float, high: float, low: float, close: float}>  $candles
     * @return list<array{time: CarbonImmutable, open: float, high: float, low: float, close: float}>
     */
    private function aggregateCalendarCandles(
        array $candles,
        string $unit,
        int $factor,
        CarbonImmutable $rangeEnd,
        CarbonImmutable $now,
        string $timezone,
    ): array {
        $groups = [];
        $weekAnchor = CarbonImmutable::parse('1970-01-05 00:00:00', $timezone)->getTimestamp();

        foreach ($candles as $candle) {
            if ($unit === 'week') {
                $weekStart = $candle['time']->startOfWeek(CarbonImmutable::MONDAY)->startOfDay();
                $weekIndex = intdiv($weekStart->getTimestamp() - $weekAnchor, 604800);
                $groupIndex = intdiv($weekIndex, $factor);
                $groupStart = CarbonImmutable::createFromTimestamp($weekAnchor + ($groupIndex * $factor * 604800), $timezone);
                $groupEnd = $groupStart->addWeeks($factor)->subSecond();
            } else {
                $monthIndex = ($candle['time']->year * 12) + $candle['time']->month - 1;
                $groupIndex = intdiv($monthIndex, $factor);
                $groupStartIndex = $groupIndex * $factor;
                $groupStart = CarbonImmutable::create(
                    intdiv($groupStartIndex, 12),
                    ($groupStartIndex % 12) + 1,
                    1,
                    0,
                    0,
                    0,
                    $timezone,
                );
                $groupEnd = $groupStart->addMonths($factor)->subSecond();
            }

            $groupTimestamp = $groupStart->getTimestamp();
            $groups[$groupTimestamp]['end'] = $groupEnd;
            $groups[$groupTimestamp]['candles'][] = $candle;
        }

        $effectiveEnd = $rangeEnd->lessThan($now) ? $rangeEnd : $now;
        $aggregated = [];

        foreach ($groups as $groupStartTimestamp => $group) {
            if ($group['end']->greaterThan($effectiveEnd)) {
                continue;
            }

            $lastCandle = $group['candles'][array_key_last($group['candles'])];
            $aggregated[] = [
                'time' => $lastCandle['time'],
                'open' => $group['candles'][0]['open'],
                'high' => max(array_column($group['candles'], 'high')),
                'low' => min(array_column($group['candles'], 'low')),
                'close' => $lastCandle['close'],
            ];
        }

        return $aggregated;
    }

    /**
     * @param  list<array{time: CarbonImmutable, open: float, high: float, low: float, close: float}>  $candles
     * @return list<array{
     *     direction: string,
     *     entry_time: string,
     *     entry_price: float,
     *     initial_stop: float,
     *     stop_loss: float,
     *     target_price: float,
     *     target_reached_time: ?string,
     *     trailing_active: bool,
     *     exit_time: ?string,
     *     exit_price: ?float,
     *     exit_reason: ?string,
     *     points: ?float,
     *     status: string,
     *     rsi_7: float,
     *     rsi_14: float,
     *     rsi_21: float
     * }>
     */
    private function entries(
        array $candles,
        CarbonImmutable $rangeStart,
        CarbonImmutable $rangeEnd,
        bool $skipFirstSessionCandle,
    ): array {
        $closes = array_column($candles, 'close');
        $rsiValues = [
            7 => $this->relativeStrengthIndex($closes, 7),
            14 => $this->relativeStrengthIndex($closes, 14),
            21 => $this->relativeStrengthIndex($closes, 21),
        ];
        $entries = [];
        $activeTrade = null;
        $previousCandle = null;
        $previousDirection = null;
        $previousSessionDate = null;

        foreach ($candles as $index => $candle) {
            $sessionDate = $candle['time']->toDateString();
            $isFirstSessionCandle = $sessionDate !== $previousSessionDate;
            $previousSessionDate = $sessionDate;
            $rsi7 = $rsiValues[7][$index];
            $rsi14 = $rsiValues[14][$index];
            $rsi21 = $rsiValues[21][$index];

            if ($activeTrade !== null && $previousCandle !== null) {
                if ($activeTrade['trailing_active']) {
                    $trailingStop = $activeTrade['direction'] === 'long'
                        ? $previousCandle['low']
                        : $previousCandle['high'];
                    $activeTrade['stop_loss'] = $activeTrade['direction'] === 'long'
                        ? max($activeTrade['stop_loss'], $trailingStop)
                        : min($activeTrade['stop_loss'], $trailingStop);
                }

                $exitPrice = $this->stopExitPrice($candle, $activeTrade['direction'], $activeTrade['stop_loss']);

                if ($exitPrice !== null) {
                    $activeTrade['exit_time'] = $candle['time']->toIso8601String();
                    $activeTrade['exit_price'] = round($exitPrice, 2);
                    $activeTrade['exit_reason'] = $activeTrade['trailing_active'] ? 'trailing_stop' : 'stop_loss';
                    $activeTrade['points'] = round(
                        $activeTrade['direction'] === 'long'
                            ? $exitPrice - $activeTrade['entry_price']
                            : $activeTrade['entry_price'] - $exitPrice,
                        2,
                    );
                    $activeTrade['status'] = 'closed';
                    $entries[] = $activeTrade;
                    $activeTrade = null;
                } elseif (! $activeTrade['trailing_active']) {
                    $targetReached = $activeTrade['direction'] === 'long'
                        ? $candle['high'] >= $activeTrade['target_price']
                        : $candle['low'] <= $activeTrade['target_price'];

                    if ($targetReached) {
                        $activeTrade['target_reached_time'] = $candle['time']->toIso8601String();
                        $activeTrade['trailing_active'] = true;
                    }
                }
            }

            if ($rsi7 === null || $rsi14 === null || $rsi21 === null) {
                $previousDirection = null;
                $previousCandle = $candle;

                continue;
            }

            $direction = $rsi7 > 60 && $rsi14 > 60 && $rsi21 > 60
                ? 'long'
                : ($rsi7 < 40 && $rsi14 < 40 && $rsi21 < 40 ? 'short' : null);
            $newSignal = $direction !== null && $direction !== $previousDirection;
            $skipEntry = $skipFirstSessionCandle && $isFirstSessionCandle;

            if ($newSignal
                && ! $skipEntry
                && $candle['time']->betweenIncluded($rangeStart, $rangeEnd)) {
                if ($activeTrade === null && $previousCandle !== null) {
                    $entryPrice = round($candle['close'], 2);
                    $initialStop = round(
                        $direction === 'long' ? $previousCandle['low'] : $previousCandle['high'],
                        2,
                    );
                    $targetPrice = round($entryPrice + ($direction === 'long' ? 100 : -100), 2);

                    $activeTrade = [
                        'direction' => $direction,
                        'entry_time' => $candle['time']->toIso8601String(),
                        'entry_price' => $entryPrice,
                        'initial_stop' => $initialStop,
                        'stop_loss' => $initialStop,
                        'target_price' => $targetPrice,
                        'target_reached_time' => null,
                        'trailing_active' => false,
                        'exit_time' => null,
                        'exit_price' => null,
                        'exit_reason' => null,
                        'points' => null,
                        'status' => 'open',
                        'rsi_7' => round($rsi7, 2),
                        'rsi_14' => round($rsi14, 2),
                        'rsi_21' => round($rsi21, 2),
                    ];
                }
            }

            if (! ($skipEntry && $newSignal)) {
                $previousDirection = $direction;
            }

            $previousCandle = $candle;
        }

        if ($activeTrade !== null) {
            $entries[] = $activeTrade;
        }

        return $entries;
    }

    /**
     * @param  array{time: CarbonImmutable, open: float, high: float, low: float, close: float}  $candle
     */
    private function stopExitPrice(array $candle, string $direction, float $stopLoss): ?float
    {
        if ($direction === 'long') {
            if ($candle['open'] <= $stopLoss) {
                return $candle['open'];
            }

            return $candle['low'] <= $stopLoss ? $stopLoss : null;
        }

        if ($candle['open'] >= $stopLoss) {
            return $candle['open'];
        }

        return $candle['high'] >= $stopLoss ? $stopLoss : null;
    }

    /**
     * @param  list<float>  $closes
     * @return list<float|null>
     */
    private function relativeStrengthIndex(array $closes, int $period): array
    {
        $values = array_fill(0, count($closes), null);

        if (count($closes) <= $period) {
            return $values;
        }

        $averageGain = 0.0;
        $averageLoss = 0.0;

        for ($index = 1; $index <= $period; $index++) {
            $change = $closes[$index] - $closes[$index - 1];
            $averageGain += max($change, 0);
            $averageLoss += max(-$change, 0);
        }

        $averageGain /= $period;
        $averageLoss /= $period;
        $values[$period] = $this->rsiValue($averageGain, $averageLoss);

        for ($index = $period + 1; $index < count($closes); $index++) {
            $change = $closes[$index] - $closes[$index - 1];
            $averageGain = (($averageGain * ($period - 1)) + max($change, 0)) / $period;
            $averageLoss = (($averageLoss * ($period - 1)) + max(-$change, 0)) / $period;
            $values[$index] = $this->rsiValue($averageGain, $averageLoss);
        }

        return $values;
    }

    private function rsiValue(float $averageGain, float $averageLoss): float
    {
        if ($averageGain === 0.0 && $averageLoss === 0.0) {
            return 50.0;
        }

        if ($averageLoss === 0.0) {
            return 100.0;
        }

        return 100 - (100 / (1 + ($averageGain / $averageLoss)));
    }
}
