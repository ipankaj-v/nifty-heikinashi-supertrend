<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use RuntimeException;
use Throwable;

class StockScreener
{
    private const TIMEFRAMES = [
        '5-minute' => ['interval' => 'FIVE_MINUTE', 'days' => 5, 'lookback' => 20],
        '15-minute' => ['interval' => 'FIFTEEN_MINUTE', 'days' => 10, 'lookback' => 20],
        'daily' => ['interval' => 'ONE_DAY', 'days' => 180, 'lookback' => 20],
    ];

    public function __construct(
        private readonly AngelOneClient $angelOne,
        private readonly HeikinAshiSupertrend $indicator,
    ) {}

    /**
     * @return array{status: string, timeframe: string, scanned: int, matches: list<array<string, mixed>>, errors: int}
     */
    public function scan(string $timeframe = 'daily', int $limit = 100): array
    {
        if (! isset(self::TIMEFRAMES[$timeframe])) {
            throw new RuntimeException('Unsupported stock-screener timeframe.');
        }

        if (! $this->angelOne->isConfigured()) {
            throw new RuntimeException('Complete the Angel One settings in the server .env file first.');
        }

        $now = CarbonImmutable::now(config('angelone.timezone'));
        $settings = self::TIMEFRAMES[$timeframe];
        $instruments = array_values(array_filter(
            $this->angelOne->instruments(),
            fn (array $instrument): bool => ($instrument['exch_seg'] ?? null) === 'NSE'
                && ($instrument['instrumenttype'] ?? null) !== 'AMXIDX'
                && str_ends_with((string) ($instrument['symbol'] ?? ''), '-EQ'),
        ));
        $matches = [];
        $errors = 0;
        $scanned = 0;

        foreach ($instruments as $instrument) {
            if ($this->angelOne->isRateLimited()) {
                break;
            }

            try {
                $candles = $this->angelOne->candles(
                    (string) $instrument['token'],
                    $now->subDays((int) $settings['days'])->format('Y-m-d 09:15'),
                    $now->format('Y-m-d 15:30'),
                    (string) $settings['interval'],
                    'NSE',
                );
                $scanned++;

                $match = $this->rank($instrument, $candles, (int) $settings['lookback']);

                if ($match !== null) {
                    $matches[] = $match;
                }
            } catch (Throwable) {
                $errors++;
            }
        }

        usort($matches, fn (array $left, array $right): int => $right['score'] <=> $left['score']);

        return [
            'status' => $this->angelOne->isRateLimited() ? 'rate_limited' : 'complete',
            'timeframe' => $timeframe,
            'scanned' => $scanned,
            'matches' => array_slice($matches, 0, max(1, $limit)),
            'errors' => $errors,
        ];
    }

    /**
     * @param  array<string, mixed>  $instrument
     * @param  list<array<int, string|int|float|null>>  $candles
     * @return array<string, mixed>|null
     */
    private function rank(array $instrument, array $candles, int $lookback): ?array
    {
        if (count($candles) < 12) {
            return null;
        }

        $latest = $candles[array_key_last($candles)];
        $prior = $candles[max(0, count($candles) - $lookback - 1)];
        $latestClose = (float) $latest[4];
        $priorClose = (float) $prior[4];
        $momentum = $priorClose > 0 ? (($latestClose - $priorClose) / $priorClose) * 100 : 0;
        $trueRanges = [];
        $volumes = [];

        foreach ($candles as $index => $candle) {
            $high = (float) $candle[2];
            $low = (float) $candle[3];
            $close = (float) $candle[4];
            $previousClose = $index === 0 ? (float) $candle[1] : (float) $candles[$index - 1][4];
            $trueRanges[] = max($high - $low, abs($high - $previousClose), abs($low - $previousClose));
            $volumes[] = (float) ($candle[5] ?? 0);
        }

        $atr = array_sum(array_slice($trueRanges, -14)) / min(14, count($trueRanges));
        $volatility = $latestClose > 0 ? ($atr / $latestClose) * 100 : 0;
        $recentVolumes = array_slice($volumes, -6);
        $averageVolume = count($recentVolumes) > 1
            ? array_sum(array_slice($recentVolumes, 0, -1)) / (count($recentVolumes) - 1)
            : 0;
        $volumeRatio = $averageVolume > 0 ? (float) $volumes[array_key_last($volumes)] / $averageVolume : 1;
        $trend = $this->indicator->analyzeRegularCandles(
            $candles,
            10,
            (float) config('angelone.supertrend_multiplier', 3.0),
            0,
        );
        $supertrend = $trend['direction'] === 1 ? 'bullish' : 'bearish';
        $momentumScore = abs($momentum) * 2.5;
        $volatilityScore = $volatility * 5;
        $volumeScore = max(0, min(20, ($volumeRatio - 1) * 10));
        $directionBonus = $momentum >= 0 ? 5 : -5;
        $score = round($momentumScore + $volatilityScore + $volumeScore + $directionBonus, 2);

        if ($volatility < 0.5 && abs($momentum) < 1.5 && $volumeRatio < 1.5) {
            return null;
        }

        $symbol = (string) $instrument['symbol'];

        return [
            'symbol' => str_ends_with($symbol, '-EQ') ? substr($symbol, 0, -3) : $symbol,
            'token' => (string) $instrument['token'],
            'close' => round($latestClose, 2),
            'momentum_pct' => round($momentum, 2),
            'volatility_pct' => round($volatility, 2),
            'volume_ratio' => round($volumeRatio, 2),
            'supertrend' => $trend !== null ? $supertrend : 'warming_up',
            'score' => $score,
        ];
    }
}
