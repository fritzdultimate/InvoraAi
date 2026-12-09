<?php

use App\Http\Controllers\CardPaymentWebhookController;
use App\Http\Controllers\NowPaymentsController;
use App\Http\Controllers\NowPaymentsXController;
use App\Http\Controllers\TradeController;
use Illuminate\Support\Facades\Route;

Route::post('/webhooks/nowpayments', [NowPaymentsController::class, 'webhook'])->name('webhooks.nowpayments');
Route::post('/webhooks/nowpayments/cards', CardPaymentWebhookController::class)->name('webhooks.nowpayments.cards');
Route::post('/webhooks/x/nowpayments', [NowPaymentsXController::class, 'webhook'])->name('webhookx.nowpayments');

Route::get('/trading/status', [TradeController::class, 'getTradingStatus'])
    ->name('trading.status');
 
Route::get('/trading/funding-window', [TradeController::class, 'checkFundingWindow'])
    ->name('trading.funding-window');

Route::prefix('v1')->group(base_path('routes/api_v1.php'));
