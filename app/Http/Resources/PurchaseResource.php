<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Purchase;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Purchase */
final class PurchaseResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'reference' => $this->reference,
            'product_code' => $this->product_code,
            'product_name' => $this->product_name,
            'recipient' => $this->recipient,
            'amount' => $this->amount,
            'bonus_amount' => $this->bonus_amount,
            'cash_amount' => $this->cash_amount,
            'status' => $this->status,
            'reason' => $this->reason,
            'created_at' => $this->created_at,
        ];
    }
}
