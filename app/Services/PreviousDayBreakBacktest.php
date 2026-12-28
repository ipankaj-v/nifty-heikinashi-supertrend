<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;
use RuntimeException;

class PreviousDayBreakBacktest
{
    public const MAX_GAP_STOP_POINTS = 75;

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
    ];

    /**
     * @var array<string, array{base: string, base_minutes: int, factor: int}>
     */
    public const TIMEFRAMES = [
        '1m' => ['base' => 'ONE_MINUTE', 'base_minutes' => 1, 'factor' => 1],
        '3m' => ['base' => 'THREE_MINUTE', 'base_minutes' => 3, 'factor' => 1],
        '5m' => ['base' => 'FIVE_MINUTE', 'base_minutes' => 5, 'factor' => 1],
        '15m' => ['base' => 'FIFTEEN_MINUTE', 'base_minutes' => 15, 'factor' => 1],
        '30m' => ['base' => 'THIRTY_MINUTE', 'base_minutes' => 30, 'factor' => 1],
        '45m' => ['base' => 'FIFTEEN_MINUTE', 'base_minutes' => 15, 'factor' => 3],
        '1h' => ['base' => 'ONE_HOUR', 'base_minutes' => 60, 'factor' => 1],
        '2h' => ['base' => 'ONE_HOUR', 'base_minutes' => 60, 'factor' => 2],
        '4h' => ['base' => 'ONE_HOUR', 'base_minutes' => 60, 'factor' => 4],
    ];

    public function __construct(
        private readonly AngelOneClient $angelOne,
        private readonly RsiBacktest $rsiBacktest,
    ) {}

    /**
     * @return list<array{id: string, symbol: string, label: string, type: string, exchange: string, token: string}>
     */
    public function instruments(): array
    {
        return $this->rsiBacktest->instruments();
    }

    /**
     * @return array{
     *     instrument: string,
     *     instrument_label: string,
     *     period: string,
     *     timeframe: string,
     *     timeframe_label: string,
     *     start_date: string,
     *     end_date: string,
     *     candles_count: int,
     *     entries: list<array{
     *         direction: string,
     *         entry_time: string,
     *         entry_price: float,
     *         previous_period_level: float,
     *         opening_range_level?: float,
     *         previous_day_level?: float,
     *         stop_price: ?float,
     *         risk_points: ?float,
     *         favourable_points: ?float,
     *         max_rr_achieved: ?float,
     *         highest_whole_rr: ?int,
     *         exit_stop_price: ?float,
     *         exit_time: ?string,
     *         exit_price: ?float,
     *         exit_reason: ?string,
     *         points: ?float,
     *         status: string
     *     }>
     * }
     */
    public function run(
        string $instrumentId,
        string $timeframeCode,
        string $startDate,
        string $endDate,
        string $period = 'day',
    ): array {
        $timeframe = self::TIMEFRAMES[$timeframeCode] ?? null;

        if ($timeframe === null) {
            throw new InvalidArgumentException('Choose a supported intraday timeframe.');
        }

        if (! in_array($period, ['day', 'week', 'month', 'orb'], true)) {
            throw new InvalidArgumentException('Choose a supported reference period.');
        }

        if (! $this->angelOne->isConfigured()) {
            throw new RuntimeException('Complete the Angel One settings in the server .env file first.');
        }

        $instrument = $this->findInstrument($instrumentId);
        $timezone = (string) config('angelone.timezone');
        $now = CarbonImmutable::now($timezone);
        $rangeStart = CarbonImmutable::parse($startDate, $timezone)->startOfDay();
        $rangeEnd = CarbonImmutable::parse($endDate, $timezone)->endOfDay();
        $historyStart = match ($period) {
            'week' => $rangeStart->startOfWeek()->subWeek(),
            'month' => $rangeStart->startOfMonth()->subMonth(),
            'orb' => $rangeStart,
            default => $rangeStart->subDays(14),
        };

        $baseCandles = $this->normalizeCandles(
            $this->fetchCandles($instrument, $timeframe['base'], $historyStart, $rangeEnd, $now, $timezone),
            $timeframe['base_minutes'],
            $historyStart,
            $rangeEnd,
            $now,
            $timezone,
        );
        $timeframeCandles = $this->aggregateCandles($baseCandles, $timeframe, $timezone);
        $timeframeMinutes = $timeframe['base_minutes'] * $timeframe['factor'];

        if ($period === 'orb') {
            $entries = $this->openingRangeEntries(
                $timeframeCandles,
                $timeframeMinutes,
                $rangeStart,
                $rangeEnd,
                $now,
            );
        } else {
            $dailyLevels = $this->dailyLevels($baseCandles);
            [$referenceLevels, $previousPeriods] = $this->referencePeriods($dailyLevels, $period);
            $previousSessions = $this->previousSessions($dailyLevels);
            $entries = $this->entries(
                $timeframeCandles,
                $referenceLevels,
                $previousPeriods,
                $dailyLevels,
                $previousSessions,
                $period,
                $timeframeMinutes,
                $rangeStart,
                $rangeEnd,
                $now,
            );
        }
        $candlesCount = count(array_filter(
            $timeframeCandles,
            static fn (array $candle): bool => $candle['time']->betweenIncluded($rangeStart, $rangeEnd),
        ));

        return [
            'instrument' => $instrument['symbol'],
            'instrument_label' => $instrument['label'],
            'period' => $period,
            'timeframe' => $timeframeCode,
            'timeframe_label' => $this->timeframeLabel($timeframeCode),
            'start_date' => $startDate,
            'end_date' => $endDate,
            'candles_count' => $candlesCount,
            'entries' => $entries,
        ];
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

    private function timeframeLabel(string $timeframeCode): string
    {
        foreach (self::TIMEFRAME_GROUPS as $timeframes) {
            if (isset($timeframes[$timeframeCode])) {
                return $timeframes[$timeframeCode];
            }
        }

        throw new InvalidArgumentException('Choose a supported intraday timeframe.');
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
        $candles = [];
        $chunkStart = $from->startOfDay();

        while ($chunkStart->lessThanOrEqualTo($to)) {
            $chunkEnd = $chunkStart->addDays(24);

            if ($chunkEnd->greaterThan($to)) {
                $chunkEnd = $to;
            }

            $requestStart = CarbonImmutable::parse($chunkStart->toDateString().' 09:15:00', $timezone);
            $requestEnd = CarbonImmutable::parse($chunkEnd->toDateString().' 15:30:00', $timezone);

            if ($chunkEnd->toDateString() === $now->toDateString() && $now->lessThan($requestEnd)) {
                $requestEnd = $now->greaterThan($requestStart)
                    ? $now
                    : $requestStart->addMinutes($this->baseMinutes($interval));
            }

            $cacheKey = 'angelone.previous-day-break.v1.'.hash('sha256', implode('|', [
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

    /**
     * @param  list<array<int, string|int|float|null>>  $rawCandles
     * @return list<array{time: CarbonImmutable, open: float, high: float, low: float, close: float}>
     */
    private function normalizeCandles(
        array $rawCandles,
        int $baseMinutes,
        CarbonImmutable $historyStart,
        CarbonImmutable $rangeEnd,
        CarbonImmutable $now,
        string $timezone,
    ): array {
        $candles = [];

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

            $sessionStart = CarbonImmutable::parse($time->toDateString().' 09:15:00', $timezone);
            $sessionClose = CarbonImmutable::parse($time->toDateString().' 15:30:00', $timezone);
            $elapsedMinutes = intdiv($time->getTimestamp() - $sessionStart->getTimestamp(), 60);
            $candleClose = $time->addMinutes($baseMinutes);

            if ($time->toDateString() < $historyStart->toDateString()
                || $time->toDateString() > $rangeEnd->toDateString()
                || $elapsedMinutes < 0
                || $elapsedMinutes % $baseMinutes !== 0
                || $time->format('H:i') >= '15:30'
                || $candleClose->greaterThan($sessionClose)
                || $candleClose->greaterThan($now)) {
                continue;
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
     * @param  array{base: string, base_minutes: int, factor: int}  $timeframe
     * @return list<array{time: CarbonImmutable, open: float, high: float, low: float, close: float}>
     */
    private function aggregateCandles(array $candles, array $timeframe, string $timezone): array
    {
        if ($timeframe['factor'] === 1) {
            return $candles;
        }

        $baseMinutes = $timeframe['base_minutes'];
        $groupMinutes = $baseMinutes * $timeframe['factor'];
        $groups = [];

        foreach ($candles as $candle) {
            $sessionStart = CarbonImmutable::parse($candle['time']->toDateString().' 09:15:00', $timezone);
            $elapsedMinutes = intdiv($candle['time']->getTimestamp() - $sessionStart->getTimestamp(), 60);
            $bucketStart = intdiv($elapsedMinutes, $groupMinutes) * $groupMinutes;
            $groupStart = $sessionStart->addMinutes($bucketStart);
            $groups[$groupStart->getTimestamp()][$candle['time']->getTimestamp()] = $candle;
        }

        $aggregated = [];

        foreach ($groups as $startTimestamp => $groupCandles) {
            $groupStart = CarbonImmutable::createFromTimestamp((int) $startTimestamp, $timezone);
            $firstCandle = null;
            $lastCandle = null;
            $high = -INF;
            $low = INF;
            $complete = true;

            for ($offset = 0; $offset < $timeframe['factor']; $offset++) {
                $expectedTimestamp = $groupStart->addMinutes($baseMinutes * $offset)->getTimestamp();
                $candle = $groupCandles[$expectedTimestamp] ?? null;

                if ($candle === null) {
                    $complete = false;

                    break;
                }

                $firstCandle ??= $candle;
                $lastCandle = $candle;
                $high = max($high, $candle['high']);
                $low = min($low, $candle['low']);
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
     * @return array<string, array{high: float, low: float, close: float}>
     */
    private function dailyLevels(array $candles): array
    {
        $levels = [];

        foreach ($candles as $candle) {
            $date = $candle['time']->toDateString();
            $levels[$date]['high'] = max($levels[$date]['high'] ?? -INF, $candle['high']);
            $levels[$date]['low'] = min($levels[$date]['low'] ?? INF, $candle['low']);
            $levels[$date]['close'] = $candle['close'];
        }

        ksort($levels);

        return $levels;
    }

    /**
     * @param  array<string, array{high: float, low: float, close: float}>  $dailyLevels
     * @return array{
     *     0: array<string, array{high: float, low: float, close: float}>,
     *     1: array<string, string>
     * }
     */
    private function referencePeriods(array $dailyLevels, string $period): array
    {
        $referenceLevels = [];
        $periodDates = [];

        foreach ($dailyLevels as $date => $levels) {
            $periodKey = $this->periodKey(CarbonImmutable::parse($date), $period);
            $referenceLevels[$periodKey]['high'] = max($referenceLevels[$periodKey]['high'] ?? -INF, $levels['high']);
            $referenceLevels[$periodKey]['low'] = min($referenceLevels[$periodKey]['low'] ?? INF, $levels['low']);
            $referenceLevels[$periodKey]['close'] = $levels['close'];
            $periodDates[$periodKey][] = $date;
        }

        ksort($referenceLevels);
        ksort($periodDates);

        $previousPeriods = [];
        $previousPeriodKey = null;

        foreach ($periodDates as $periodKey => $dates) {
            if ($previousPeriodKey !== null) {
                foreach ($dates as $date) {
                    $previousPeriods[$date] = $previousPeriodKey;
                }
            }

            $previousPeriodKey = $periodKey;
        }

        return [$referenceLevels, $previousPeriods];
    }

    private function periodKey(CarbonImmutable $date, string $period): string
    {
        return match ($period) {
            'week' => $date->startOfWeek()->toDateString(),
            'month' => $date->format('Y-m'),
            default => $date->toDateString(),
        };
    }

    private function periodEndTime(CarbonImmutable $date, string $period): CarbonImmutable
    {
        if ($period === 'week') {
            return $date->startOfWeek()->addDays(4)->setTime(15, 30);
        }

        $monthEnd = $date->endOfMonth();

        while ($monthEnd->isWeekend()) {
            $monthEnd = $monthEnd->subDay();
        }

        return $monthEnd->setTime(15, 30);
    }

    /**
     * @param  array<string, array{high: float, low: float, close: float}>  $dailyLevels
     * @return array<string, string>
     */
    private function previousSessions(array $dailyLevels): array
    {
        $previousSessions = [];
        $previousDate = null;

        foreach (array_keys($dailyLevels) as $date) {
            if ($previousDate !== null) {
                $previousSessions[$date] = $previousDate;
            }

            $previousDate = $date;
        }

        return $previousSessions;
    }

    /**
     * @param  list<array{time: CarbonImmutable, open: float, high: float, low: float, close: float}>  $candles
     * @return list<array<string, mixed>>
     */
    private function openingRangeEntries(
        array $candles,
        int $timeframeMinutes,
        CarbonImmutable $rangeStart,
        CarbonImmutable $rangeEnd,
        CarbonImmutable $now,
    ): array {
        $openingRanges = [];

        foreach ($candles as $candle) {
            if ($candle['time']->format('H:i') === '09:15') {
                $date = $candle['time']->toDateString();
                $openingRanges[$date] = [
                    'high' => $candle['high'],
                    'low' => $candle['low'],
                    'breakout_start' => $candle['time']->addMinutes($timeframeMinutes),
                ];
            }
        }

        $entries = [];

        foreach ($candles as $index => $candle) {
            $sessionDate = $candle['time']->toDateString();
            $openingRange = $openingRanges[$sessionDate] ?? null;
            $previousCandle = $candles[$index - 1] ?? null;

            if ($openingRange === null
                || $candle['time']->lessThan($openingRange['breakout_start'])
                || ! $candle['time']->betweenIncluded($rangeStart, $rangeEnd)
                || $candle['time']->addMinutes($timeframeMinutes)->format('H:i:s') > '14:30:00'
                || $previousCandle === null
                || $previousCandle['time']->toDateString() !== $sessionDate) {
                continue;
            }

            $breakout = $this->breakoutSignal(
                $candle,
                $previousCandle['close'],
                $openingRange,
                false,
            );

            if ($breakout === null) {
                continue;
            }

            $direction = $breakout['direction'];
            $entryPrice = round($candle['close'], 2);
            $stopPrice = $direction === 'long' ? $previousCandle['low'] : $previousCandle['high'];
            $riskPoints = round($direction === 'long'
                ? $entryPrice - $stopPrice
                : $stopPrice - $entryPrice, 2);
            $simulation = $riskPoints > 0
                ? $this->simulate(
                    $candles,
                    $index,
                    $sessionDate,
                    $direction,
                    $entryPrice,
                    (float) $stopPrice,
                    $riskPoints,
                    $timeframeMinutes,
                    'day',
                    $rangeEnd,
                    $now,
                )
                : null;

            $entries[] = [
                'direction' => $direction,
                'entry_time' => $candle['time']->toIso8601String(),
                'entry_price' => $entryPrice,
                'opening_range_level' => round($breakout['level'], 2),
                'stop_price' => $riskPoints > 0 ? round((float) $stopPrice, 2) : null,
                'risk_points' => $riskPoints > 0 ? $riskPoints : null,
                'favourable_points' => $simulation['favourable_points'] ?? null,
                'max_rr_achieved' => $simulation['max_rr_achieved'] ?? null,
                'highest_whole_rr' => $simulation['highest_whole_rr'] ?? null,
                'exit_stop_price' => $simulation['exit_stop_price'] ?? null,
                'exit_time' => $simulation['exit_time'] ?? null,
                'exit_price' => $simulation['exit_price'] ?? null,
                'exit_reason' => $simulation['exit_reason'] ?? null,
                'points' => $simulation['points'] ?? null,
                'status' => $simulation['status'] ?? 'invalid_stop',
            ];
        }

        return $entries;
    }

    /**
     * @param  list<array{time: CarbonImmutable, open: float, high: float, low: float, close: float}>  $candles
     * @param  array<string, array{high: float, low: float, close: float}>  $referenceLevels
     * @param  array<string, string>  $previousPeriods
     * @param  array<string, array{high: float, low: float, close: float}>  $dailyLevels
     * @param  array<string, string>  $previousSessions
     * @return list<array<string, mixed>>
     */
    private function entries(
        array $candles,
        array $referenceLevels,
        array $previousPeriods,
        array $dailyLevels,
        array $previousSessions,
        string $period,
        int $timeframeMinutes,
        CarbonImmutable $rangeStart,
        CarbonImmutable $rangeEnd,
        CarbonImmutable $now,
    ): array {
        $entries = [];

        foreach ($candles as $index => $candle) {
            $sessionDate = $candle['time']->toDateString();
            $previousPeriodKey = $previousPeriods[$sessionDate] ?? null;
            $previousDate = $previousSessions[$sessionDate] ?? null;
            $previousCandle = $candles[$index - 1] ?? null;

            if ($previousPeriodKey === null || $previousDate === null) {
                continue;
            }

            $entryConfirmationTime = $candle['time']->addMinutes($timeframeMinutes);

            if (! $candle['time']->betweenIncluded($rangeStart, $rangeEnd)
                || ($period === 'day' && $entryConfirmationTime->format('H:i:s') > '14:30:00')) {
                continue;
            }

            $previousPeriod = $referenceLevels[$previousPeriodKey];
            $previousDay = $dailyLevels[$previousDate];
            $isFirstSessionCandle = $candle['time']->format('H:i') === '09:15';
            $previousClose = $previousCandle !== null && $previousCandle['time']->toDateString() === $sessionDate
                ? $previousCandle['close']
                : $previousDay['close'];
            $breakout = $this->breakoutSignal($candle, $previousClose, $previousPeriod, $isFirstSessionCandle);

            if ($breakout === null) {
                continue;
            }

            $direction = $breakout['direction'];
            $stopCandle = $isFirstSessionCandle
                ? $candle
                : ($previousCandle !== null && $previousCandle['time']->toDateString() === $sessionDate
                    ? $previousCandle
                    : null);

            if ($stopCandle === null) {
                continue;
            }

            $previousLevel = $breakout['level'];
            $entryPrice = round($candle['close'], 2);
            $stopPrice = $direction === 'long' ? $stopCandle['low'] : $stopCandle['high'];
            $riskPoints = round($direction === 'long'
                ? $entryPrice - $stopPrice
                : $stopPrice - $entryPrice, 2);

            $isGapOpen = $isFirstSessionCandle
                && ($candle['open'] > $previousPeriod['high'] || $candle['open'] < $previousPeriod['low']);

            if ($isGapOpen && $riskPoints > self::MAX_GAP_STOP_POINTS) {
                continue;
            }

            $simulation = $riskPoints > 0
                ? $this->simulate(
                    $candles,
                    $index,
                    $sessionDate,
                    $direction,
                    $entryPrice,
                    (float) $stopPrice,
                    $riskPoints,
                    $timeframeMinutes,
                    $period,
                    $rangeEnd,
                    $now,
                )
                : null;
            $entry = [
                'direction' => $direction,
                'entry_time' => $candle['time']->toIso8601String(),
                'entry_price' => $entryPrice,
                'previous_period_level' => round($previousLevel, 2),
                'stop_price' => $riskPoints > 0 ? round((float) $stopPrice, 2) : null,
                'risk_points' => $riskPoints > 0 ? $riskPoints : null,
                'favourable_points' => $simulation['favourable_points'] ?? null,
                'max_rr_achieved' => $simulation['max_rr_achieved'] ?? null,
                'highest_whole_rr' => $simulation['highest_whole_rr'] ?? null,
                'exit_stop_price' => $simulation['exit_stop_price'] ?? null,
                'exit_time' => $simulation['exit_time'] ?? null,
                'exit_price' => $simulation['exit_price'] ?? null,
                'exit_reason' => $simulation['exit_reason'] ?? null,
                'points' => $simulation['points'] ?? null,
                'status' => $simulation['status'] ?? 'invalid_stop',
            ];

            if ($period === 'day') {
                $entry['previous_day_level'] = round($previousLevel, 2);
            }

            $entries[] = $entry;
        }

        return $entries;
    }

    /**
     * @param  array{time: CarbonImmutable, open: float, high: float, low: float, close: float}  $candle
     * @param  array{high: float, low: float, close?: float, breakout_start?: CarbonImmutable}  $referenceLevels
     * @return array{direction: string, level: float}|null
     */
    private function breakoutSignal(
        array $candle,
        float $previousClose,
        array $referenceLevels,
        bool $isFirstSessionCandle,
    ): ?array {
        $referencePrice = $isFirstSessionCandle ? $candle['open'] : $previousClose;

        if ($isFirstSessionCandle && $candle['open'] > $referenceLevels['high']) {
            if ($candle['close'] > $referenceLevels['high']) {
                return ['direction' => 'long', 'level' => $referenceLevels['high']];
            }

            if ($candle['close'] < $referenceLevels['high']) {
                return ['direction' => 'short', 'level' => $referenceLevels['high']];
            }

            return null;
        }

        if ($isFirstSessionCandle && $candle['open'] < $referenceLevels['low']) {
            if ($candle['close'] > $referenceLevels['low']) {
                return ['direction' => 'long', 'level' => $referenceLevels['low']];
            }

            if ($candle['close'] < $referenceLevels['low']) {
                return ['direction' => 'short', 'level' => $referenceLevels['low']];
            }

            return null;
        }

        if ($referencePrice <= $referenceLevels['low'] && $candle['close'] > $referenceLevels['low']) {
            return ['direction' => 'long', 'level' => $referenceLevels['low']];
        }

        if ($referencePrice >= $referenceLevels['high'] && $candle['close'] < $referenceLevels['high']) {
            return ['direction' => 'short', 'level' => $referenceLevels['high']];
        }

        if ($referencePrice <= $referenceLevels['high'] && $candle['close'] > $referenceLevels['high']) {
            return ['direction' => 'long', 'level' => $referenceLevels['high']];
        }

        if ($referencePrice >= $referenceLevels['low'] && $candle['close'] < $referenceLevels['low']) {
            return ['direction' => 'short', 'level' => $referenceLevels['low']];
        }

        return null;
    }

    /**
     * @param  list<array{time: CarbonImmutable, open: float, high: float, low: float, close: float}>  $candles
     * @return array{
     *     exit_time: ?string,
     *     exit_price: ?float,
     *     exit_reason: ?string,
     *     favourable_points: ?float,
     *     max_rr_achieved: ?float,
     *     highest_whole_rr: ?int,
     *     exit_stop_price: ?float,
     *     points: ?float,
     *     status: string
     * }
     */
    private function simulate(
        array $candles,
        int $entryIndex,
        string $sessionDate,
        string $direction,
        float $entryPrice,
        float $stopPrice,
        float $riskPoints,
        int $timeframeMinutes,
        string $period,
        CarbonImmutable $rangeEnd,
        CarbonImmutable $now,
    ): array {
        $favourablePoints = 0.0;
        $lastSessionCandle = null;
        $holdingPeriodKey = $period === 'day'
            ? null
            : $this->periodKey(CarbonImmutable::parse($sessionDate, (string) config('angelone.timezone')), $period);
        $lastPeriodCandle = $period === 'day'
            ? null
            : [$candles[$entryIndex], $candles[$entryIndex]['time']->addMinutes($timeframeMinutes)];
        $activeStopPrice = $stopPrice;

        for ($index = $entryIndex + 1; $index < count($candles); $index++) {
            $candle = $candles[$index];

            if ($period === 'day' && $candle['time']->toDateString() !== $sessionDate) {
                break;
            }

            if ($period !== 'day' && $this->periodKey($candle['time'], $period) !== $holdingPeriodKey) {
                if ($lastPeriodCandle !== null) {
                    [$lastCandle, $lastCandleCloseTime] = $lastPeriodCandle;

                    return $this->simulationResult(
                        $lastCandleCloseTime,
                        $lastCandle['close'],
                        'period_close',
                        $direction,
                        $entryPrice,
                        $riskPoints,
                        $favourablePoints,
                        $activeStopPrice,
                    );
                }

                break;
            }

            $candleCloseTime = $candle['time']->addMinutes($timeframeMinutes);

            if ($period === 'day' && $candleCloseTime->format('H:i:s') > '15:20:00') {
                break;
            }

            if ($period === 'day') {
                $lastSessionCandle = [$candle, $candleCloseTime];
            } else {
                $lastPeriodCandle = [$candle, $candleCloseTime];
            }

            $exitPrice = $this->stopExitPrice($candle, $direction, $activeStopPrice);

            if ($exitPrice !== null) {
                return $this->simulationResult(
                    $candleCloseTime,
                    $exitPrice,
                    $activeStopPrice === $stopPrice ? 'stop_loss' : 'trailing_stop',
                    $direction,
                    $entryPrice,
                    $riskPoints,
                    $favourablePoints,
                    $activeStopPrice,
                );
            }

            $favourablePoints = max($favourablePoints, $direction === 'long'
                ? $candle['high'] - $entryPrice
                : $entryPrice - $candle['low']);

            $highestWholeR = (int) floor(max(0, $favourablePoints) / $riskPoints);
            $trailingStopR = $highestWholeR >= 3
                ? $highestWholeR - 1
                : ($highestWholeR >= 2 ? 0 : null);

            if ($trailingStopR !== null
                && ($period !== 'day' || $candleCloseTime->format('H:i:s') < '15:20:00')) {
                $nextStopPrice = $entryPrice + ($direction === 'long' ? 1 : -1) * $riskPoints * $trailingStopR;
                $activeStopPrice = $direction === 'long'
                    ? max($activeStopPrice, $nextStopPrice)
                    : min($activeStopPrice, $nextStopPrice);
            }
        }

        if ($period !== 'day' && $lastPeriodCandle !== null) {
            [$lastCandle, $lastCandleCloseTime] = $lastPeriodCandle;
            $periodEndTime = $this->periodEndTime($candles[$entryIndex]['time'], $period);

            if ($periodEndTime->lessThanOrEqualTo($rangeEnd) && $periodEndTime->lessThanOrEqualTo($now)) {
                return $this->simulationResult(
                    $lastCandleCloseTime,
                    $lastCandle['close'],
                    'period_close',
                    $direction,
                    $entryPrice,
                    $riskPoints,
                    $favourablePoints,
                    $activeStopPrice,
                );
            }

            $maxRrAchieved = $favourablePoints / $riskPoints;

            return [
                'exit_time' => null,
                'exit_price' => null,
                'exit_reason' => null,
                'favourable_points' => round($favourablePoints, 2),
                'max_rr_achieved' => round($maxRrAchieved, 2),
                'highest_whole_rr' => (int) floor($maxRrAchieved),
                'exit_stop_price' => round($activeStopPrice, 2),
                'points' => null,
                'status' => 'open',
            ];
        }

        if ($lastSessionCandle === null) {
            return [
                'exit_time' => null,
                'exit_price' => null,
                'exit_reason' => null,
                'favourable_points' => null,
                'max_rr_achieved' => null,
                'highest_whole_rr' => null,
                'exit_stop_price' => null,
                'points' => null,
                'status' => 'no_followup_data',
            ];
        }

        [$lastCandle, $lastCandleCloseTime] = $lastSessionCandle;

        return $this->simulationResult(
            $lastCandleCloseTime,
            $lastCandle['close'],
            'session_close',
            $direction,
            $entryPrice,
            $riskPoints,
            $favourablePoints,
            $activeStopPrice,
        );
    }

    /**
     * @param  array{time: CarbonImmutable, open: float, high: float, low: float, close: float}  $candle
     */
    private function stopExitPrice(array $candle, string $direction, float $stopPrice): ?float
    {
        if ($direction === 'long') {
            if ($candle['open'] <= $stopPrice) {
                return $candle['open'];
            }

            return $candle['low'] <= $stopPrice ? $stopPrice : null;
        }

        if ($candle['open'] >= $stopPrice) {
            return $candle['open'];
        }

        return $candle['high'] >= $stopPrice ? $stopPrice : null;
    }

    /**
     * @return array{
     *     exit_time: string,
     *     exit_price: float,
     *     exit_reason: string,
     *     favourable_points: float,
     *     max_rr_achieved: float,
     *     highest_whole_rr: int,
     *     exit_stop_price: float,
     *     points: float,
     *     status: string
     * }
     */
    private function simulationResult(
        CarbonImmutable $exitTime,
        float $exitPrice,
        string $exitReason,
        string $direction,
        float $entryPrice,
        float $riskPoints,
        float $favourablePoints,
        float $exitStopPrice,
    ): array {
        $favourablePoints = round(max(0, $favourablePoints), 2);
        $maxRrAchieved = $favourablePoints / $riskPoints;

        return [
            'exit_time' => $exitTime->toIso8601String(),
            'exit_price' => round($exitPrice, 2),
            'exit_reason' => $exitReason,
            'favourable_points' => $favourablePoints,
            'max_rr_achieved' => round($maxRrAchieved, 2),
            'highest_whole_rr' => (int) floor($maxRrAchieved),
            'exit_stop_price' => round($exitStopPrice, 2),
            'points' => round($direction === 'long' ? $exitPrice - $entryPrice : $entryPrice - $exitPrice, 2),
            'status' => 'closed',
        ];
    }
}
