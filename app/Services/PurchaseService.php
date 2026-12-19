<?php

declare(strict_types=1);

namespace App\Services;

use App\DTO\SupplierResult;
use App\DTO\SupplierWebhookData;
use App\Enums\BalanceType;
use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Exceptions\SupplierTimeoutException;
use App\Models\Purchase;
use App\Models\Wallet;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

final class PurchaseService
{
    public function __construct(
        private readonly WalletService $walletService,
        private readonly ProviderResolver $providers,
    ) {}

    /**
     * Replays return the purchase already made with the same idempotency key.
     */
    public function purchase(Wallet $wallet, string $idempotencyKey, string $productCode, int $amount, string $recipient): Purchase
    {
        $existing = $this->findByKey($wallet, $idempotencyKey);

        if ($existing) {
            return $existing;
        }

        $supplierName = config('providers.default_supplier');
        $supplier = $this->providers->supplier($supplierName);

        try {
            $purchase = $this->walletService->debitPurchase(new Purchase([
                'wallet_id' => $wallet->id,
                'idempotency_key' => $idempotencyKey,
                'supplier' => $supplierName,
                'product_code' => $productCode,
                'product_name' => $supplier->products()[$productCode]['name'],
                'recipient' => $recipient,
                'amount' => $amount,
            ]));
        } catch (UniqueConstraintViolationException) {
            return $this->findByKey($wallet, $idempotencyKey);
        }

        try {
            $result = $supplier->purchase($purchase);
        } catch (SupplierTimeoutException) {
            return $this->markPending($purchase, 'supplier_timeout');
        } catch (Throwable $e) {
            Log::error('Supplier purchase call failed', ['reference' => $purchase->reference, 'error' => $e->getMessage()]);

            return $this->markPending($purchase, 'supplier_error');
        }

        return $this->settle($purchase, $result);
    }

    public function applyWebhook(SupplierWebhookData $data): ?Purchase
    {
        $purchase = Purchase::where('supplier', $data->supplier)->where('reference', $data->purchaseReference)->first();

        if (! $purchase) {
            Log::warning('Supplier webhook for unknown purchase', ['supplier' => $data->supplier, 'reference' => $data->purchaseReference]);

            return null;
        }

        return $this->settle($purchase, $data->result);
    }

    public function requery(Purchase $purchase): Purchase
    {
        try {
            $result = $this->providers->supplier($purchase->supplier)->requery($purchase);
        } catch (SupplierTimeoutException) {
            return $purchase;
        }

        return $this->settle($purchase, $result);
    }

    /**
     * Applies a supplier outcome once. Late or repeated outcomes for a settled purchase are ignored.
     */
    public function settle(Purchase $purchase, SupplierResult $result): Purchase
    {
        $supplierFields = array_filter(['supplier_reference' => $result->supplierReference]);

        match ($result->status) {
            TransactionStatus::Success => $this->transition($purchase, TransactionStatus::Success, [...$supplierFields, 'reason' => null]),
            TransactionStatus::Failed => $this->failAndRefund($purchase, [...$supplierFields, 'reason' => $result->message ?? 'supplier_failed']),
            TransactionStatus::Pending => $this->markPending($purchase, 'supplier_pending', $supplierFields),
        };

        return $purchase->refresh();
    }

    private function failAndRefund(Purchase $purchase, array $attributes): void
    {
        DB::transaction(function () use ($purchase, $attributes) {
            if (! $this->transition($purchase, TransactionStatus::Failed, $attributes)) {
                return;
            }

            $description = "Refund: {$purchase->product_name}";

            if ($purchase->bonus_amount > 0) {
                $this->walletService->credit($purchase->wallet, BalanceType::Bonus, $purchase->bonus_amount, TransactionType::PurchaseRefund, $description, $purchase);
            }

            if ($purchase->cash_amount > 0) {
                $this->walletService->credit($purchase->wallet, BalanceType::Cash, $purchase->cash_amount, TransactionType::PurchaseRefund, $description, $purchase);
            }
        });
    }

    private function markPending(Purchase $purchase, string $reason, array $attributes = []): Purchase
    {
        Purchase::whereKey($purchase->id)
            ->where('status', TransactionStatus::Pending)
            ->update([...$attributes, 'reason' => $reason]);

        return $purchase->refresh();
    }

    private function transition(Purchase $purchase, TransactionStatus $to, array $attributes = []): bool
    {
        return Purchase::whereKey($purchase->id)
            ->whereIn('status', TransactionStatus::sourcesFor($to))
            ->update([...$attributes, 'status' => $to]) === 1;
    }

    private function findByKey(Wallet $wallet, string $idempotencyKey): ?Purchase
    {
        return Purchase::where('wallet_id', $wallet->id)->where('idempotency_key', $idempotencyKey)->first();
    }
}
