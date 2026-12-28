<?php

namespace App\Http\Controllers;

use App\Models\PaperAlert;
use App\Models\PaperTrade;
use App\Services\AngelOneClient;
use App\Services\FiveMinuteCandleAggregator;
use App\Services\FnoArbitrageScanner;
use App\Services\PreviousDayBreakBacktest;
use App\Services\RsiBacktest;
use App\Services\StockScreener;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PaperTradingController extends Controller
{
    public function index(AngelOneClient $angelOne): View
    {
        return view('dashboard', [
            'isConfigured' => $angelOne->isConfigured(),
            'settings' => [
                'timeframe' => FiveMinuteCandleAggregator::INTERVAL_MINUTES.'-minute',
                'atrPeriod' => config('angelone.atr_period'),
                'multiplier' => config('angelone.supertrend_multiplier'),
                'referenceOffset' => config('angelone.reference_offset_percent'),
                'paperLots' => config('angelone.paper_lots'),
            ],
            'rsiTimeframeGroups' => RsiBacktest::TIMEFRAME_GROUPS,
            'previousDayBreakTimeframeGroups' => PreviousDayBreakBacktest::TIMEFRAME_GROUPS,
            'previousDayBreakGapStopLimit' => PreviousDayBreakBacktest::MAX_GAP_STOP_POINTS,
        ]);
    }

    public function dashboard(AngelOneClient $angelOne): JsonResponse
    {
        return response()->json([
            'configured' => $angelOne->isConfigured(),
            'snapshot' => Cache::get('angelone.latest_snapshot'),
            'last_scan_at' => Cache::get('angelone.last_scan_at'),
            'stream_status' => Cache::get('angelone.stream.status'),
            'option_strategy' => Cache::get('angelone.atm_options_1m.status'),
            'flip_events' => Cache::get('angelone.flip_events', []),
            'alerts' => PaperAlert::query()->latest('signal_time')->limit(20)->get(),
            'trades' => PaperTrade::query()->latest('signal_time')->limit(20)->get(),
            'open_trades' => PaperTrade::query()->where('status', 'open')->latest('signal_time')->get(),
            'open_trade' => PaperTrade::query()->where('status', 'open')->latest('signal_time')->first(),
            'realized_pnl' => (float) PaperTrade::query()->where('status', 'closed')->sum('realized_pnl'),
            'realized_pnl_by_strategy' => PaperTrade::query()
                ->where('status', 'closed')
                ->selectRaw('strategy, SUM(realized_pnl) as realized_pnl')
                ->groupBy('strategy')
                ->get()
                ->mapWithKeys(fn (PaperTrade $trade): array => [$trade->strategy => (float) $trade->realized_pnl]),
        ]);
    }

    public function stockScreener(StockScreener $screener): JsonResponse
    {
        $timeframe = (string) request('timeframe', 'daily');
        $limit = min(500, max(1, (int) request('limit', 100)));

        try {
            return response()->json($screener->scan($timeframe, $limit));
        } catch (RuntimeException $exception) {
            return response()->json([
                'status' => 'error',
                'timeframe' => $timeframe,
                'scanned' => 0,
                'matches' => [],
                'errors' => 0,
                'message' => $exception->getMessage(),
            ], 422);
        }
    }

    public function fnoArbitrage(FnoArbitrageScanner $scanner): JsonResponse
    {
        $threshold = (float) request('threshold', 1);
        $threshold = max(0, min(100, $threshold));
        $expiryCount = (int) request('expiry_count', 2);
        $expiryCount = max(1, min(2, $expiryCount));

        try {
            return response()->json($scanner->scan($threshold, $expiryCount));
        } catch (RuntimeException $exception) {
            return response()->json([
                'status' => 'error',
                'scanned' => 0,
                'matches' => [],
                'threshold_percent' => $threshold,
                'sampled_at' => now()->toIso8601String(),
                'rate_limited' => false,
                'errors' => 0,
                'message' => $exception->getMessage(),
            ], 422);
        }
    }

    public function stockScreenerCsv(StockScreener $screener): JsonResponse|StreamedResponse
    {
        $timeframe = (string) request('timeframe', 'daily');
        $limit = min(500, max(1, (int) request('limit', 100)));

        try {
            $result = $screener->scan($timeframe, $limit);
        } catch (RuntimeException $exception) {
            return response()->json([
                'status' => 'error',
                'message' => $exception->getMessage(),
            ], 422);
        }

        return response()->streamDownload(function () use ($result): void {
            $handle = fopen('php://output', 'wb');

            if ($handle === false) {
                return;
            }

            fputcsv($handle, ['Symbol', 'Close', 'Momentum %', 'Volatility %', 'Volume Ratio', 'Supertrend', 'Score']);

            foreach ($result['matches'] as $match) {
                fputcsv($handle, [
                    $match['symbol'],
                    $match['close'],
                    $match['momentum_pct'],
                    $match['volatility_pct'],
                    $match['volume_ratio'],
                    $match['supertrend'],
                    $match['score'],
                ]);
            }

            fclose($handle);
        }, "nse-stock-screener-{$timeframe}.csv", [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
