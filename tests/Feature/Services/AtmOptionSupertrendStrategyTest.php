<?php

namespace Tests\Feature\Services;

use App\Models\PaperTrade;
use App\Services\AngelOneClient;
use App\Services\AtmOptionSupertrendStrategy;
use App\Services\HeikinAshiSupertrend;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class AtmOptionSupertrendStrategyTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_waits_for_the_opposite_option_to_turn_green_and_a_close_below_the_previous_low(): void
    {
        config([
            'cache.default' => 'array',
            'angelone.atr_period' => 2,
            'angelone.supertrend_multiplier' => 0.2,
            'angelone.paper_lots' => 1,
        ]);
        Cache::flush();
        $history = [
            'CE_TOKEN' => $this->bullishCandles(),
            'PE_TOKEN' => $this->flatCandles(),
        ];
        $angelOne = $this->createMock(AngelOneClient::class);
        $angelOne->method('isRateLimited')->willReturn(false);
        $angelOne->expects($this->exactly(2))
            ->method('candles')
            ->with($this->anything(), $this->anything(), $this->anything(), 'ONE_MINUTE')
            ->willReturnCallback(
                fn (string $token): array => $history[$token],
            );
        $strategy = new AtmOptionSupertrendStrategy($angelOne, new HeikinAshiSupertrend);
        $strategy->setAtmOptions(
            $this->atmOptions(),
            CarbonImmutable::parse('2026-11-17 09:19:00', 'Asia/Kolkata'),
        );
        $optionStatus = Cache::get('angelone.atm_options_1m.status');
        $this->assertSame('green', $optionStatus['ce']['direction']);
        $this->assertGreaterThan(0, $optionStatus['ce']['supertrend_price']);
        $this->assertSame(65, $optionStatus['ce']['lot_size']);

        $strategy->processTick('CE_TOKEN', 103.0, CarbonImmutable::parse('2026-11-17 09:19:05', 'Asia/Kolkata'));
        $strategy->processTick('PE_TOKEN', 100.0, CarbonImmutable::parse('2026-11-17 09:19:05', 'Asia/Kolkata'));
        $strategy->processTick('CE_TOKEN', 70.0, CarbonImmutable::parse('2026-11-17 09:19:30', 'Asia/Kolkata'));
        $strategy->processTick('PE_TOKEN', 102.0, CarbonImmutable::parse('2026-11-17 09:19:59', 'Asia/Kolkata'));

        $waiting = $strategy->processTick('CE_TOKEN', 70.0, CarbonImmutable::parse('2026-11-17 09:20:00', 'Asia/Kolkata'));
        $this->assertSame('waiting_for_entry', $waiting['status']);
        $this->assertDatabaseCount('paper_trades', 0);

        $strategy->processTick('PE_TOKEN', 102.0, CarbonImmutable::parse('2026-11-17 09:20:00', 'Asia/Kolkata'));
        $strategy->processTick('CE_TOKEN', 68.0, CarbonImmutable::parse('2026-11-17 09:20:30', 'Asia/Kolkata'));
        $entry = $strategy->processTick(
            'CE_TOKEN',
            68.0,
            CarbonImmutable::parse('2026-11-17 09:21:00', 'Asia/Kolkata'),
            25500.0,
        );

        $this->assertSame('entry', $entry['status']);
        $this->assertSame('CE', $entry['option_type']);
        $this->assertDatabaseHas('paper_trades', [
            'strategy' => PaperTrade::STRATEGY_ATM_OPTIONS_1M,
            'direction' => 'CE',
            'symbol' => 'NIFTY26NOV2625500CE',
            'entry_price' => 68,
            'entry_futures_price' => 25500,
            'quantity' => 65,
            'status' => 'open',
        ]);
    }

    public function test_it_exits_only_when_the_held_option_flips_from_red_to_green(): void
    {
        config([
            'cache.default' => 'array',
            'angelone.atr_period' => 2,
            'angelone.supertrend_multiplier' => 0.2,
        ]);
        Cache::flush();
        $trade = PaperTrade::query()->create([
            'strategy' => PaperTrade::STRATEGY_ATM_OPTIONS_1M,
            'direction' => 'CE',
            'symbol' => 'NIFTY26NOV2625500CE',
            'token' => 'CE_TOKEN',
            'expiry' => '2026-11-26',
            'strike' => 25500,
            'quantity' => 50,
            'entry_price' => 100,
            'signal_time' => '2026-11-17 09:18:00',
            'entry_time' => '2026-11-17 09:19:00',
            'status' => 'open',
        ]);
        $history = [
            'CE_TOKEN' => $this->flatCandles(),
            'PE_TOKEN' => $this->flatCandles(),
        ];
        $angelOne = $this->createMock(AngelOneClient::class);
        $angelOne->method('isRateLimited')->willReturn(false);
        $angelOne->expects($this->exactly(2))
            ->method('candles')
            ->with($this->anything(), $this->anything(), $this->anything(), 'ONE_MINUTE')
            ->willReturnCallback(
                fn (string $token): array => $history[$token],
            );
        $strategy = new AtmOptionSupertrendStrategy($angelOne, new HeikinAshiSupertrend);
        $strategy->setAtmOptions(
            $this->atmOptions(),
            CarbonImmutable::parse('2026-11-17 09:19:00', 'Asia/Kolkata'),
        );
        $strategy->processTick('PE_TOKEN', 100.0, CarbonImmutable::parse('2026-11-17 09:19:05', 'Asia/Kolkata'));
        $strategy->processTick('PE_TOKEN', 110.0, CarbonImmutable::parse('2026-11-17 09:19:59', 'Asia/Kolkata'));
        $otherOption = $strategy->processTick(
            'PE_TOKEN',
            110.0,
            CarbonImmutable::parse('2026-11-17 09:20:00', 'Asia/Kolkata'),
        );
        $this->assertSame('position_open', $otherOption['status']);
        $this->assertDatabaseHas('paper_trades', ['id' => $trade->id, 'status' => 'open']);

        $strategy->processTick('CE_TOKEN', 100.0, CarbonImmutable::parse('2026-11-17 09:19:05', 'Asia/Kolkata'));
        $strategy->processTick('CE_TOKEN', 110.0, CarbonImmutable::parse('2026-11-17 09:19:59', 'Asia/Kolkata'));
        $exit = $strategy->processTick(
            'CE_TOKEN',
            110.0,
            CarbonImmutable::parse('2026-11-17 09:20:00', 'Asia/Kolkata'),
            25525.0,
        );

        $this->assertSame('exit', $exit['status']);
        $this->assertDatabaseHas('paper_trades', [
            'id' => $trade->id,
            'status' => 'closed',
            'exit_price' => 110,
            'exit_futures_price' => 25525,
            'realized_pnl' => -500,
            'exit_reason' => 'Held option Supertrend flipped red to green on a 1-minute candle close',
        ]);
    }

    public function test_it_uses_cached_previous_session_history_to_trade_a_flip_on_the_first_minute(): void
    {
        config([
            'cache.default' => 'array',
            'angelone.atr_period' => 10,
            'angelone.supertrend_multiplier' => 3.0,
            'angelone.paper_lots' => 1,
        ]);
        Cache::flush();
        $previousSessionCandles = [];

        for ($index = 0; $index < 12; $index++) {
            $previousSessionCandles[] = match ($index) {
                10 => [
                    CarbonImmutable::parse('2026-11-24 15:10:00', 'Asia/Kolkata')
                        ->addMinutes($index)
                        ->toIso8601String(),
                    100, 201, 99, 200, 0,
                ],
                11 => [
                    CarbonImmutable::parse('2026-11-24 15:10:00', 'Asia/Kolkata')
                        ->addMinutes($index)
                        ->toIso8601String(),
                    200, 201, 199, 200, 0,
                ],
                default => [
                    CarbonImmutable::parse('2026-11-24 15:10:00', 'Asia/Kolkata')
                        ->addMinutes($index)
                        ->toIso8601String(),
                    100, 101, 99, 100, 0,
                ],
            };
        }
        foreach (['CE_TOKEN', 'PE_TOKEN'] as $token) {
            Cache::put(
                'angelone.atm_options_1m.candles.'.hash('sha256', $token),
                $previousSessionCandles,
                now()->addDays(8),
            );
        }

        $angelOne = $this->createMock(AngelOneClient::class);
        $angelOne->method('isRateLimited')->willReturn(true);
        $angelOne->expects($this->never())->method('candles');
        $strategy = new AtmOptionSupertrendStrategy($angelOne, new HeikinAshiSupertrend);
        $strategy->setAtmOptions(
            $this->atmOptions(),
            CarbonImmutable::parse('2026-11-25 09:15:00', 'Asia/Kolkata'),
        );

        $status = Cache::get('angelone.atm_options_1m.status');
        $this->assertSame(12, $status['ce']['candle_count']);
        $this->assertTrue($status['ce']['ready']);
        $this->assertSame('green', $status['ce']['direction']);

        $strategy->processTick('CE_TOKEN', 200.0, CarbonImmutable::parse('2026-11-25 09:15:10', 'Asia/Kolkata'));
        $strategy->processTick('CE_TOKEN', 70.0, CarbonImmutable::parse('2026-11-25 09:15:59', 'Asia/Kolkata'));
        $entry = $strategy->processTick(
            'CE_TOKEN',
            70.0,
            CarbonImmutable::parse('2026-11-25 09:16:00', 'Asia/Kolkata'),
            25785.75,
        );

        $this->assertSame('entry', $entry['status']);
        $this->assertSame('CE', $entry['option_type']);
        $this->assertDatabaseHas('paper_trades', [
            'strategy' => PaperTrade::STRATEGY_ATM_OPTIONS_1M,
            'direction' => 'CE',
            'entry_price' => 70,
            'signal_time' => '2026-11-25 09:15:00',
            'entry_time' => '2026-11-25 09:16:00',
            'status' => 'open',
        ]);
    }

    public function test_it_uses_the_shared_history_window_for_atm_call_and_put_supertrend(): void
    {
        config([
            'cache.default' => 'array',
            'angelone.atr_period' => 10,
            'angelone.supertrend_multiplier' => 3.0,
        ]);
        Cache::flush();
        $callCandles = [];

        for ($index = 0; $index < 50; $index++) {
            $open = 100 + ($index * 2);
            $callCandles[] = [
                CarbonImmutable::parse('2026-11-25 11:00:00', 'Asia/Kolkata')
                    ->addMinutes($index)
                    ->toIso8601String(),
                $open,
                $open + 2,
                $open - 1,
                $open + 1,
                0,
            ];
        }

        $putCandles = array_slice($callCandles, 17);
        Cache::put(
            'angelone.atm_options_1m.candles.'.hash('sha256', 'CE_TOKEN'),
            $callCandles,
            now()->addDays(8),
        );
        Cache::put(
            'angelone.atm_options_1m.candles.'.hash('sha256', 'PE_TOKEN'),
            $putCandles,
            now()->addDays(8),
        );

        $angelOne = $this->createMock(AngelOneClient::class);
        $angelOne->expects($this->never())->method('candles');
        $strategy = new AtmOptionSupertrendStrategy($angelOne, new HeikinAshiSupertrend);
        $strategy->setAtmOptions(
            $this->atmOptions(),
            CarbonImmutable::parse('2026-11-25 11:50:00', 'Asia/Kolkata'),
        );

        $status = Cache::get('angelone.atm_options_1m.status');
        $this->assertSame(33, $status['ce']['candle_count']);
        $this->assertSame(33, $status['pe']['candle_count']);
        $this->assertSame($status['ce']['direction'], $status['pe']['direction']);
        $this->assertSame($status['ce']['supertrend_price'], $status['pe']['supertrend_price']);
    }

    public function test_it_refreshes_a_capped_legacy_cache_and_keeps_the_full_history_window(): void
    {
        config([
            'cache.default' => 'array',
            'angelone.atr_period' => 10,
            'angelone.supertrend_multiplier' => 3.0,
        ]);
        Cache::flush();
        $history = $this->tradingCandles(600);
        $cachedHistory = array_slice($history, -500);
        $historyByToken = [
            'CE_TOKEN' => $history,
            'PE_TOKEN' => $history,
        ];

        foreach (array_keys($historyByToken) as $token) {
            Cache::put(
                'angelone.atm_options_1m.candles.'.hash('sha256', $token),
                $cachedHistory,
                now()->addDays(8),
            );
        }

        $angelOne = $this->createMock(AngelOneClient::class);
        $angelOne->method('isRateLimited')->willReturn(false);
        $angelOne->expects($this->exactly(2))
            ->method('candles')
            ->with($this->anything(), $this->anything(), $this->anything(), 'ONE_MINUTE')
            ->willReturnCallback(fn (string $token): array => $historyByToken[$token]);
        $strategy = new AtmOptionSupertrendStrategy($angelOne, new HeikinAshiSupertrend);

        $strategy->setAtmOptions(
            $this->atmOptions(),
            CarbonImmutable::parse('2026-11-18 13:00:00', 'Asia/Kolkata'),
        );

        $status = Cache::get('angelone.atm_options_1m.status');
        $this->assertSame(600, $status['ce']['candle_count']);
        $this->assertSame(600, $status['pe']['candle_count']);
        $this->assertTrue($status['ce']['ready']);
        $this->assertTrue($status['pe']['ready']);
    }

    /**
     * @return array{strike: int, expiry: CarbonImmutable, ce: array<string, mixed>, pe: array<string, mixed>}
     */
    private function atmOptions(): array
    {
        return [
            'strike' => 25500,
            'expiry' => CarbonImmutable::parse('2026-11-26', 'Asia/Kolkata'),
            'ce' => [
                'token' => 'CE_TOKEN',
                'symbol' => 'NIFTY26NOV2625500CE',
                'lotsize' => 65,
            ],
            'pe' => [
                'token' => 'PE_TOKEN',
                'symbol' => 'NIFTY26NOV2625500PE',
                'lotsize' => 65,
            ],
        ];
    }

    /**
     * @return list<array<int, string|int|float|null>>
     */
    private function bullishCandles(): array
    {
        return [
            ['2026-11-17T09:15:00+05:30', 100, 101, 99, 100],
            ['2026-11-17T09:16:00+05:30', 100, 102, 99, 101],
            ['2026-11-17T09:17:00+05:30', 101, 103, 100, 102],
            ['2026-11-17T09:18:00+05:30', 102, 104, 101, 103],
        ];
    }

    /**
     * @return list<array<int, string|int|float|null>>
     */
    private function flatCandles(): array
    {
        return [
            ['2026-11-17T09:15:00+05:30', 100, 101, 99, 100],
            ['2026-11-17T09:16:00+05:30', 100, 101, 99, 100],
            ['2026-11-17T09:17:00+05:30', 100, 101, 99, 100],
            ['2026-11-17T09:18:00+05:30', 100, 101, 99, 100],
        ];
    }

    /**
     * @return list<array<int, string|int|float|null>>
     */
    private function tradingCandles(int $count): array
    {
        $candles = [];
        $candleTime = CarbonImmutable::parse('2026-11-17 09:15:00', 'Asia/Kolkata');

        for ($index = 0; $index < $count; $index++) {
            if ($candleTime->format('H:i') >= '15:30') {
                $candleTime = $candleTime->addDay()->setTime(9, 15);
            }

            $close = 100 + ($index / 10);
            $candles[] = [
                $candleTime->toIso8601String(),
                $close,
                $close + 1,
                $close - 1,
                $close,
                0,
            ];
            $candleTime = $candleTime->addMinute();
        }

        return $candles;
    }
}
