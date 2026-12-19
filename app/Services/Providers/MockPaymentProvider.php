<?php

declare(strict_types=1);

namespace App\Services\Providers;

use App\DTO\DepositWebhookData;
use App\Interfaces\Providers\PaymentProviderI;
use App\Rules\Amount;
use Illuminate\Http\Request;

final class MockPaymentProvider implements PaymentProviderI
{
    public function verifyWebhook(Request $request): bool
    {
        $secret = (string) config('demo.mock_payment.webhook_secret');
        $signature = (string) $request->header('X-Signature');

        if ($secret === '' || $signature === '') {
            return false;
        }

        return hash_equals(hash_hmac('sha512', $request->getContent(), $secret), $signature);
    }

    public function parseWebhook(Request $request): DepositWebhookData
    {
        $data = $request->validate([
            'data.reference' => ['required', 'string', 'max:255'],
            'data.amount' => ['required', new Amount],
            'data.status' => ['required', 'string'],
            'data.customer.email' => ['required', 'email'],
        ])['data'];

        return new DepositWebhookData(
            provider: 'mock',
            providerReference: $data['reference'],
            customerEmail: $data['customer']['email'],
            amount: (int) $data['amount'],
            successful: $data['status'] === 'success',
            payload: $request->all(),
        );
    }
}
