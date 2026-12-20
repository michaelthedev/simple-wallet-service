<?php

declare(strict_types=1);

namespace App\Services\Providers;

use App\DTO\ProviderResult;
use App\DTO\SupplierWebhookData;
use App\Enums\TransactionStatus;
use App\Exceptions\SupplierTimeoutException;
use App\Interfaces\Providers\SupplierProviderI;
use App\Models\Purchase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * The outcome is picked by recipient (see demo.mock_supplier.outcomes); anything else succeeds.
 * A timed-out order is still delivered on the mock's side, so a later requery reports success.
 */
final class MockSupplier implements SupplierProviderI
{
    public function products(): array
    {
        return config('demo.mock_supplier.products');
    }

    public function purchase(Purchase $purchase): ProviderResult
    {
        $outcome = config("demo.mock_supplier.outcomes.{$purchase->recipient}", 'success');
        $supplierReference = 'MOCK-'.Str::upper(Str::random(12));

        $state = match ($outcome) {
            'failed' => TransactionStatus::Failed,
            'pending' => TransactionStatus::Pending,
            default => TransactionStatus::Success,
        };

        Cache::put($this->cacheKey($purchase), ['status' => $state->value, 'supplier_reference' => $supplierReference], now()->addDay());

        if ($outcome === 'timeout') {
            throw new SupplierTimeoutException('Mock supplier did not respond in time.');
        }

        return new ProviderResult($state, $supplierReference, $state === TransactionStatus::Failed ? 'Recipient not eligible for this product.' : null);
    }

    public function requery(Purchase $purchase): ProviderResult
    {
        $state = Cache::get($this->cacheKey($purchase));

        if (! $state) {
            return new ProviderResult(TransactionStatus::Failed, message: 'Order not found at supplier.');
        }

        return new ProviderResult(TransactionStatus::from($state['status']), $state['supplier_reference']);
    }

    public function verifyWebhook(Request $request): bool
    {
        $secret = config('demo.mock_supplier.webhook_secret');
        $signature = $request->header('X-Signature');

        if (! $secret || ! $signature) {
            return false;
        }

        return hash_equals(hash_hmac('sha512', $request->getContent(), $secret), $signature);
    }

    public function parseWebhook(Request $request): SupplierWebhookData
    {
        $data = $request->validate([
            'data.reference' => ['required', 'string'],
            'data.status' => ['required', Rule::enum(TransactionStatus::class)],
            'data.supplier_reference' => ['nullable', 'string', 'max:255'],
            'data.message' => ['nullable', 'string', 'max:255'],
        ])['data'];

        return new SupplierWebhookData(
            supplier: 'mock',
            purchaseReference: $data['reference'],
            result: new ProviderResult(
                TransactionStatus::from($data['status']),
                $data['supplier_reference'] ?? null,
                $data['message'] ?? null,
            ),
        );
    }

    public function verifyTransaction(SupplierWebhookData $data): SupplierWebhookData
    {
        return $data;
    }

    private function cacheKey(Purchase $purchase): string
    {
        return "mock_supplier:order:{$purchase->reference}";
    }
}
