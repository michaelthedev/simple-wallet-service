<?php

use App\Http\Controllers\Api\PurchaseController;
use App\Http\Controllers\Api\WalletController;
use App\Http\Controllers\Api\Webhook\PaymentWebhookController;
use App\Http\Controllers\Api\Webhook\SupplierWebhookController;
use App\Http\Controllers\Api\WithdrawalController;
use Illuminate\Support\Facades\Route;

Route::post('webhooks/payments/{provider}', PaymentWebhookController::class);
Route::post('webhooks/suppliers/{supplier}', SupplierWebhookController::class);

Route::middleware('auth:sanctum')->group(function () {
    Route::post('purchases', [PurchaseController::class, 'store']);
    Route::post('withdrawals', [WithdrawalController::class, 'store']);

    Route::get('wallet', [WalletController::class, 'show']);
    Route::get('wallet/transactions', [WalletController::class, 'transactions']);
});
