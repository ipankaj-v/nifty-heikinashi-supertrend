<?php

namespace Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RsiBacktestTest extends TestCase
{
    protected function tearDown(): void
    {
        Cache::store('file')->forget('angelone.instrument-master.v7');

        parent::tearDown();
    }

    public function test_dashboard_renders_rsi_tab_and_every_requested_timeframe_group(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('RSI backtest')
            ->assertSee('NIFTY')
            ->assertSee('1 minute')
            ->assertSee('45 minutes')
            ->assertSee('all above 60')
            ->assertSee('below 40')
            ->assertSee('Entry date')
            ->assertSee('Entry time')
            ->assertSee('Exit date')
            ->assertSee('Exit time')
            ->assertSee('4 hours')
            ->assertSee('5 days')
            ->assertSee('3 weeks')
            ->assertSee('10 months');
    }

    public function test_lists_all_spot_indices_and_fno_stocks_but_excludes_cash_only_stocks(): void
    {
        Cache::flush();
        Cache::store('file')->forget('angelone.instrument-master.v7');
        $this->fakeAngelOne([]);

        $response = $this->getJson('/dashboard/rsi/instruments');

        $response->assertOk()
            ->assertJsonCount(5, 'instruments')
            ->assertJsonPath('instruments.0.symbol', 'NIFTY')
            ->assertJsonPath('instruments.1.symbol', 'BANKNIFTY')
            ->assertJsonPath('instruments.2.symbol', 'SENSEX')
            ->assertJsonFragment(['id' => 'index:NSE:301', 'symbol' => 'NIFTY'])
            ->assertJsonFragment(['id' => 'index:NSE:303', 'symbol' => 'BANKNIFTY'])
            ->assertJsonFragment(['id' => 'index:BSE:302', 'symbol' => 'SENSEX'])
            ->assertJsonFragment(['id' => 'stock:RELIANCE-EQ', 'symbol' => 'RELIANCE'])
            ->assertJsonFragment(['id' => 'stock:TCS-EQ', 'symbol' => 'TCS'])
            ->assertJsonMissing(['symbol' => 'INFY']);
    }

