<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Enums\TransactionStatus;
use App\Models\WalletTransaction;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin WalletTransaction */
final class WalletTransactionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $source = $this->purchase ?? $this->withdrawal ?? $this->deposit;

        return [
            'reference' => $this->reference,
            'type' => $this->type,
            'direction' => $this->type->isCredit() ? 'credit' : 'debit',
            'balance_type' => $this->balance_type,
            'amount' => $this->amount,
            'amount_formatted' => format_naira($this->amount),
            'balance_after' => $this->balance_after,
            'balance_after_formatted' => format_naira($this->balance_after),
            'status' => $this->status(),
            'description' => $this->description,
            'source_reference' => $source?->reference,
            'created_at' => $this->created_at,
        ];
    }

    /**
     * Credits (including refunds) are complete once written; a debit shows the outcome of the operation it paid for.
     */
    private function status(): TransactionStatus
    {
        if ($this->type->isCredit()) {
            return TransactionStatus::Success;
        }

        return $this->purchase?->status ?? $this->withdrawal?->status ?? TransactionStatus::Success;
    }
}
