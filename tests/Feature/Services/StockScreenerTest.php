<?php

namespace Tests\Feature\Services;

use App\Services\AngelOneClient;
use App\Services\HeikinAshiSupertrend;
use App\Services\StockScreener;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StockScreenerTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_filters_and_ranks_nse_equity_momentum_results(): void
    {
        config([
            'cache.default' => 'array',
            'angelone.atr_period' => 10,
            'angelone.supertrend_multiplier' => 3.0,
        ]);

        $client = $this->createMock(AngelOneClient::class);
        $client->method('isConfigured')->willReturn(true);
        $client->method('isRateLimited')->willReturn(false);
        $client->method('instruments')->willReturn([
            ['exch_seg' => 'NSE', 'instrumenttype' => 'EQ', 'symbol' => 'TEST-EQ', 'token' => '123'],
            ['exch_seg' => 'NSE', 'instrumenttype' => 'AMXIDX', 'symbol' => 'Nifty 50', 'token' => '999'],
        ]);
        $client->method('candles')->willReturn([
            ['2026-12-01T09:15:00+05:30', 100, 101, 99, 100, 1000],
            ['2026-12-01T09:20:00+05:30', 100, 102, 99, 101, 1100],
            ['2026-12-01T09:25:00+05:30', 101, 103, 100, 102, 1200],
            ['2026-12-01T09:30:00+05:30', 102, 104, 101, 103, 1300],
            ['2026-12-01T09:35:00+05:30', 103, 105, 102, 104, 1400],
            ['2026-12-01T09:40:00+05:30', 104, 106, 103, 105, 1500],
            ['2026-12-01T09:45:00+05:30', 105, 107, 104, 106, 1600],
            ['2026-12-01T09:50:00+05:30', 106, 108, 105, 107, 1700],
            ['2026-12-01T09:55:00+05:30', 107, 109, 106, 108, 1800],
            ['2026-12-01T10:00:00+05:30', 108, 110, 107, 109, 1900],
            ['2026-12-01T10:05:00+05:30', 109, 111, 108, 110, 2000],
            ['2026-12-01T10:10:00+05:30', 110, 113, 109, 112, 4000],
        ]);

        $result = (new StockScreener($client, new HeikinAshiSupertrend))->scan('5-minute', 100);

        $this->assertSame('complete', $result['status']);
        $this->assertSame(1, $result['scanned']);
        $this->assertSame('TEST', $result['matches'][0]['symbol']);
        $this->assertGreaterThan(0, $result['matches'][0]['momentum_pct']);
    }
}
