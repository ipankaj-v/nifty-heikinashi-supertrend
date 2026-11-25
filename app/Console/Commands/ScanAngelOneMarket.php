<?php

namespace App\Console\Commands;

use App\Services\PaperTradingScanner;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('angelone:scan')]
#[Description('Scan closed candles; use the stream worker for live entry and exit triggers')]
class ScanAngelOneMarket extends Command
{
    public function handle(PaperTradingScanner $scanner): int
    {
        $result = $scanner->scan();

        $this->info('Scan result: '.($result['status'] ?? 'unknown'));

        if (in_array($result['status'] ?? null, ['pending_entry', 'pending_reversal'], true)) {
            $this->info('A closed Supertrend flip is ready; use php artisan angelone:stream to enter or reverse on the next NIFTY tick.');
        }

        return self::SUCCESS;
    }
}
