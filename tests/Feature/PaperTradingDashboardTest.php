<?php

namespace Tests\Feature;

use App\Models\PaperTrade;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class PaperTradingDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'angelone.api_key' => null,
            'angelone.client_code' => null,
            'angelone.pin' => null,
            'angelone.totp_secret' => null,
            'angelone.client_local_ip' => null,
            'angelone.client_public_ip' => null,
            'angelone.mac_address' => null,
        ]);
    }

    public function test_it_shows_the_paper_trading_dashboard(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('PAPER MODE')
            ->assertSee('Connect Angel One SmartAPI')
            ->assertSee('php artisan angelone:stream')
            ->assertSee('5-minute Heikin Ashi')
            ->assertSee('id="heikin-tab"', false)
            ->assertSee('id="options-tab"', false)
            ->assertSee('id="heikin-dashboard"', false)
            ->assertSee('id="options-dashboard"', false)
            ->assertSee('id="heikin-dashboard" role="tabpanel" aria-labelledby="heikin-tab"', false)
            ->assertSee('id="options-dashboard" role="tabpanel" aria-labelledby="options-tab" hidden', false)
            ->assertSee('Live feed · 5-minute candles')
            ->assertSee('1-minute ATM CE/PE Supertrend')
            ->assertSee('5-minute paper-trade history')
            ->assertSee('1-minute paper-trade history')
            ->assertSee('NIFTY spot LTP · ATM reference')
            ->assertSee('65 qty per lot')
            ->assertSee('Current ATM options · weekly expiry')
            ->assertSee('Prior-session candles are reused')
            ->assertSee('The 9:15 candle is confirmed at 9:16')
            ->assertSee('NIFTY spot entry')
            ->assertSee('Green to red: sell CE')
            ->assertSee('reverse on the next opposite flip')
            ->assertSee('At 3:25 pm on expiry day')
            ->assertSee('rolls to next month’s ATM contract')
            ->assertSee('Enable flip sound')
            ->assertSee('Supertrend value')
            ->assertSee('Last closed Heikin Ashi candle · opened')
            ->assertSee('Last closed futures candle')
            ->assertSee('historical backfill retry at')
            ->assertSee('candle-history gap')
            ->assertSee('ATM CE')
            ->assertSee('ATM PE')
            ->assertSee('Stock screener')
            ->assertSee('Volatile')
            ->assertSee('Momentum Stocks')
            ->assertSee('Scan NSE stocks')
            ->assertSee('Market intelligence')
            ->assertSee('Top F&O gainers and losers')
            ->assertSee('Option chain')
            ->assertSee('id="option-chain-tab"', false)
            ->assertSee('id="option-chain-dashboard" role="tabpanel" aria-labelledby="option-chain-tab" hidden', false)
            ->assertSee('PCR · visible strikes')
            ->assertSee('Number of strikes')
            ->assertSee('Change-OI PCR and largest OI changes cover the selected strikes')
            ->assertSee('RVOL at or above 1.5x')
            ->assertSee('Auto-refresh every 30 sec')
            ->assertSee('id="market-condition-decision"', false)
            ->assertSee('id="market-condition-rvol"', false)
            ->assertSee('id="market-condition-volume-pcr"', false)
            ->assertSee('id="market-chain-rvol-chart"', false)
            ->assertSee('Option-chain read · visible strikes only')
            ->assertSee('Potential support · highest put OI')
            ->assertSee('Max pain · full expiry chain')
            ->assertSee('Change-OI PCR · visible strikes')
            ->assertSee('Call change · prior snapshot')
            ->assertSee('Load five-minute history')
            ->assertSee('ATM implied-volatility history')
            ->assertSee('Historical OI signal evaluation')
            ->assertSee('Call change · 5m')
            ->assertSee('Call volume Δ · 5m')
            ->assertSee('Black–Scholes estimate')
            ->assertSee('not predictions or trading advice');
    }

    public function test_dashboard_data_is_available_without_angel_one_credentials(): void
    {
        $this->getJson('/dashboard/data')
            ->assertOk()
            ->assertJsonPath('configured', false)
            ->assertJsonPath('alerts', [])
            ->assertJsonPath('trades', [])
            ->assertJsonPath('flip_events', []);
    }

    public function test_stock_screener_requires_angel_one_configuration(): void
    {
        $this->getJson('/dashboard/stock-screener?timeframe=daily&limit=20')
            ->assertUnprocessable()
            ->assertJsonPath('status', 'error');

        $this->get('/dashboard/stock-screener.csv?timeframe=daily&limit=20')
            ->assertUnprocessable()
            ->assertJsonPath('status', 'error');
    }

    public function test_dashboard_data_includes_recorded_supertrend_flips(): void
    {
        config(['cache.default' => 'array']);
        Cache::flush();
        Cache::put('angelone.flip_events', [
            [
                'id' => 'flip-123',
                'direction' => 'bullish',
                'option_type' => 'PE',
                'signal_time' => '2026-11-17T09:30:00+05:30',
            ],
        ]);

        $this->getJson('/dashboard/data')
            ->assertOk()
            ->assertJsonPath('flip_events.0.id', 'flip-123')
            ->assertJsonPath('flip_events.0.direction', 'bullish');
    }

    public function test_dashboard_data_exposes_the_separate_option_strategy_and_open_positions(): void
    {
        config(['cache.default' => 'array']);
        Cache::flush();
        Cache::put('angelone.atm_options_1m.status', [
            'timeframe' => '1-minute',
            'atm_strike' => 25500,
            'ce' => ['direction' => 'red'],
            'pe' => ['direction' => 'green'],
        ]);
        $trade = PaperTrade::query()->create([
            'strategy' => PaperTrade::STRATEGY_ATM_OPTIONS_1M,
            'direction' => 'CE',
            'symbol' => 'NIFTY26NOV2625500CE',
            'token' => '12345',
            'expiry' => '2026-11-26',
            'strike' => 25500,
            'quantity' => 50,
            'entry_price' => 100,
            'signal_time' => '2026-11-17 09:18:00',
            'entry_time' => '2026-11-17 09:19:00',
            'status' => 'open',
        ]);
        PaperTrade::query()->create([
            'strategy' => PaperTrade::STRATEGY_FUTURES_5M,
            'direction' => 'CE',
            'symbol' => 'NIFTY26NOV2625500CE',
            'token' => '12346',
            'expiry' => '2026-11-26',
            'strike' => 25500,
            'quantity' => 50,
            'entry_price' => 100,
            'signal_time' => '2026-11-17 09:20:00',
            'status' => 'closed',
            'exit_price' => 110,
            'realized_pnl' => 500,
            'exit_time' => '2026-11-17 09:25:00',
        ]);
        PaperTrade::query()->create([
            'strategy' => PaperTrade::STRATEGY_ATM_OPTIONS_1M,
            'direction' => 'PE',
            'symbol' => 'NIFTY26NOV2625500PE',
            'token' => '12347',
            'expiry' => '2026-11-26',
            'strike' => 25500,
            'quantity' => 50,
            'entry_price' => 100,
            'signal_time' => '2026-11-17 09:21:00',
            'status' => 'closed',
            'exit_price' => 102,
            'realized_pnl' => -100,
            'exit_time' => '2026-11-17 09:26:00',
        ]);

        $this->getJson('/dashboard/data')
            ->assertOk()
            ->assertJsonPath('option_strategy.timeframe', '1-minute')
            ->assertJsonPath('option_strategy.ce.direction', 'red')
            ->assertJsonPath('open_trades.0.id', $trade->id)
            ->assertJsonPath('open_trades.0.strategy', PaperTrade::STRATEGY_ATM_OPTIONS_1M)
            ->assertJsonPath('realized_pnl_by_strategy.futures_5m', 500)
            ->assertJsonPath('realized_pnl_by_strategy.atm_options_1m', -100);
    }

    public function test_manual_rest_scan_endpoint_is_removed_for_websocket_streaming(): void
    {
        $this->postJson('/dashboard/scan')
            ->assertNotFound();
    }
}
