<?php

use App\Http\Controllers\MarketIntelligenceController;
use App\Http\Controllers\PaperTradingController;
use App\Http\Controllers\PreviousDayBreakBacktestController;
use App\Http\Controllers\RsiBacktestController;
use Illuminate\Support\Facades\Route;

Route::get('/', [PaperTradingController::class, 'index'])->name('dashboard');
Route::get('/dashboard/data', [PaperTradingController::class, 'dashboard'])->name('dashboard.data');
Route::get('/dashboard/stock-screener', [PaperTradingController::class, 'stockScreener'])->name('stock-screener.data');
Route::get('/dashboard/stock-screener.csv', [PaperTradingController::class, 'stockScreenerCsv'])->name('stock-screener.csv');
Route::get('/dashboard/fno-arbitrage', [PaperTradingController::class, 'fnoArbitrage'])->name('fno-arbitrage.data');
Route::get('/dashboard/market-intelligence', [MarketIntelligenceController::class, 'summary'])->name('market-intelligence.summary');
Route::get('/dashboard/option-chain/options', [MarketIntelligenceController::class, 'optionMetadata'])->name('market-intelligence.options');
Route::get('/dashboard/option-chain', [MarketIntelligenceController::class, 'optionChain'])->name('market-intelligence.option-chain');
Route::get('/dashboard/option-chain/history', [MarketIntelligenceController::class, 'optionChainHistory'])->name('market-intelligence.option-chain.history');
Route::get('/dashboard/option-chain/backtest', [MarketIntelligenceController::class, 'optionChainBacktest'])->name('market-intelligence.option-chain.backtest');
Route::get('/dashboard/rsi/instruments', [RsiBacktestController::class, 'instruments'])->middleware('throttle:10,1')->name('rsi-backtest.instruments');
Route::get('/dashboard/rsi/backtest', [RsiBacktestController::class, 'index'])->middleware('throttle:10,1')->name('rsi-backtest');
Route::get('/dashboard/rsi/backtest.csv', [RsiBacktestController::class, 'export'])->middleware('throttle:10,1')->name('rsi-backtest.export');
Route::get('/dashboard/previous-day-break/instruments', [PreviousDayBreakBacktestController::class, 'instruments'])->middleware('throttle:10,1')->name('previous-day-break.instruments');
Route::get('/dashboard/previous-day-break/backtest', [PreviousDayBreakBacktestController::class, 'index'])->middleware('throttle:10,1')->name('previous-day-break');
Route::get('/dashboard/previous-day-break/backtest.csv', [PreviousDayBreakBacktestController::class, 'export'])->middleware('throttle:10,1')->name('previous-day-break.export');
Route::get('/dashboard/previous-period-break/backtest', [PreviousDayBreakBacktestController::class, 'periodIndex'])->middleware('throttle:10,1')->name('previous-period-break');
Route::get('/dashboard/previous-period-break/backtest.csv', [PreviousDayBreakBacktestController::class, 'periodExport'])->middleware('throttle:10,1')->name('previous-period-break.export');
Route::get('/dashboard/orb/backtest', [PreviousDayBreakBacktestController::class, 'orbIndex'])->middleware('throttle:10,1')->name('orb-backtest');
Route::get('/dashboard/orb/backtest.csv', [PreviousDayBreakBacktestController::class, 'orbExport'])->middleware('throttle:10,1')->name('orb-backtest.export');
