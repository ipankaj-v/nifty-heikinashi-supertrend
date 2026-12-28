<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

class FnoArbitrageScanner
{
    public function __construct(private readonly AngelOneClient $angelOne) {}

    /**
     * @return array{status: string, scanned: int, matches: list<array<string, mixed>>, threshold_percent: float, sampled_at: string, rate_limited: bool, errors: int}
     */
    public function scan(float $thresholdPercent = 1.0, int $expiryCount = 2): array
    {
        if (! $this->angelOne->isConfigured()) {
            throw new RuntimeException('Complete the Angel One settings in the server .env file first.');
        }

        $thresholdPercent = max(0, $thresholdPercent);
        $expiryCount = max(1, min(2, $expiryCount));

        return Cache::remember('angelone.fno-arbitrage.'.implode('.', [$thresholdPercent, $expiryCount]), now()->addSeconds(25), function () use ($thresholdPercent, $expiryCount): array {
            if ($this->angelOne->isRateLimited()) {
                return [
                    'status' => 'rate_limited',
                    'scanned' => 0,
                    'matches' => [],
                    'threshold_percent' => $thresholdPercent,
                    'sampled_at' => now()->toIso8601String(),
                    'rate_limited' => true,
                    'errors' => 0,
                ];
            }

            $now = CarbonImmutable::now(config('angelone.timezone'));
            $instruments = $this->angelOne->instruments();
            $fnoNames = [];
            $futuresByName = [];
            $spotsByName = [];

            foreach ($instruments as $instrument) {
                $name = strtoupper((string) ($instrument['name'] ?? ''));
                $exchange = (string) ($instrument['exch_seg'] ?? '');
                $token = (string) ($instrument['token'] ?? '');

                if ($exchange === 'NFO'
                    && ($instrument['instrumenttype'] ?? null) === 'FUTSTK'
                    && $name !== ''
                    && $token !== ''
                    && filled($instrument['expiry'] ?? null)) {
                    $expiryDate = $this->expiryDate((string) $instrument['expiry']);

                    if ($expiryDate !== null && $expiryDate->endOfDay()->greaterThanOrEqualTo($now)) {
                        $fnoNames[$name] = true;
                        $futuresByName[$name][] = [
                            'instrument' => $instrument,
                            'expiry' => $expiryDate,
                        ];
                    }
                }

                $symbol = (string) ($instrument['symbol'] ?? '');
                if ($exchange === 'NSE'
                    && $token !== ''
                    && str_ends_with($symbol, '-EQ')) {
                    $spotName = strtoupper(substr($symbol, 0, -3));
                    $spotsByName[$spotName] = $instrument;
                }
            }

            $spotContracts = [];
            $futuresContracts = [];

            foreach (array_keys($fnoNames) as $name) {
                if (! isset($spotsByName[$name])) {
                    continue;
                }

                usort($futuresByName[$name], static fn (array $left, array $right): int => $left['expiry']->getTimestamp() <=> $right['expiry']->getTimestamp());

                $uniqueExpiries = [];
                foreach ($futuresByName[$name] as $candidate) {
                    $expiryKey = $candidate['expiry']->toDateString();
                    if (! isset($uniqueExpiries[$expiryKey])) {
                        $uniqueExpiries[$expiryKey] = $candidate;
                    }
                }

                $selectedExpiries = array_slice(array_values($uniqueExpiries), 0, $expiryCount);
                if ($selectedExpiries !== []) {
                    $spotContracts[$name] = $spotsByName[$name];
                    foreach ($selectedExpiries as $candidate) {
                        $futuresContracts[] = [
                            'name' => $name,
                            'instrument' => $candidate['instrument'],
                            'expiry' => $candidate['expiry'],
                        ];
                    }
                }
            }

            $quotesByToken = [];
            $errors = 0;

            foreach (array_chunk(array_values($spotContracts), 50) as $batch) {
                foreach ($this->quotesByToken('NSE', array_map(static fn (array $instrument): string => (string) $instrument['token'], $batch)) as $token => $quote) {
                    $quotesByToken[$token] = $quote;
                }
            }

            foreach (array_chunk($futuresContracts, 50) as $batch) {
                foreach ($this->quotesByToken('NFO', array_map(static fn (array $contract): string => (string) $contract['instrument']['token'], $batch)) as $token => $quote) {
                    $quotesByToken[$token] = $quote;
                }
            }

            $matches = [];
            foreach ($futuresContracts as $contract) {
                $name = $contract['name'];
                $spot = $spotContracts[$name] ?? null;

                if ($spot === null) {
                    continue;
                }

                $spotToken = (string) $spot['token'];
                $futureToken = (string) $contract['instrument']['token'];
                $spotPrice = $this->quoteLtp($quotesByToken, $spotToken);
                $futurePrice = $this->quoteLtp($quotesByToken, $futureToken);

                if ($spotPrice === null || $futurePrice === null || $spotPrice <= 0) {
                    $errors++;

                    continue;
                }

                /** @var CarbonImmutable $expiry */
                $expiry = $contract['expiry'];
                $daysToExpiry = max(1, $now->diffInDays($expiry->setTime(15, 30), false));
                $absoluteBasis = round($futurePrice - $spotPrice, 2);
                $differencePercent = round((($futurePrice - $spotPrice) / $spotPrice) * 100, 2);
                $annualizedBasis = round((($futurePrice - $spotPrice) / $spotPrice) * (365 / $daysToExpiry) * 100, 2);

                if (abs($differencePercent) < $thresholdPercent) {
                    continue;
                }

                $suggestion = abs($differencePercent) >= $thresholdPercent
                    ? ($absoluteBasis >= 0 ? 'Review: buy spot, sell futures' : 'Review: buy futures, sell spot')
                    : 'Below selected difference';

                $matches[] = [
                    'symbol' => $name,
                    'spot_price' => round($spotPrice, 2),
                    'future_price' => round($futurePrice, 2),
                    'future_symbol' => (string) $contract['instrument']['symbol'],
                    'expiry' => $expiry->toDateString(),
                    'days_to_expiry' => $daysToExpiry,
                    'basis_inr' => $absoluteBasis,
                    'difference_pct' => $differencePercent,
                    'annualized_basis_pct' => $annualizedBasis,
                    'basis_type' => $absoluteBasis >= 0 ? 'premium' : 'discount',
                    'strategy' => $absoluteBasis >= 0 ? 'Buy spot / sell futures' : 'Buy futures / sell spot',
                    'suggestion' => $suggestion,
                    'lotsize' => (int) ($contract['instrument']['lotsize'] ?? 1),
                ];
            }

            usort($matches, static fn (array $left, array $right): int => abs((float) $right['annualized_basis_pct']) <=> abs((float) $left['annualized_basis_pct']));

            return [
                'status' => $this->angelOne->isRateLimited() ? 'rate_limited' : 'complete',
                'scanned' => count($spotContracts),
                'matches' => $matches,
                'threshold_percent' => $thresholdPercent,
                'sampled_at' => $now->toIso8601String(),
                'rate_limited' => $this->angelOne->isRateLimited(),
                'errors' => $errors,
            ];
        });
    }

    private function quotesByToken(string $exchange, array $tokens): array
    {
        $quotes = [];

        foreach (array_chunk(array_values(array_unique(array_filter($tokens))), 50) as $batch) {
            foreach ($this->angelOne->marketQuotes([$exchange => $batch])['fetched'] as $quote) {
                if (isset($quote['symbolToken'])) {
                    $quotes[(string) $quote['symbolToken']] = $quote;
                }
            }
        }

        return $quotes;
    }

    private function quoteLtp(array $quotesByToken, string $token): ?float
    {
        $ltp = $quotesByToken[$token]['ltp'] ?? null;

        return is_numeric($ltp) ? (float) $ltp : null;
    }

    private function expiryDate(string $expiry): ?CarbonImmutable
    {
        foreach (['dMY', 'Y-m-d'] as $format) {
            $date = CarbonImmutable::createFromFormat('!'.$format, strtoupper($expiry), config('angelone.timezone'));

            if ($date !== false) {
                return $date;
            }
        }

        return null;
    }
}
