<?php

namespace Tests\Feature\Services;

use App\Services\AngelOneClient;
use App\Services\FnoArbitrageScanner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FnoArbitrageScannerTest extends TestCase
{
    use RefreshDatabase;

    public function test_returns_next_two_expiry_cash_futures_basis_results(): void
    {
        config([
            'cache.default' => 'array',
            'angelone.timezone' => 'Asia/Kolkata',
        ]);
        $this->travelTo('2026-12-24 12:00:00');

        $client = $this->createMock(AngelOneClient::class);
        $client->method('isConfigured')->willReturn(true);
        $client->method('isRateLimited')->willReturn(false);
        $client->method('instruments')->willReturn([
            ['exch_seg' => 'NSE', 'instrumenttype' => 'EQ', 'symbol' => 'TEST-EQ', 'name' => 'TEST', 'token' => '101'],
            ['exch_seg' => 'NFO', 'instrumenttype' => 'FUTSTK', 'symbol' => 'TEST24DEC2026FUT', 'name' => 'TEST', 'expiry' => '24DEC2026', 'token' => '201', 'lotsize' => '100'],
            ['exch_seg' => 'NFO', 'instrumenttype' => 'FUTSTK', 'symbol' => 'TEST28JAN2027FUT', 'name' => 'TEST', 'expiry' => '28JAN2027', 'token' => '202', 'lotsize' => '100'],
        ]);
        $client->method('marketQuotes')->willReturnCallback(static function (array $exchangeTokens): array {
            if (isset($exchangeTokens['NSE'])) {
                return ['fetched' => [['symbolToken' => '101', 'ltp' => 100]], 'unfetched' => []];
            }

            $fetched = [];
            foreach ($exchangeTokens['NFO'] as $token) {
                $fetched[] = ['symbolToken' => $token, 'ltp' => $token === '201' ? 105 : 108];
            }

            return ['fetched' => $fetched, 'unfetched' => []];
        });

        $result = (new FnoArbitrageScanner($client))->scan(1, 2);

        $this->assertSame('complete', $result['status']);
        $this->assertSame(1, $result['scanned']);
        $this->assertCount(2, $result['matches']);
        $this->assertSame('TEST', $result['matches'][0]['symbol']);
        $this->assertSame(100.0, $result['matches'][0]['spot_price']);
        $this->assertSame('premium', $result['matches'][0]['basis_type']);
        $this->assertSame('Buy spot / sell futures', $result['matches'][0]['strategy']);
        $this->assertGreaterThan(0, $result['matches'][0]['difference_pct']);
        $this->assertStringContainsString('buy spot', strtolower($result['matches'][0]['suggestion']));
        $this->assertGreaterThan(1, $result['matches'][0]['annualized_basis_pct']);
    }
}
