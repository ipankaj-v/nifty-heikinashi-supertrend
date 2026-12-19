<?php

namespace Tests\Feature;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterval;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\TestCase;

class MarketIntelligenceTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        Cache::store('file')->forget('angelone.instrument-master.v7');

        parent::tearDown();
    }

    public function test_it_returns_near_expiry_fno_movers_and_provider_pcr(): void
    {
        $this->configureAngelOne();
        Cache::flush();
        Http::fake(function (Request $request) {
            if (str_ends_with($request->url(), '/loginByPassword')) {
                return Http::response(['status' => true, 'data' => ['jwtToken' => 'market-jwt']]);
            }

            if (str_ends_with($request->url(), '/gainersLosers')) {
                return Http::response([
                    'status' => true,
                    'data' => [[
                        'tradingSymbol' => $request['datatype'] === 'PercPriceGainers' ? 'NIFTY26NOVFUT' : 'RELIANCE26NOVFUT',
                        'ltp' => 25000,
                        'netChange' => 125,
                        'percentChange' => $request['datatype'] === 'PercPriceGainers' ? 0.5 : -0.5,
                        'opnInterest' => 10000,
                        'netChangeOpnInterest' => 500,
                    ]],
                ]);
            }

            if (str_ends_with($request->url(), '/putCallRatio')) {
                return Http::response([
                    'status' => true,
                    'data' => [['tradingSymbol' => 'NIFTY', 'pcr' => 1.15]],
                ]);
            }

            return Http::response([], 404);
        });

        $response = $this->getJson('/dashboard/market-intelligence');

        $response->assertOk()
            ->assertJsonPath('gainers.0.symbol', 'NIFTY26NOVFUT')
            ->assertJsonPath('gainers.0.change_pct', 0.5)
            ->assertJsonPath('gainers.0.change_oi', 500)
            ->assertJsonPath('losers.0.symbol', 'RELIANCE26NOVFUT')
            ->assertJsonPath('pcr.0.underlying', 'NIFTY')
            ->assertJsonPath('pcr.0.pcr', 1.15);

        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/gainersLosers')
            && $request['datatype'] === 'PercPriceGainers'
            && $request['expirytype'] === 'NEAR');
        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/putCallRatio')
            && $request->method() === 'GET');
    }

    public function test_it_lists_nifty_and_fno_stock_expiries_from_the_instrument_master(): void
    {
        CarbonImmutable::setTestNow('2026-11-17 12:00:00+05:30');
        Cache::flush();
        Cache::store('file')->forget('angelone.instrument-master.v7');
        $stockExpiry = '26NOV2026';
        Http::fake([
            config('angelone.instrument_master_url') => Http::response([
                $this->optionInstrument('NIFTY', 'OPTIDX', '26NOV2026', 'NIFTY26NOV2620000CE', '401', 2000000),
                $this->optionInstrument('NIFTY', 'OPTIDX', '03DEC2026', 'NIFTY03DEC2620000CE', '402', 2000000),
                $this->optionInstrument('RELIANCE', 'OPTSTK', $stockExpiry, 'RELIANCE26NOV262900CE', '501', 290000),
                [
                    'name' => 'RELIANCE',
                    'exch_seg' => 'NSE',
                    'instrumenttype' => 'EQ',
                    'symbol' => 'RELIANCE-EQ',
                    'token' => '2885',
                ],
            ]),
        ]);

        $response = $this->getJson('/dashboard/option-chain/options?underlying=RELIANCE');

        $response->assertOk()
            ->assertJsonPath('underlyings.0', 'NIFTY');
        $this->assertContains('RELIANCE', $response->json('underlyings'));
        $this->assertSame([$stockExpiry], $response->json('expiries'));
    }

    public function test_it_calculates_visible_chain_pcr_and_change_in_oi_from_the_previous_close(): void
    {
        CarbonImmutable::setTestNow('2026-11-17 12:00:00+05:30');
        $this->configureAngelOne();
        config(['cache.default' => 'array', 'angelone.timezone' => 'Asia/Kolkata']);
        Cache::flush();
        Cache::store('file')->forget('angelone.instrument-master.v7');
        Sleep::fake();

        $expiry = '26NOV2026';
        $contracts = [];
        $contractTokens = [];
        $token = 401;

        foreach (range(18700, 21300, 100) as $strike) {
            foreach (['CE', 'PE'] as $optionType) {
                $symbol = "NIFTY26NOV26{$strike}{$optionType}";
                $contracts[] = $this->optionInstrument(
                    'NIFTY',
                    'OPTIDX',
                    $expiry,
                    $symbol,
                    (string) $token,
                    $strike * 100,
                );
                $contractTokens[(string) $token] = $optionType;
                $token++;
            }
        }

        $missingBaseline = true;
        $missingCurrentOi = true;
        $intradayOiDelta = 0;
        Http::fake(function (Request $request) use ($contracts, $contractTokens, &$missingBaseline, &$missingCurrentOi, &$intradayOiDelta) {
            if (str_ends_with($request->url(), '/loginByPassword')) {
                return Http::response(['status' => true, 'data' => ['jwtToken' => 'market-jwt']]);
            }

            if ($request->url() === config('angelone.instrument_master_url')) {
                return Http::response(array_merge($contracts, [[
                    'name' => 'NIFTY',
                    'exch_seg' => 'NSE',
                    'instrumenttype' => 'AMXIDX',
                    'symbol' => 'Nifty 50',
                    'token' => '301',
                ]]));
            }

            if (str_ends_with($request->url(), '/market/v1/quote/')) {
                $quotes = [];

                foreach ($request['exchangeTokens'] as $exchange => $tokens) {
                    foreach ($tokens as $quoteToken) {
                        if ($exchange === 'NFO' && (string) $quoteToken === '417' && $missingCurrentOi) {
                            continue;
                        }

                        $quotes[] = [
                            'exchange' => $exchange,
                            'symbolToken' => (string) $quoteToken,
                            'ltp' => (string) $quoteToken === '301' ? 20000 : 100,
                            'netChange' => (string) $quoteToken === '301' ? 50 : 0,
                            'opnInterest' => isset($contractTokens[(string) $quoteToken])
                                ? ($contractTokens[(string) $quoteToken] === 'CE' ? 120 : 150) + $intradayOiDelta
                                : 0,
                        ];
                    }
                }

                return Http::response([
                    'status' => true,
                    'data' => ['fetched' => $quotes, 'unfetched' => []],
                ]);
            }

            if (str_ends_with($request->url(), '/getOIData')) {
                if ($request['symboltoken'] === '417' && $missingBaseline) {
                    return Http::response(['status' => true, 'data' => []]);
                }

                return Http::response([
                    'status' => true,
                    'data' => [['time' => '2026-11-16T15:29:00+05:30', 'oi' => 100]],
                ]);
            }

            return Http::response([], 404);
        });

        $response = $this->getJson("/dashboard/option-chain?underlying=NIFTY&expiry={$expiry}");

        $response->assertOk()
            ->assertJsonPath('underlying', 'NIFTY')
            ->assertJsonPath('expiry', $expiry)
            ->assertJsonPath('requested_strike_count', 11)
            ->assertJsonPath('spot', 20000)
            ->assertJsonPath('pcr_visible_strikes', 1.375)
            ->assertJsonPath('rows.0.ce.change_oi', null)
            ->assertJsonPath('rows.1.ce.change_oi', 20)
            ->assertJsonPath('rows.1.pe.change_oi', 50)
            ->assertJsonPath('calls_change_oi_visible_strikes', null)
            ->assertJsonPath('oi_change_coverage.calls', 10)
            ->assertJsonPath('oi_change_coverage.call_contracts', 11)
            ->assertJsonPath('oi_quote_coverage.available_contracts', 53)
            ->assertJsonPath('oi_quote_coverage.total_contracts', 54)
            ->assertJsonPath('support_level', null)
            ->assertJsonPath('max_pain_strike', null)
            ->assertJsonPath('market_bias', 'insufficient_data')
            ->assertJsonPath('market_condition.decision', 'no_trade')
            ->assertJsonPath('market_condition.status', 'unavailable');
        $this->assertSame(11, count($response->json('rows')));

        $this->getJson("/dashboard/option-chain?underlying=NIFTY&expiry={$expiry}&strike_count=5")
            ->assertOk()
            ->assertJsonPath('requested_strike_count', 5)
            ->assertJsonPath('strike_window', 5)
            ->assertJsonPath('spot_change', 50)
            ->assertJsonPath('calls_change_oi_visible_strikes', 100)
            ->assertJsonPath('puts_change_oi_visible_strikes', 250)
            ->assertJsonPath('change_oi_pcr', 2.5)
            ->assertJsonPath('oi_change_movers.calls.addition.strike', 20000)
            ->assertJsonPath('oi_change_movers.calls.unwinding', null)
            ->assertJsonPath('rows.0.ce.intraday_change_oi', null)
            ->assertJsonPath('market_bias', 'bullish_tilt');

        $missingCurrentOi = false;
        $intradayOiDelta = 10;
        CarbonImmutable::setTestNow('2026-11-17 12:00:31+05:30');

        $this->getJson("/dashboard/option-chain?underlying=NIFTY&expiry={$expiry}&strike_count=5")
            ->assertOk()
            ->assertJsonPath('rows.0.ce.intraday_change_oi', 10)
            ->assertJsonPath('rows.0.pe.intraday_change_oi', 10)
            ->assertJsonPath('oi_quote_coverage.available_contracts', 54)
            ->assertJsonPath('support_level.strike', 20000)
            ->assertJsonPath('resistance_level.strike', 20000)
            ->assertJsonPath('max_pain_strike', 20100);

        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/getOIData')
            && $request['exchange'] === 'NFO'
            && $request['interval'] === 'ONE_MINUTE'
            && $request['fromdate'] === '2026-11-16 15:25'
            && $request['todate'] === '2026-11-16 15:30');
        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/market/v1/quote/')
            && count($request['exchangeTokens']['NFO'] ?? []) === 50);
        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/market/v1/quote/')
            && count($request['exchangeTokens']['NFO'] ?? []) === 4);
        Sleep::assertSlept(
            fn (CarbonInterval $duration): bool => $duration->total('milliseconds') === 400.0,
            times: 20,
        );
    }

    public function test_it_rejects_malformed_option_expiries_before_fetching_market_data(): void
    {
        $this->getJson('/dashboard/option-chain?underlying=NIFTY&expiry=invalid')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['expiry']);

        $this->getJson('/dashboard/option-chain?underlying=NIFTY&expiry=26NOV2026&strike_count=12')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['strike_count']);
    }

    public function test_it_uses_nearest_futures_candles_and_excludes_the_incomplete_five_minute_bar(): void
    {
        CarbonImmutable::setTestNow('2026-11-17 12:00:10+05:30');
        config(['angelone.timezone' => 'Asia/Kolkata']);
        $this->configureAngelOne();
        Cache::flush();
        Cache::store('file')->forget('angelone.instrument-master.v7');
        Sleep::fake();

        $contracts = [];
        $token = 401;

        foreach ([19900, 20000, 20100] as $strike) {
            foreach (['CE', 'PE'] as $optionType) {
                $contracts[] = $this->optionInstrument(
                    'NIFTY',
                    'OPTIDX',
                    '26NOV2026',
                    "NIFTY26NOV26{$strike}{$optionType}",
                    (string) $token++,
                    $strike * 100,
                );
            }
        }

        $instruments = array_merge($contracts, [
            $this->optionInstrument('NIFTY', 'FUTIDX', '26NOV2026', 'NIFTY26NOVFUT', '900', 0),
            $this->optionInstrument('NIFTY', 'FUTIDX', '31DEC2026', 'NIFTY31DECFUT', '901', 0),
            [
                'name' => 'NIFTY',
                'exch_seg' => 'NSE',
                'instrumenttype' => 'AMXIDX',
                'symbol' => 'Nifty 50',
                'token' => '301',
            ],
        ]);
        $candles = [
            ['2026-11-12T11:55:00+05:30', 19900, 19910, 19890, 19905, 100],
            ['2026-11-13T11:55:00+05:30', 19900, 19910, 19890, 19905, 110],
            ['2026-11-16T11:55:00+05:30', 19900, 19910, 19890, 19905, 120],
            ['2026-11-17T11:45:00+05:30', 19990, 20000, 19980, 19995, 100],
            ['2026-11-17T11:50:00+05:30', 19995, 20015, 19990, 20005, 110],
            ['2026-11-17T11:55:00+05:30', 20005, 20040, 20000, 20030, 240],
            ['2026-11-17T12:00:00+05:30', 20030, 20050, 20020, 20040, 999],
        ];

        Http::fake(function (Request $request) use ($instruments, $candles) {
            if (str_ends_with($request->url(), '/loginByPassword')) {
                return Http::response(['status' => true, 'data' => ['jwtToken' => 'market-jwt']]);
            }

            if ($request->url() === config('angelone.instrument_master_url')) {
                return Http::response($instruments);
            }

            if (str_ends_with($request->url(), '/market/v1/quote/')) {
                $quotes = [];

                foreach ($request['exchangeTokens'] as $exchange => $tokens) {
                    foreach ($tokens as $quoteToken) {
                        $quotes[] = [
                            'exchange' => $exchange,
                            'symbolToken' => (string) $quoteToken,
                            'ltp' => match ((string) $quoteToken) {
                                '301' => 20000,
                                '900' => 20030,
                                default => 100,
                            },
                            'netChange' => 10,
                            'opnInterest' => (string) $quoteToken === '900' ? 2500 : 100,
                            'tradeVolume' => 1000,
                        ];
                    }
                }

                return Http::response([
                    'status' => true,
                    'data' => ['fetched' => $quotes, 'unfetched' => []],
                ]);
            }

            if (str_ends_with($request->url(), '/getOIData')) {
                return Http::response([
                    'status' => true,
                    'data' => [['time' => '2026-11-16T15:29:00+05:30', 'oi' => 100]],
                ]);
            }

            if (str_ends_with($request->url(), '/getCandleData')) {
                return Http::response(['status' => true, 'data' => $candles]);
            }

            return Http::response([], 404);
        });

        $response = $this->getJson('/dashboard/option-chain?underlying=NIFTY&expiry=26NOV2026&strike_count=5');

        $response->assertOk()
            ->assertJsonPath('market_condition.status', 'ready')
            ->assertJsonPath('market_condition.underlying_close', 20030)
            ->assertJsonPath('market_condition.rvol_sessions', 3);
        $this->assertEqualsWithDelta(240 / 110, $response->json('market_condition.rvol'), 0.001);
        $this->assertDatabaseHas('option_chain_snapshots', [
            'underlying_close' => 20030,
            'underlying_volume' => 240,
            'underlying_rvol_sessions' => 3,
            'futures_oi' => 2500,
        ]);
        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/getCandleData')
            && $request['exchange'] === 'NFO'
            && $request['symboltoken'] === '900'
            && $request['interval'] === 'FIVE_MINUTE');
    }

    /**
     * @return array<string, string|int>
     */
    private function optionInstrument(
        string $underlying,
        string $type,
        string $expiry,
        string $symbol,
        string $token,
        int $strike,
    ): array {
        return [
            'name' => $underlying,
            'exch_seg' => 'NFO',
            'instrumenttype' => $type,
            'expiry' => $expiry,
            'symbol' => $symbol,
            'token' => $token,
            'strike' => $strike,
        ];
    }

    private function configureAngelOne(): void
    {
        config([
            'app.key' => str_repeat('a', 32),
            'angelone.api_key' => 'test-api-key',
            'angelone.client_code' => 'test-client',
            'angelone.pin' => '1234',
            'angelone.totp_secret' => 'JBSWY3DPEHPK3PXP',
            'angelone.client_local_ip' => '192.168.1.2',
            'angelone.client_public_ip' => '203.0.113.10',
            'angelone.mac_address' => '01:23:45:67:89:ab',
        ]);
    }
}
