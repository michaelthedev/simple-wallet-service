<?php

declare(strict_types=1);

namespace App\Interfaces\Providers;

use App\DTO\DepositWebhookData;
use Illuminate\Http\Request;

interface PaymentProviderI
{
    public function verifyWebhook(Request $request): bool;

    public function parseWebhook(Request $request): DepositWebhookData;

    public function verifyTransaction(DepositWebhookData $data): DepositWebhookData;
}
