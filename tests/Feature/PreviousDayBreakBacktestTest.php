<?php

namespace Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PreviousDayBreakBacktestTest extends TestCase
{
    protected function tearDown(): void
    {
        Cache::store('file')->forget('angelone.instrument-master.v7');

        parent::tearDown();
    }

    public function test_dashboard_renders_previous_day_break_controls_and_trade_columns(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('Previous day break')
            ->assertSee('Previous Day High/Low Break')
            ->assertSee('Opening Range Breakout (ORB)')
            ->assertSee('ORB timeframe and opening range duration')
            ->assertSee('Previous week/month break')
            ->assertSee('Previous Week/Month High/Low Break')
            ->assertSee('Previous month')
            ->assertSee('1 minute')
            ->assertSee('4 hours')
            ->assertSee('Initial SL')
            ->assertSee('Max R achieved')
            ->assertSee('Favour points')
            ->assertSee('75 points');
    }

    public function test_orb_uses_the_selected_timeframe_candle_as_the_opening_range(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-18 15:30:00', 'Asia/Kolkata'));
        $this->configureAngelOne();
        Cache::flush();
        Cache::store('file')->forget('angelone.instrument-master.v7');
        $this->fakeAngelOne([
            ['2026-11-17T09:15:00+05:30', 100, 110, 90, 105, 10],
            ['2026-11-17T09:20:00+05:30', 109, 112, 109, 111, 10],
            ['2026-11-17T09:25:00+05:30', 111, 113, 110, 112, 10],
            ['2026-11-17T15:15:00+05:30', 112, 113, 111, 112, 10],
        ]);

        $response = $this->getJson('/dashboard/orb/backtest?instrument=index%3ANSE%3A301&timeframe=5m&start_date=2026-11-17&end_date=2026-11-17');

        $response->assertOk()
            ->assertJsonPath('period', 'orb')
            ->assertJsonPath('timeframe_label', '5 minutes')
            ->assertJsonPath('entries.0.direction', 'long')
            ->assertJsonPath('entries.0.entry_time', '2026-11-17T09:20:00+05:30')
            ->assertJsonPath('entries.0.opening_range_level', 110)
            ->assertJsonPath('entries.0.stop_price', 90)
            ->assertJsonPath('entries.0.exit_reason', 'session_close')
            ->assertJsonPath('entries.0.exit_time', '2026-11-17T15:20:00+05:30');
        $this->assertCount(1, $response->json('entries'));

        $download = $this->get('/dashboard/orb/backtest.csv?instrument=index%3ANSE%3A301&timeframe=5m&start_date=2026-11-17&end_date=2026-11-17');

        $download->assertDownload('opening-range-break-nifty-5m-2026-11-17-to-2026-11-17.csv');
        $this->assertStringContainsString('Opening range high/low', $download->streamedContent());
    }

    public function test_week_break_uses_the_previous_completed_week_high_and_low(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-18 15:30:00', 'Asia/Kolkata'));
        $this->configureAngelOne();
        Cache::flush();
        Cache::store('file')->forget('angelone.instrument-master.v7');
        $this->fakeAngelOne([
            ['2026-11-09T09:15:00+05:30', 100, 110, 90, 100, 10],
            ['2026-11-13T15:19:00+05:30', 100, 104, 96, 100, 10],
            ['2026-11-16T09:15:00+05:30', 109, 112, 108, 111, 10],
        ]);

        $response = $this->getJson('/dashboard/previous-period-break/backtest?period=week&instrument=index%3ANSE%3A301&timeframe=1m&start_date=2026-11-16&end_date=2026-11-16');

        $response->assertOk()
            ->assertJsonPath('period', 'week')
            ->assertJsonPath('entries.0.direction', 'long')
            ->assertJsonPath('entries.0.previous_period_level', 110);
        $this->assertCount(1, $response->json('entries'));
    }