    public function test_returns_closed_candle_entries_and_an_excel_compatible_export(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-17 09:40:30', 'Asia/Kolkata'));
        $this->configureAngelOne();
        Cache::flush();
        Cache::store('file')->forget('angelone.instrument-master.v7');
        $candles = $this->risingMinuteCandles();
        $candles[22] = ['2026-11-17T09:37:00+05:30', 122, 222, 121, 221, 10];
        $candles[] = ['2026-11-17T09:38:00+05:30', 123, 124, 120, 122, 10];
        $this->fakeAngelOne($candles);

        $response = $this->getJson('/dashboard/rsi/backtest?instrument=index%3ANSE%3A301&timeframe=1m&start_date=2026-11-17&end_date=2026-11-17');

        $response->assertOk()
            ->assertJsonPath('instrument', 'NIFTY')
            ->assertJsonPath('timeframe', '1m')
            ->assertJsonPath('candles_count', 24)
            ->assertJsonPath('entries.0.direction', 'long')
            ->assertJsonPath('entries.0.entry_time', '2026-11-17T09:36:00+05:30')
            ->assertJsonPath('entries.0.entry_price', 121)
            ->assertJsonPath('entries.0.initial_stop', 119)
            ->assertJsonPath('entries.0.stop_loss', 121)
            ->assertJsonPath('entries.0.target_price', 221)
            ->assertJsonPath('entries.0.target_reached_time', '2026-11-17T09:37:00+05:30')
            ->assertJsonPath('entries.0.trailing_active', true)
            ->assertJsonPath('entries.0.exit_time', '2026-11-17T09:38:00+05:30')
            ->assertJsonPath('entries.0.exit_price', 121)
            ->assertJsonPath('entries.0.exit_reason', 'trailing_stop')
            ->assertJsonPath('entries.0.points', 0)
            ->assertJsonPath('entries.0.status', 'closed')
            ->assertJsonPath('entries.0.rsi_7', 100)
            ->assertJsonPath('entries.0.rsi_14', 100)
            ->assertJsonPath('entries.0.rsi_21', 100);
        $this->assertCount(1, $response->json('entries'));

        $download = $this->get('/dashboard/rsi/backtest.csv?instrument=index%3ANSE%3A301&timeframe=1m&start_date=2026-11-17&end_date=2026-11-17');

        $download->assertDownload('rsi-nifty-1m-2026-11-17-to-2026-11-17.csv');
        $csv = $download->streamedContent();
        $this->assertStringContainsString('Direction', $csv);
        $this->assertStringContainsString('Entry date', $csv);
        $this->assertStringContainsString('Target reached date', $csv);
        $this->assertStringContainsString('Exit date', $csv);
        $this->assertStringContainsString('Initial stop', $csv);
        $this->assertStringContainsString('17 Nov 2026', $csv);
        $this->assertStringContainsString('09:36 AM', $csv);
        $this->assertStringContainsString('09:37 AM', $csv);
        $this->assertStringContainsString('09:38 AM', $csv);
        $this->assertStringContainsString('trailing_stop', $csv);
        $this->assertStringContainsString('CLOSED', $csv);
        $this->assertStringContainsString('LONG', $csv);
        $this->assertStringContainsString('RSI 21', $csv);
        $this->assertStringContainsString('121', $csv);
        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/getCandleData')
            && $request['exchange'] === 'NSE'
            && $request['symboltoken'] === '301'
            && $request['interval'] === 'ONE_MINUTE');
    }

    public function test_returns_a_short_entry_when_all_rsi_values_fall_below_forty(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-17 09:40:30', 'Asia/Kolkata'));
        $this->configureAngelOne();
        Cache::flush();
        Cache::store('file')->forget('angelone.instrument-master.v7');
        $candles = [];

        for ($index = 0; $index <= 22; $index++) {
            $time = CarbonImmutable::parse('2026-11-17 09:15:00', 'Asia/Kolkata')->addMinutes($index);
            $close = 122 - $index;
            $candles[] = [$time->toIso8601String(), $close + 1, $close + 1, $close, $close, 10];
        }

        $candles[22] = ['2026-11-17T09:37:00+05:30', 101, 102, 0, 1, 10];
        $candles[] = ['2026-11-17T09:38:00+05:30', 2, 103, 1, 2, 10];
        $this->fakeAngelOne($candles);

        $response = $this->getJson('/dashboard/rsi/backtest?instrument=index%3ANSE%3A301&timeframe=1m&start_date=2026-11-17&end_date=2026-11-17');

        $response->assertOk()
            ->assertJsonPath('entries.0.direction', 'short')
            ->assertJsonPath('entries.0.entry_time', '2026-11-17T09:36:00+05:30')
            ->assertJsonPath('entries.0.entry_price', 101)
            ->assertJsonPath('entries.0.initial_stop', 103)
            ->assertJsonPath('entries.0.stop_loss', 102)
            ->assertJsonPath('entries.0.target_price', 1)
            ->assertJsonPath('entries.0.trailing_active', true)
            ->assertJsonPath('entries.0.exit_price', 102)
            ->assertJsonPath('entries.0.exit_reason', 'trailing_stop')
            ->assertJsonPath('entries.0.points', -1)
            ->assertJsonPath('entries.0.rsi_7', 0)
            ->assertJsonPath('entries.0.rsi_14', 0)
            ->assertJsonPath('entries.0.rsi_21', 0);
        $this->assertCount(1, $response->json('entries'));
    }

    public function test_ignores_the_first_intraday_session_candle_for_entry(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-18 09:20:30', 'Asia/Kolkata'));
        $this->configureAngelOne();
        Cache::flush();
        Cache::store('file')->forget('angelone.instrument-master.v7');
        $candles = [];

        for ($index = 0; $index <= 20; $index++) {
            $time = CarbonImmutable::parse('2026-11-17 09:15:00', 'Asia/Kolkata')->addMinutes($index);
            $candles[] = [$time->toIso8601String(), 100, 100, 100, 100, 10];
        }

        foreach ([101, 102, 103] as $index => $close) {
            $time = CarbonImmutable::parse('2026-11-18 09:15:00', 'Asia/Kolkata')->addMinutes($index);
            $candles[] = [$time->toIso8601String(), $close - 1, $close, $close - 1, $close, 10];
        }

        $this->fakeAngelOne($candles);

        $response = $this->getJson('/dashboard/rsi/backtest?instrument=index%3ANSE%3A301&timeframe=1m&start_date=2026-11-17&end_date=2026-11-18');

        $response->assertOk()
            ->assertJsonPath('entries.0.entry_time', '2026-11-18T09:16:00+05:30')
            ->assertJsonPath('entries.0.entry_price', 102);
        $this->assertCount(1, $response->json('entries'));
    }

    public function test_uses_the_previous_aggregated_candle_low_for_a_45_minute_stop(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-19 16:00:00', 'Asia/Kolkata'));
        $this->configureAngelOne();
        Cache::flush();
        Cache::store('file')->forget('angelone.instrument-master.v7');
        $candles = [];

        for ($day = 0; $day < 3; $day++) {
            $sessionDate = CarbonImmutable::parse('2026-11-17 09:15:00', 'Asia/Kolkata')->addDays($day);

            for ($slot = 0; $slot < 24; $slot++) {
                $groupIndex = ($day * 8) + intdiv($slot, 3);
                $close = 100 + $groupIndex;
                $time = $sessionDate->addMinutes($slot * 15);
                $low = $groupIndex === 20 ? 90 : $close - 1;
                $candles[] = [$time->toIso8601String(), $close - 1, $close + 1, $low, $close, 10];
            }
        }

        $this->fakeAngelOne($candles);

        $response = $this->getJson('/dashboard/rsi/backtest?instrument=index%3ANSE%3A301&timeframe=45m&start_date=2026-11-17&end_date=2026-11-19');

        $response->assertOk()
            ->assertJsonPath('entries.0.entry_time', '2026-11-19T13:00:00+05:30')
            ->assertJsonPath('entries.0.entry_price', 121)
            ->assertJsonPath('entries.0.initial_stop', 90);
    }

    public function test_stops_out_when_stop_loss_and_target_are_reached_in_the_same_candle(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-17 09:38:30', 'Asia/Kolkata'));
        $this->configureAngelOne();
        Cache::flush();
        Cache::store('file')->forget('angelone.instrument-master.v7');
        $candles = $this->risingMinuteCandles();
        $candles[22] = ['2026-11-17T09:37:00+05:30', 122, 222, 118, 221, 10];
        $this->fakeAngelOne($candles);

        $response = $this->getJson('/dashboard/rsi/backtest?instrument=index%3ANSE%3A301&timeframe=1m&start_date=2026-11-17&end_date=2026-11-17');

        $response->assertOk()
            ->assertJsonPath('entries.0.initial_stop', 119)
            ->assertJsonPath('entries.0.exit_price', 119)
            ->assertJsonPath('entries.0.exit_reason', 'stop_loss')
            ->assertJsonPath('entries.0.target_reached_time', null)
            ->assertJsonPath('entries.0.trailing_active', false);
    }

    public function test_uses_the_selected_index_or_fno_equity_and_provider_interval(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-17 16:00:00', 'Asia/Kolkata'));
        $this->configureAngelOne();
        Cache::flush();
        Cache::store('file')->forget('angelone.instrument-master.v7');
        $this->fakeAngelOne($this->risingMinuteCandles());

        foreach ([
            ['instrument' => 'index:NSE:301', 'timeframe' => '1m', 'symbol' => 'NIFTY', 'exchange' => 'NSE', 'token' => '301', 'interval' => 'ONE_MINUTE'],
            ['instrument' => 'index:BSE:302', 'timeframe' => '45m', 'symbol' => 'SENSEX', 'exchange' => 'BSE', 'token' => '302', 'interval' => 'FIFTEEN_MINUTE'],
            ['instrument' => 'stock:RELIANCE-EQ', 'timeframe' => '2h', 'symbol' => 'RELIANCE', 'exchange' => 'NSE', 'token' => '2885', 'interval' => 'ONE_HOUR'],
            ['instrument' => 'index:NSE:303', 'timeframe' => '1d', 'symbol' => 'BANKNIFTY', 'exchange' => 'NSE', 'token' => '303', 'interval' => 'ONE_DAY'],
            ['instrument' => 'index:NSE:303', 'timeframe' => '2w', 'symbol' => 'BANKNIFTY', 'exchange' => 'NSE', 'token' => '303', 'interval' => 'ONE_DAY'],
        ] as $selection) {
            $response = $this->getJson(sprintf(
                '/dashboard/rsi/backtest?instrument=%s&timeframe=%s&start_date=2026-11-17&end_date=2026-11-17',
                urlencode($selection['instrument']),
                $selection['timeframe'],
            ));

            $response->assertOk()
                ->assertJsonPath('instrument', $selection['symbol'])
                ->assertJsonPath('timeframe', $selection['timeframe']);

            Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/getCandleData')
                && $request['exchange'] === $selection['exchange']
                && $request['symboltoken'] === $selection['token']
                && $request['interval'] === $selection['interval']);
        }
    }

    public function test_aggregates_daily_history_for_a_ten_month_backtest(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-15 16:00:00', 'Asia/Kolkata'));
        $this->configureAngelOne();
        Cache::flush();
        Cache::store('file')->forget('angelone.instrument-master.v7');
        $candles = [];
        $firstMonth = CarbonImmutable::parse('2007-01-01 00:00:00', 'Asia/Kolkata');

        for ($index = 0; $index < 240; $index++) {
            $time = $firstMonth->addMonths($index);
            $close = $time->format('Y-m') === '2026-08' ? 20000 : 10000 - $index;
            $candles[] = [$time->toIso8601String(), $close, $close, $close, $close, 10];
        }

        $this->fakeAngelOne($candles);

        $response = $this->getJson('/dashboard/rsi/backtest?instrument=index%3ANSE%3A301&timeframe=10mo&start_date=2025-12-15&end_date=2026-12-15');

        $response->assertOk()
            ->assertJsonPath('candles_count', 1)
            ->assertJsonPath('rsi_ready', true)
            ->assertJsonPath('entries.0.entry_time', '2026-08-01T15:30:00+05:30');
        $this->assertGreaterThan(60, $response->json('entries.0.rsi_21'));
        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/getCandleData')
            && $request['interval'] === 'ONE_DAY');
    }

    public function test_rejects_unsupported_timeframes_and_out_of_range_dates_before_fetching_data(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-17 16:00:00', 'Asia/Kolkata'));
        Http::preventStrayRequests();

        $response = $this->getJson('/dashboard/rsi/backtest?instrument=index%3ANSE%3A301&timeframe=6m&start_date=2026-10-01&end_date=2026-11-17');

        $response->assertUnprocessable()
            ->assertInvalid(['timeframe']);
    }

    public function test_limits_intraday_backtests_to_thirty_days(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-17 16:00:00', 'Asia/Kolkata'));
        Http::preventStrayRequests();

        $response = $this->getJson('/dashboard/rsi/backtest?instrument=index%3ANSE%3A301&timeframe=1m&start_date=2026-10-01&end_date=2026-11-17');

        $response->assertUnprocessable()
            ->assertInvalid(['start_date']);
    }

    /**
     * @param  list<array<int, string|int|float>>  $candles
     */
    private function fakeAngelOne(array $candles): void
    {
        Http::preventStrayRequests();
        Http::fake([
            config('angelone.instrument_master_url') => Http::response([
                [
                    'name' => 'NIFTY',
                    'exch_seg' => 'NSE',
                    'instrumenttype' => 'AMXIDX',
                    'symbol' => 'Nifty 50',
                    'token' => '301',
                ],
                [
                    'name' => 'SENSEX',
                    'exch_seg' => 'BSE',
                    'instrumenttype' => 'AMXIDX',
                    'symbol' => 'SENSEX',
                    'token' => '302',
                ],
                [
                    'name' => 'BANKNIFTY',
                    'exch_seg' => 'NSE',
                    'instrumenttype' => 'AMXIDX',
                    'symbol' => 'Nifty Bank',
                    'token' => '303',
                ],
                [
                    'name' => 'RELIANCE',
                    'exch_seg' => 'NFO',
                    'instrumenttype' => 'OPTSTK',
                    'expiry' => '26NOV2026',
                    'symbol' => 'RELIANCE26NOV262900CE',
                    'token' => '901',
                ],
                [
                    'name' => 'TCS',
                    'exch_seg' => 'NFO',
                    'instrumenttype' => 'FUTSTK',
                    'expiry' => '26NOV2026',
                    'symbol' => 'TCS26NOVFUT',
                    'token' => '902',
                ],
                [
                    'name' => 'RELIANCE',
                    'exch_seg' => 'NSE',
                    'instrumenttype' => 'EQ',
                    'symbol' => 'RELIANCE-EQ',
                    'token' => '2885',
                ],
                [
                    'name' => 'TCS',
                    'exch_seg' => 'NSE',
                    'instrumenttype' => 'EQ',
                    'symbol' => 'TCS-EQ',
                    'token' => '11536',
                ],
                [
                    'name' => 'INFY',
                    'exch_seg' => 'NSE',
                    'instrumenttype' => 'EQ',
                    'symbol' => 'INFY-EQ',
                    'token' => '1594',
                ],
            ]),
            'https://apiconnect.angelone.in/rest/auth/angelbroking/user/v1/loginByPassword' => Http::response([
                'status' => true,
                'data' => ['jwtToken' => 'rsi-test-jwt'],
            ]),
            'https://apiconnect.angelone.in/rest/secure/angelbroking/historical/v1/getCandleData' => Http::response([
                'status' => true,
                'data' => $candles,
            ]),
        ]);
    }

    /**
     * @return list<array{0: string, 1: int, 2: int, 3: int, 4: int, 5: int}>
     */
    private function risingMinuteCandles(): array
    {
        $candles = [];

        for ($index = 0; $index <= 22; $index++) {
            $time = CarbonImmutable::parse('2026-11-17 09:15:00', 'Asia/Kolkata')->addMinutes($index);
            $close = 100 + $index;
            $candles[] = [$time->toIso8601String(), $close - 1, $close, $close - 1, $close, 10];
        }

        return $candles;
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
