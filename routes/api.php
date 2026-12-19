<?php

use App\Http\Controllers\Api\Webhook\PaymentWebhookController;
use Illuminate\Support\Facades\Route;

Route::post('webhooks/payments/{provider}', PaymentWebhookController::class);

Route::middleware('auth:sanctum')->group(function () {
    //
});