    public function test_week_break_accepts_late_entries_and_carries_trailing_stops_until_week_close(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-23 15:30:00', 'Asia/Kolkata'));
        $this->configureAngelOne();
        Cache::flush();
        Cache::store('file')->forget('angelone.instrument-master.v7');
        $this->fakeAngelOne([
            ['2026-11-09T09:15:00+05:30', 100, 110, 90, 100, 10],
            ['2026-11-13T15:19:00+05:30', 100, 104, 96, 100, 10],
            ['2026-11-16T14:30:00+05:30', 109, 110, 108, 109, 10],
            ['2026-11-16T14:31:00+05:30', 109, 112, 109, 111, 10],
            ['2026-11-16T15:29:00+05:30', 111, 117, 111, 116, 10],
            ['2026-11-17T09:16:00+05:30', 112, 114, 112, 113, 10],
            ['2026-11-20T15:29:00+05:30', 113, 115, 112, 114, 10],
        ]);

        $response = $this->getJson('/dashboard/previous-period-break/backtest?period=week&instrument=index%3ANSE%3A301&timeframe=1m&start_date=2026-11-16&end_date=2026-11-20');

        $response->assertOk()
            ->assertJsonPath('entries.0.entry_time', '2026-11-16T14:31:00+05:30')
            ->assertJsonPath('entries.0.exit_reason', 'period_close')
            ->assertJsonPath('entries.0.exit_time', '2026-11-20T15:30:00+05:30')
            ->assertJsonPath('entries.0.exit_price', 114)
            ->assertJsonPath('entries.0.exit_stop_price', 111)
            ->assertJsonPath('entries.0.status', 'closed');
        $this->assertCount(1, $response->json('entries'));
    }

    public function test_month_break_uses_the_previous_completed_month_high_and_exports_it(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-02 15:30:00', 'Asia/Kolkata'));
        $this->configureAngelOne();
        Cache::flush();
        Cache::store('file')->forget('angelone.instrument-master.v7');
        $this->fakeAngelOne([
            ['2026-10-01T09:15:00+05:30', 100, 120, 80, 100, 10],
            ['2026-10-30T15:19:00+05:30', 100, 105, 95, 100, 10],
            ['2026-11-02T09:15:00+05:30', 119, 122, 118, 121, 10],
            ['2026-11-30T15:29:00+05:30', 125, 130, 124, 129, 10],
        ]);

        $response = $this->getJson('/dashboard/previous-period-break/backtest?period=month&instrument=index%3ANSE%3A301&timeframe=1m&start_date=2026-10-01&end_date=2026-11-30');

        $response->assertOk()
            ->assertJsonPath('period', 'month')
            ->assertJsonPath('entries.0.direction', 'long')
            ->assertJsonPath('entries.0.previous_period_level', 120)
            ->assertJsonPath('entries.0.exit_reason', 'period_close')
            ->assertJsonPath('entries.0.exit_time', '2026-11-30T15:30:00+05:30')
            ->assertJsonPath('entries.0.exit_price', 129);
        $this->assertCount(1, $response->json('entries'));

        $download = $this->get('/dashboard/previous-period-break/backtest.csv?period=month&instrument=index%3ANSE%3A301&timeframe=1m&start_date=2026-10-01&end_date=2026-11-30');

        $download->assertDownload('previous-month-break-nifty-1m-2026-10-01-to-2026-11-30.csv');
        $this->assertStringContainsString('Previous month high/low', $download->streamedContent());
    }

    public function test_previous_day_break_keeps_its_thirty_day_range_limit(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-18 15:30:00', 'Asia/Kolkata'));
        Http::preventStrayRequests();

        $response = $this->getJson('/dashboard/previous-day-break/backtest?instrument=index%3ANSE%3A301&timeframe=1m&start_date=2026-10-01&end_date=2026-11-02');

        $response->assertUnprocessable()
            ->assertInvalid(['start_date']);
    }

