<?php

namespace Tests\Feature;

use App\Models\OptionChainSnapshot;
use App\Services\OptionChainAnalyticsService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OptionChainSnapshotTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Cache::store('file')->forget('angelone.instrument-master.v5');

        parent::tearDown();
    }

    public function test_it_records_five_minute_samples_and_classifies_option_buildup(): void
    {
        config(['angelone.timezone' => 'Asia/Kolkata']);
        $this->travelTo('2026-11-17 09:30:10 Asia/Kolkata');
        $analytics = app(OptionChainAnalyticsService::class);
        $first = $analytics->recordAndAnalyze(
            'NIFTY',
            '26NOV2026',
            20000,
            $this->contracts(100, 100, 100, 100),
            ['strike' => 19900, 'oi' => 500],
            ['strike' => 20100, 'oi' => 500],
        );

        $this->assertSame('insufficient_data', $first['market_bias']);
        $this->assertNotNull($first['implied_volatility']['average_atm_percent']);

        $this->travel(5)->minutes();
        $second = $analytics->recordAndAnalyze(
            'NIFTY',
            '26NOV2026',
            20101,
            $this->contracts(110, 110, 110, 90),
            ['strike' => 20000, 'oi' => 550],
            ['strike' => 20200, 'oi' => 600],
        );

        $this->assertSame(10.0, $second['five_minute_change_oi']['calls']);
        $this->assertSame(10.0, $second['five_minute_change_oi']['puts']);
        $this->assertSame('long_buildup', $second['contracts']['NIFTY26NOV2620000CE']['buildup']);
        $this->assertSame('short_buildup', $second['contracts']['NIFTY26NOV2620000PE']['buildup']);
        $this->assertSame('bullish', $second['market_bias']);
        $this->assertSame('unconfirmed', $second['breakout_confirmation']['status']);
        $this->assertSame('no_trade', $second['market_condition']['decision']);
        $this->assertSame(100.0, $second['support_resistance_shift']['support']);

        $this->travel(20)->seconds();
        $analytics->recordAndAnalyze(
            'NIFTY',
            '26NOV2026',
            20102,
            $this->contracts(112, 111, 112, 89),
            ['strike' => 20000, 'oi' => 560],
            ['strike' => 20200, 'oi' => 610],
        );

        $this->assertDatabaseCount('option_chain_snapshots', 2);
    }

    public function test_it_confirms_a_strong_bullish_breakout_only_with_completed_price_volume_vwap_and_option_evidence(): void
    {
        config(['angelone.timezone' => 'Asia/Kolkata']);
        $this->travelTo('2026-11-17 09:25:10 Asia/Kolkata');
        $analytics = app(OptionChainAnalyticsService::class);
        $analytics->recordAndAnalyze(
            'NIFTY',
            '26NOV2026',
            20000,
            $this->contracts(100, 100, 100, 100),
            ['strike' => 19900, 'oi' => 500],
            ['strike' => 20100, 'oi' => 500],
            $this->underlyingMarketData([
                $this->candle('09:20', 20000, 20020, 19990, 20000, 100),
            ], 19990, null, 0),
            2000,
        );

        $this->travelTo('2026-11-17 09:30:10 Asia/Kolkata');
        $result = $analytics->recordAndAnalyze(
            'NIFTY',
            '26NOV2026',
            20105,
            $this->contracts(90, 110, 110, 90, 1100, 1300),
            ['strike' => 20000, 'oi' => 600],
            ['strike' => 20100, 'oi' => 700],
            $this->underlyingMarketData([
                $this->candle('09:15', 20020, 20050, 20010, 20040, 100),
                $this->candle('09:20', 20040, 20080, 20030, 20070, 120),
                $this->candle('09:25', 20070, 20120, 20060, 20105, 180),
            ], 20050, 1.8, 3, 20105),
            2100,
        );

        $this->assertSame('long_buildup', $result['market_condition']['futures_buildup']);
        $this->assertSame('confirmed_upside', $result['breakout_confirmation']['status']);
        $this->assertSame('strong_bullish', $result['market_condition']['decision']);
        $this->assertSame(1.0, $result['volume_analysis']['volume_pcr']);
        $this->assertSame(0.0, $result['volume_analysis']['volume_imbalance']);
        $this->assertDatabaseHas('option_chain_snapshots', [
            'market_decision' => 'strong_bullish',
            'breakout_status' => 'confirmed_upside',
            'underlying_rvol_sessions' => 3,
        ]);
    }

    public function test_it_marks_a_weak_failed_upside_breakout_as_no_trade(): void
    {
        config(['angelone.timezone' => 'Asia/Kolkata']);
        $this->travelTo('2026-11-17 09:25:10 Asia/Kolkata');
        $analytics = app(OptionChainAnalyticsService::class);
        $analytics->recordAndAnalyze(
            'NIFTY',
            '26NOV2026',
            20110,
            $this->contracts(100, 100, 100, 100),
            ['strike' => 19900, 'oi' => 500],
            ['strike' => 20100, 'oi' => 500],
            $this->underlyingMarketData([
                $this->candle('09:20', 20100, 20120, 20090, 20110, 100),
            ], 20080, null, 0),
            2000,
        );

        $this->travelTo('2026-11-17 09:30:10 Asia/Kolkata');
        $result = $analytics->recordAndAnalyze(
            'NIFTY',
            '26NOV2026',
            20090,
            $this->contracts(110, 90, 100, 100, 1100, 1300),
            ['strike' => 19900, 'oi' => 500],
            ['strike' => 20100, 'oi' => 600],
            $this->underlyingMarketData([
                $this->candle('09:15', 20090, 20115, 20080, 20105, 100),
                $this->candle('09:20', 20105, 20120, 20090, 20110, 110),
                $this->candle('09:25', 20110, 20115, 20080, 20090, 80),
            ], 20080, 0.9, 3, 20090),
            2100,
        );

        $this->assertTrue($result['market_condition']['false_breakout']);
        $this->assertSame('false_upside', $result['breakout_confirmation']['status']);
        $this->assertSame('no_trade', $result['market_condition']['decision']);
    }

    public function test_it_confirms_a_strong_bearish_breakdown_with_put_long_unwinding_and_call_writing(): void
    {
        config(['angelone.timezone' => 'Asia/Kolkata']);
        $this->travelTo('2026-11-17 09:25:10 Asia/Kolkata');
        $analytics = app(OptionChainAnalyticsService::class);
        $analytics->recordAndAnalyze(
            'NIFTY',
            '26NOV2026',
            20120,
            $this->contracts(100, 100, 100, 100),
            ['strike' => 20100, 'oi' => 500],
            ['strike' => 20200, 'oi' => 500],
            $this->underlyingMarketData([
                $this->candle('09:20', 20130, 20160, 20120, 20140, 100),
            ], 20130, null, 0),
            2000,
        );

        $this->travelTo('2026-11-17 09:30:10 Asia/Kolkata');
        $result = $analytics->recordAndAnalyze(
            'NIFTY',
            '26NOV2026',
            20090,
            $this->contracts(110, 90, 90, 90, 1100, 1300),
            ['strike' => 20100, 'oi' => 600],
            ['strike' => 20200, 'oi' => 600],
            $this->underlyingMarketData([
                $this->candle('09:15', 20150, 20160, 20130, 20150, 100),
                $this->candle('09:20', 20130, 20140, 20100, 20105, 120),
                $this->candle('09:25', 20105, 20110, 20080, 20090, 180),
            ], 20110, 1.8, 3, 20090),
            1900,
        );

        $this->assertSame('long_unwinding', $result['market_condition']['futures_buildup']);
        $this->assertSame('confirmed_downside', $result['breakout_confirmation']['status']);
        $this->assertSame('strong_bearish', $result['market_condition']['decision']);
    }

    public function test_it_evaluates_only_saved_directional_signals_with_a_later_spot_sample(): void
    {
        config(['angelone.timezone' => 'Asia/Kolkata']);
        $this->travelTo('2026-11-17 09:30:10 Asia/Kolkata');
        $analytics = app(OptionChainAnalyticsService::class);
        $analytics->recordAndAnalyze(
            'NIFTY',
            '26NOV2026',
            20000,
            $this->contracts(100, 100, 100, 100),
            ['strike' => 19900, 'oi' => 500],
            ['strike' => 20100, 'oi' => 500],
        );

        $this->travel(5)->minutes();
        $analytics->recordAndAnalyze(
            'NIFTY',
            '26NOV2026',
            20000,
            $this->contracts(110, 110, 110, 90),
            ['strike' => 19900, 'oi' => 500],
            ['strike' => 20100, 'oi' => 500],
        );

        $this->travel(15)->minutes();
        $analytics->recordAndAnalyze(
            'NIFTY',
            '26NOV2026',
            20020,
            $this->contracts(120, 120, 120, 80),
            ['strike' => 19900, 'oi' => 500],
            ['strike' => 20100, 'oi' => 500],
        );

        $result = $analytics->backtest('NIFTY', '26NOV2026', 7, 15);

        $this->assertSame(2, $result['signals']);
        $this->assertSame(1, $result['evaluated']);
        $this->assertSame(1, $result['skipped']);
        $this->assertSame(1, $result['correct']);
        $this->assertSame(100, $result['accuracy_percent']);
        $this->assertSame(1, $result['outcomes']['up']);
        $this->assertSame(0, $result['outcomes']['down']);
        $this->assertSame(0, $result['outcomes']['flat']);
    }

    public function test_it_classifies_all_four_open_interest_and_premium_combinations(): void
    {
        config(['angelone.timezone' => 'Asia/Kolkata']);
        $this->travelTo('2026-11-17 09:30:10 Asia/Kolkata');
        $analytics = app(OptionChainAnalyticsService::class);
        $cases = [
            'long_buildup' => [110, 110],
            'short_buildup' => [110, 90],
            'short_covering' => [90, 110],
            'long_unwinding' => [90, 90],
        ];
        $previousContracts = [];
        $currentContracts = [];

        foreach ($cases as $classification => [$oi, $premium]) {
            $strike = (float) (20000 + count($previousContracts) * 100);
            $symbol = 'NIFTY26NOV26'.(int) $strike.'CE';
            $previousContracts[] = [
                'symbol' => $symbol,
                'strike' => $strike,
                'side' => 'ce',
                'oi' => 100,
                'ltp' => 100,
                'volume' => 1000,
                'iv' => null,
            ];
            $currentContracts[] = [
                'symbol' => $symbol,
                'strike' => $strike,
                'side' => 'ce',
                'oi' => $oi,
                'ltp' => $premium,
                'volume' => 1100,
                'iv' => null,
            ];
        }

        $analytics->recordAndAnalyze('NIFTY', '26NOV2026', 20000, $previousContracts, null, null);
        $this->travel(5)->minutes();
        $result = $analytics->recordAndAnalyze('NIFTY', '26NOV2026', 20000, $currentContracts, null, null);

        foreach (array_keys($cases) as $index => $classification) {
            $symbol = 'NIFTY26NOV26'.(20000 + $index * 100).'CE';
            $this->assertSame($classification, $result['contracts'][$symbol]['buildup']);
            $this->assertSame(1, $result['option_buildup']['calls'][$classification]);
        }
    }

    public function test_it_does_not_store_or_interpret_quotes_outside_the_nse_session(): void
    {
        config(['angelone.timezone' => 'Asia/Kolkata']);
        $this->travelTo('2026-11-17 08:00:00 Asia/Kolkata');

        $result = app(OptionChainAnalyticsService::class)->recordAndAnalyze(
            'NIFTY',
            '26NOV2026',
            20000,
            $this->contracts(100, 100, 100, 100),
            ['strike' => 19900, 'oi' => 500],
            ['strike' => 20100, 'oi' => 500],
        );

        $this->assertSame('insufficient_data', $result['market_bias']);
        $this->assertDatabaseCount('option_chain_snapshots', 0);
    }

    public function test_it_does_not_store_option_snapshots_on_a_configured_nse_holiday(): void
    {
        config(['angelone.timezone' => 'Asia/Kolkata']);
        $this->travelTo('2026-11-24 10:00:00 Asia/Kolkata');

        app(OptionChainAnalyticsService::class)->recordAndAnalyze(
            'NIFTY',
            '26NOV2026',
            20000,
            $this->contracts(100, 100, 100, 100),
            ['strike' => 19900, 'oi' => 500],
            ['strike' => 20100, 'oi' => 500],
        );

        $this->assertDatabaseCount('option_chain_snapshots', 0);
    }

    public function test_history_and_backtest_reject_unsupported_periods_and_horizons(): void
    {
        $this->getJson('/dashboard/option-chain/history?underlying=NIFTY&expiry=26NOV2026&days=5')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['days']);

        $this->getJson('/dashboard/option-chain/backtest?underlying=NIFTY&expiry=26NOV2026&days=7&horizon_minutes=10')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['horizon_minutes']);
    }

    public function test_history_and_backtest_endpoints_return_saved_snapshots_for_a_listed_expiry(): void
    {
        config(['angelone.timezone' => 'Asia/Kolkata']);
        $this->travelTo('2026-11-17 10:00:00 Asia/Kolkata');
        Cache::store('file')->forget('angelone.instrument-master.v5');
        Http::preventStrayRequests();
        Http::fake([
            config('angelone.instrument_master_url') => Http::response([
                [
                    'name' => 'NIFTY',
                    'exch_seg' => 'NFO',
                    'instrumenttype' => 'OPTIDX',
                    'expiry' => '26NOV2026',
                    'symbol' => 'NIFTY26NOV2620000CE',
                    'token' => '401',
                    'strike' => 2000000,
                ],
                [
                    'name' => 'NIFTY',
                    'exch_seg' => 'NSE',
                    'instrumenttype' => 'AMXIDX',
                    'symbol' => 'Nifty 50',
                    'token' => '301',
                ],
            ]),
        ]);
        OptionChainSnapshot::query()->create($this->snapshot('2026-11-17 04:30:00', 20000, 'bullish'));
        OptionChainSnapshot::query()->create($this->snapshot('2026-11-17 04:35:00', 20020, 'neutral'));

        $this->getJson('/dashboard/option-chain/history?underlying=NIFTY&expiry=26NOV2026')
            ->assertOk()
            ->assertJsonPath('snapshots.0.spot', 20000)
            ->assertJsonPath('snapshots.1.spot', 20020);

        $this->getJson('/dashboard/option-chain/backtest?underlying=NIFTY&expiry=26NOV2026&days=1&horizon_minutes=5')
            ->assertOk()
            ->assertJsonPath('signals', 1)
            ->assertJsonPath('evaluated', 1)
            ->assertJsonPath('correct', 1)
            ->assertJsonPath('accuracy_percent', 100);
    }

    /**
     * @return list<array{symbol: string, strike: float, side: string, oi: float, ltp: float, volume: float, iv: null}>
     */
    private function contracts(
        float $callOi,
        float $callPremium,
        float $putOi,
        float $putPremium,
        float $callVolume = 1000,
        float $putVolume = 1200,
    ): array {
        return [
            [
                'symbol' => 'NIFTY26NOV2620000CE',
                'strike' => 20000,
                'side' => 'ce',
                'oi' => $callOi,
                'ltp' => $callPremium,
                'volume' => $callVolume,
                'iv' => null,
            ],
            [
                'symbol' => 'NIFTY26NOV2620000PE',
                'strike' => 20000,
                'side' => 'pe',
                'oi' => $putOi,
                'ltp' => $putPremium,
                'volume' => $putVolume,
                'iv' => null,
            ],
        ];
    }

    /**
     * @param  list<array<string, string|int|float>>  $candles
     * @return array<string, mixed>
     */
    private function underlyingMarketData(
        array $candles,
        ?float $vwap,
        ?float $rvol,
        int $sessions,
        ?float $futuresLtp = null,
    ): array {
        return [
            'status' => 'ready',
            'message' => null,
            'candles' => $candles,
            'current_candle' => $candles[array_key_last($candles)],
            'vwap' => $vwap,
            'rvol' => $rvol,
            'rvol_sessions' => $sessions,
            'futures_oi' => null,
            'futures_ltp' => $futuresLtp,
        ];
    }

    /**
     * @return array{time: string, open: float, high: float, low: float, close: float, volume: float}
     */
    private function candle(
        string $time,
        float $open,
        float $high,
        float $low,
        float $close,
        float $volume,
    ): array {
        return [
            'time' => "2026-11-17T{$time}:00+05:30",
            'open' => $open,
            'high' => $high,
            'low' => $low,
            'close' => $close,
            'volume' => $volume,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(string $sampledAt, float $spot, string $marketBias): array
    {
        $sampleTime = CarbonImmutable::parse($sampledAt, 'UTC');

        return [
            'underlying' => 'NIFTY',
            'expiry' => '26NOV2026',
            'sample_slot' => $sampleTime->toDateTimeString(),
            'sampled_at' => $sampleTime->toDateTimeString(),
            'spot' => $spot,
            'call_oi' => 1000,
            'put_oi' => 1200,
            'pcr' => 1.2,
            'call_volume' => 100,
            'put_volume' => 110,
            'average_atm_iv' => 20,
            'support_strike' => 19900,
            'resistance_strike' => 20100,
            'oi_contracts_available' => 2,
            'oi_contracts_total' => 2,
            'market_bias' => $marketBias,
            'market_state' => $marketBias === 'bullish' ? 'bullish_tilt' : 'mixed',
            'contracts' => [],
        ];
    }
}