    public function test_period_break_requires_a_supported_period(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-18 15:30:00', 'Asia/Kolkata'));

        $response = $this->getJson('/dashboard/previous-period-break/backtest?period=year&instrument=index%3ANSE%3A301&timeframe=1m&start_date=2026-11-16&end_date=2026-11-16');

        $response->assertUnprocessable()
            ->assertInvalid(['period']);
    }

    public function test_backtest_enters_at_the_breakout_close_and_reports_risk_reward_until_stop(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-18 15:30:00', 'Asia/Kolkata'));
        $this->configureAngelOne();
        Cache::flush();
        Cache::store('file')->forget('angelone.instrument-master.v7');
        $this->fakeAngelOne([
            ['2026-11-16T15:19:00+05:30', 95, 100, 90, 95, 10],
            ['2026-11-17T09:15:00+05:30', 101, 103, 101, 102, 10],
            ['2026-11-17T09:16:00+05:30', 102, 103, 101.5, 102, 10],
            ['2026-11-17T09:17:00+05:30', 91, 92, 88, 89, 10],
            ['2026-11-17T09:18:00+05:30', 89, 89.5, 85, 87, 10],
            ['2026-11-17T15:19:00+05:30', 100, 110, 80, 95, 10],
        ]);

        $response = $this->getJson('/dashboard/previous-day-break/backtest?instrument=index%3ANSE%3A301&timeframe=1m&start_date=2026-11-17&end_date=2026-11-17');

        $response->assertOk()
            ->assertJsonPath('instrument', 'NIFTY')
            ->assertJsonPath('timeframe', '1m')
            ->assertJsonPath('entries.0.direction', 'long')
            ->assertJsonPath('entries.0.entry_time', '2026-11-17T09:15:00+05:30')
            ->assertJsonPath('entries.0.entry_price', 102)
            ->assertJsonPath('entries.0.previous_day_level', 100)
            ->assertJsonPath('entries.0.stop_price', 101)
            ->assertJsonPath('entries.0.risk_points', 1)
            ->assertJsonPath('entries.0.favourable_points', 1)
            ->assertJsonPath('entries.0.max_rr_achieved', 1)
            ->assertJsonPath('entries.0.highest_whole_rr', 1)
            ->assertJsonPath('entries.0.exit_reason', 'stop_loss')
            ->assertJsonPath('entries.0.exit_time', '2026-11-17T09:18:00+05:30')
            ->assertJsonPath('entries.0.exit_price', 91)
            ->assertJsonPath('entries.0.exit_stop_price', 101)
            ->assertJsonPath('entries.0.points', -11)
            ->assertJsonPath('entries.1.direction', 'short')
            ->assertJsonPath('entries.1.entry_time', '2026-11-17T09:17:00+05:30')
            ->assertJsonPath('entries.1.entry_price', 89)
            ->assertJsonPath('entries.1.stop_price', 103)
            ->assertJsonPath('entries.1.risk_points', 14)
            ->assertJsonPath('entries.1.favourable_points', 4)
            ->assertJsonPath('entries.1.max_rr_achieved', 0.29)
            ->assertJsonPath('entries.1.exit_reason', 'stop_loss')
            ->assertJsonPath('entries.1.exit_time', '2026-11-17T15:20:00+05:30')
            ->assertJsonPath('entries.1.exit_price', 103)
            ->assertJsonPath('entries.1.points', -14);
        $this->assertCount(2, $response->json('entries'));

        $download = $this->get('/dashboard/previous-day-break/backtest.csv?instrument=index%3ANSE%3A301&timeframe=1m&start_date=2026-11-17&end_date=2026-11-17');

        $download->assertDownload('previous-day-break-nifty-1m-2026-11-17-to-2026-11-17.csv');
        $csv = $download->streamedContent();
        $this->assertStringContainsString('Stop price (previous candle)', $csv);
        $this->assertStringContainsString('Trailing SL at exit', $csv);
        $this->assertStringContainsString('Max R achieved', $csv);
        $this->assertStringContainsString('Highest whole RR achieved', $csv);
        $this->assertStringContainsString('Favour points', $csv);
        $this->assertStringContainsString('17 Nov 2026', $csv);
        $this->assertStringContainsString('09:15 AM', $csv);
        $this->assertCount(3, preg_split('/\r\n|\r|\n/', trim($csv)));
        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/getCandleData')
            && $request['exchange'] === 'NSE'
            && $request['symboltoken'] === '301'
            && $request['interval'] === 'ONE_MINUTE');
    }

    public function test_does_not_enter_after_two_thirty_and_rejects_non_intraday_timeframes(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-18 15:30:00', 'Asia/Kolkata'));
        $this->configureAngelOne();
        Cache::flush();
        Cache::store('file')->forget('angelone.instrument-master.v7');
        $this->fakeAngelOne([
            ['2026-11-16T15:19:00+05:30', 95, 100, 90, 95, 10],
            ['2026-11-17T14:28:00+05:30', 95, 103, 94, 95, 10],
            ['2026-11-17T14:29:00+05:30', 91, 92, 88, 89, 10],
            ['2026-11-17T14:30:00+05:30', 101, 103, 101, 102, 10],
            ['2026-11-17T15:19:00+05:30', 100, 110, 80, 95, 10],
        ]);

        $response = $this->getJson('/dashboard/previous-day-break/backtest?instrument=index%3ANSE%3A301&timeframe=1m&start_date=2026-11-17&end_date=2026-11-17');

        $response->assertOk()
            ->assertJsonPath('entries.0.entry_time', '2026-11-17T14:29:00+05:30')
            ->assertJsonPath('entries.0.entry_price', 89)
            ->assertJsonPath('entries.0.stop_price', 103)
            ->assertJsonPath('entries.0.exit_time', '2026-11-17T14:31:00+05:30')
            ->assertJsonPath('entries.0.exit_price', 103);
        $this->assertCount(1, $response->json('entries'));

        Http::preventStrayRequests();
        $invalidTimeframe = $this->getJson('/dashboard/previous-day-break/backtest?instrument=index%3ANSE%3A301&timeframe=1d&start_date=2026-11-17&end_date=2026-11-17');

        $invalidTimeframe->assertUnprocessable()
            ->assertInvalid(['timeframe']);
    }

    public function test_enters_again_only_after_price_recrosses_the_previous_day_level(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-18 15:30:00', 'Asia/Kolkata'));
        $this->configureAngelOne();
        Cache::flush();
        Cache::store('file')->forget('angelone.instrument-master.v7');
        $this->fakeAngelOne([
            ['2026-11-16T15:19:00+05:30', 95, 100, 90, 95, 10],
            ['2026-11-17T09:15:00+05:30', 101, 103, 101, 102, 10],
            ['2026-11-17T09:16:00+05:30', 102, 103, 94, 95, 10],
            ['2026-11-17T09:17:00+05:30', 101, 103, 100, 102, 10],
            ['2026-11-17T09:18:00+05:30', 102, 103, 94, 95, 10],
            ['2026-11-17T15:19:00+05:30', 95, 99, 91, 95, 10],
        ]);

        $response = $this->getJson('/dashboard/previous-day-break/backtest?instrument=index%3ANSE%3A301&timeframe=1m&start_date=2026-11-17&end_date=2026-11-17');

        $response->assertOk()
            ->assertJsonPath('entries.0.direction', 'long')
            ->assertJsonPath('entries.0.entry_time', '2026-11-17T09:15:00+05:30')
            ->assertJsonPath('entries.1.direction', 'short')
            ->assertJsonPath('entries.1.previous_day_level', 100)
            ->assertJsonPath('entries.1.entry_time', '2026-11-17T09:16:00+05:30')
            ->assertJsonPath('entries.2.direction', 'long')
            ->assertJsonPath('entries.2.entry_time', '2026-11-17T09:17:00+05:30')
            ->assertJsonPath('entries.3.direction', 'short')
            ->assertJsonPath('entries.3.entry_time', '2026-11-17T09:18:00+05:30');
        $this->assertCount(4, $response->json('entries'));
    }

    public function test_crossing_up_through_the_previous_day_low_enters_long(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-18 15:30:00', 'Asia/Kolkata'));
        $this->configureAngelOne();
        Cache::flush();
        Cache::store('file')->forget('angelone.instrument-master.v7');
        $this->fakeAngelOne([
            ['2026-11-16T15:19:00+05:30', 95, 100, 90, 95, 10],
            ['2026-11-17T09:15:00+05:30', 95, 96, 88, 89, 10],
            ['2026-11-17T09:16:00+05:30', 89, 94, 88, 91, 10],
            ['2026-11-17T09:17:00+05:30', 91, 94, 89, 91, 10],
        ]);

        $response = $this->getJson('/dashboard/previous-day-break/backtest?instrument=index%3ANSE%3A301&timeframe=1m&start_date=2026-11-17&end_date=2026-11-17');

        $response->assertOk()
            ->assertJsonPath('entries.0.direction', 'short')
            ->assertJsonPath('entries.0.previous_day_level', 90)
            ->assertJsonPath('entries.1.direction', 'long')
            ->assertJsonPath('entries.1.previous_day_level', 90)
            ->assertJsonPath('entries.1.entry_price', 91);
        $this->assertCount(2, $response->json('entries'));
    }

    public function test_skips_opening_gap_trades_when_the_initial_stop_exceeds_seventy_five_points(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-18 15:30:00', 'Asia/Kolkata'));
        $this->configureAngelOne();
        Cache::flush();
        Cache::store('file')->forget('angelone.instrument-master.v7');
        $this->fakeAngelOne([
            ['2026-11-16T15:19:00+05:30', 95, 100, 90, 95, 10],
            ['2026-11-17T09:15:00+05:30', 110, 200, 60, 180, 10],
            ['2026-11-17T09:16:00+05:30', 180, 185, 170, 175, 10],
            ['2026-11-17T15:19:00+05:30', 175, 180, 170, 175, 10],
        ]);

        $response = $this->getJson('/dashboard/previous-day-break/backtest?instrument=index%3ANSE%3A301&timeframe=1m&start_date=2026-11-17&end_date=2026-11-17');

        $response->assertOk();
        $this->assertCount(0, $response->json('entries'));
    }

    public function test_allows_opening_gap_trades_when_the_initial_stop_is_seventy_five_points(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-18 15:30:00', 'Asia/Kolkata'));
        $this->configureAngelOne();
        Cache::flush();
        Cache::store('file')->forget('angelone.instrument-master.v7');
        $this->fakeAngelOne([
            ['2026-11-16T15:19:00+05:30', 95, 100, 90, 95, 10],
            ['2026-11-17T09:15:00+05:30', 110, 190, 65, 140, 10],
            ['2026-11-17T09:16:00+05:30', 140, 150, 100, 140, 10],
            ['2026-11-17T15:19:00+05:30', 140, 150, 100, 140, 10],
        ]);

        $response = $this->getJson('/dashboard/previous-day-break/backtest?instrument=index%3ANSE%3A301&timeframe=1m&start_date=2026-11-17&end_date=2026-11-17');

        $response->assertOk()
            ->assertJsonPath('entries.0.direction', 'long')
            ->assertJsonPath('entries.0.risk_points', 75);
        $this->assertCount(1, $response->json('entries'));
    }

    public function test_five_minute_short_trails_at_two_r_and_reports_three_twenty_close(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-19 15:30:00', 'Asia/Kolkata'));
        $this->configureAngelOne();
        Cache::flush();
        Cache::store('file')->forget('angelone.instrument-master.v7');
        $this->fakeAngelOne([
            ['2026-12-15T15:15:00+05:30', 25900, 26050.2, 25815.25, 25900, 10],
            ['2026-12-16T09:15:00+05:30', 25840, 25850, 25830, 25840, 10],
            ['2026-12-16T09:20:00+05:30', 25830, 25863.6, 25820, 25825, 10],
            ['2026-12-16T09:25:00+05:30', 25820, 25830, 25800, 25812.2, 10],
            ['2026-12-16T09:30:00+05:30', 25812.2, 25810, 25700, 25750, 10],
            ['2026-12-16T09:35:00+05:30', 25750, 25700, 25650, 25670, 10],
            ['2026-12-16T09:40:00+05:30', 25670, 25700, 25600, 25620, 10],
            ['2026-12-16T09:45:00+05:30', 25620, 25650, 25550, 25570, 10],
            ['2026-12-16T09:50:00+05:30', 25570, 25600, 25500, 25520, 10],
            ['2026-12-16T09:55:00+05:30', 25520, 25550, 25510, 25530, 10],
            ['2026-12-16T15:15:00+05:30', 25530, 25545, 25520, 25530, 10],
        ]);

        $response = $this->getJson('/dashboard/previous-day-break/backtest?instrument=index%3ANSE%3A301&timeframe=5m&start_date=2026-12-16&end_date=2026-12-16');

        $response->assertOk()
            ->assertJsonPath('entries.0.direction', 'short')
            ->assertJsonPath('entries.0.entry_time', '2026-12-16T09:25:00+05:30')
            ->assertJsonPath('entries.0.entry_price', 25812.2)
            ->assertJsonPath('entries.0.previous_day_level', 25815.25)
            ->assertJsonPath('entries.0.stop_price', 25863.6)
            ->assertJsonPath('entries.0.risk_points', 51.4)
            ->assertJsonPath('entries.0.favourable_points', 312.2)
            ->assertJsonPath('entries.0.max_rr_achieved', 6.07)
            ->assertJsonPath('entries.0.highest_whole_rr', 6)
            ->assertJsonPath('entries.0.exit_stop_price', 25555.2)
            ->assertJsonPath('entries.0.exit_time', '2026-12-16T15:20:00+05:30')
            ->assertJsonPath('entries.0.exit_price', 25530)
            ->assertJsonPath('entries.0.exit_reason', 'session_close');
        $this->assertCount(1, $response->json('entries'));
    }

    public function test_two_r_target_moves_the_stop_to_cost_to_cost_on_the_next_candle(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-19 15:30:00', 'Asia/Kolkata'));
        $this->configureAngelOne();
        Cache::flush();
        Cache::store('file')->forget('angelone.instrument-master.v7');
        $this->fakeAngelOne([
            ['2026-12-15T15:15:00+05:30', 25900, 26050.2, 25815.25, 25900, 10],
            ['2026-12-16T09:15:00+05:30', 25840, 25850, 25830, 25840, 10],
            ['2026-12-16T09:20:00+05:30', 25830, 25863.6, 25820, 25825, 10],
            ['2026-12-16T09:25:00+05:30', 25820, 25830, 25800, 25812.2, 10],
            ['2026-12-16T09:30:00+05:30', 25812.2, 25810, 25700, 25750, 10],
            ['2026-12-16T09:35:00+05:30', 25750, 25820, 25650, 25700, 10],
            ['2026-12-16T15:15:00+05:30', 25700, 25750, 25650, 25700, 10],
        ]);

        $response = $this->getJson('/dashboard/previous-day-break/backtest?instrument=index%3ANSE%3A301&timeframe=5m&start_date=2026-12-16&end_date=2026-12-16');

        $response->assertOk()
            ->assertJsonPath('entries.0.entry_price', 25812.2)
            ->assertJsonPath('entries.0.exit_reason', 'trailing_stop')
            ->assertJsonPath('entries.0.exit_time', '2026-12-16T09:40:00+05:30')
            ->assertJsonPath('entries.0.exit_price', 25812.2)
            ->assertJsonPath('entries.0.exit_stop_price', 25812.2)
            ->assertJsonPath('entries.0.highest_whole_rr', 2)
            ->assertJsonPath('entries.0.favourable_points', 112.2);
        $this->assertCount(1, $response->json('entries'));
    }

    public function test_three_r_target_moves_the_stop_to_two_r_on_the_next_candle(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-19 15:30:00', 'Asia/Kolkata'));
        $this->configureAngelOne();
        Cache::flush();
        Cache::store('file')->forget('angelone.instrument-master.v7');
        $this->fakeAngelOne([
            ['2026-12-15T15:15:00+05:30', 25900, 26050.2, 25815.25, 25900, 10],
            ['2026-12-16T09:15:00+05:30', 25840, 25850, 25830, 25840, 10],
            ['2026-12-16T09:20:00+05:30', 25830, 25863.6, 25820, 25825, 10],
            ['2026-12-16T09:25:00+05:30', 25820, 25830, 25800, 25812.2, 10],
            ['2026-12-16T09:30:00+05:30', 25812.2, 25810, 25650, 25700, 10],
            ['2026-12-16T09:35:00+05:30', 25700, 25710, 25650, 25670, 10],
            ['2026-12-16T15:15:00+05:30', 25670, 25700, 25650, 25670, 10],
        ]);

        $response = $this->getJson('/dashboard/previous-day-break/backtest?instrument=index%3ANSE%3A301&timeframe=5m&start_date=2026-12-16&end_date=2026-12-16');

        $response->assertOk()
            ->assertJsonPath('entries.0.exit_reason', 'trailing_stop')
            ->assertJsonPath('entries.0.exit_time', '2026-12-16T09:40:00+05:30')
            ->assertJsonPath('entries.0.exit_stop_price', 25709.4)
            ->assertJsonPath('entries.0.exit_price', 25709.4)
            ->assertJsonPath('entries.0.highest_whole_rr', 3)
            ->assertJsonPath('entries.0.favourable_points', 162.2)
            ->assertJsonPath('entries.0.points', 102.8);
        $this->assertCount(1, $response->json('entries'));
    }

    public function test_closes_unstopped_trades_at_the_last_complete_candle_by_three_twenty(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-18 15:30:00', 'Asia/Kolkata'));
        $this->configureAngelOne();
        Cache::flush();
        Cache::store('file')->forget('angelone.instrument-master.v7');
        $this->fakeAngelOne([
            ['2026-11-16T15:19:00+05:30', 95, 100, 90, 95, 10],
            ['2026-11-17T09:15:00+05:30', 101, 102.5, 101, 102, 10],
            ['2026-11-17T15:19:00+05:30', 102, 102.5, 101.5, 102, 10],
        ]);

        $response = $this->getJson('/dashboard/previous-day-break/backtest?instrument=index%3ANSE%3A301&timeframe=1m&start_date=2026-11-17&end_date=2026-11-17');

        $response->assertOk()
            ->assertJsonPath('entries.0.exit_reason', 'session_close')
            ->assertJsonPath('entries.0.exit_time', '2026-11-17T15:20:00+05:30')
            ->assertJsonPath('entries.0.max_rr_achieved', 0.5)
            ->assertJsonPath('entries.0.highest_whole_rr', 0);
        $this->assertCount(1, $response->json('entries'));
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
            ]),
            'https://apiconnect.angelone.in/rest/auth/angelbroking/user/v1/loginByPassword' => Http::response([
                'status' => true,
                'data' => ['jwtToken' => 'break-test-jwt'],
            ]),
            'https://apiconnect.angelone.in/rest/secure/angelbroking/historical/v1/getCandleData' => Http::response([
                'status' => true,
                'data' => $candles,
            ]),
        ]);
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
