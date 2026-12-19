<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Withdrawal;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Withdrawal */
final class WithdrawalResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'reference' => $this->reference,
            'amount' => $this->amount,
            'bank_code' => $this->bank_code,
            'account_number' => $this->account_number,
            'status' => $this->status,
            'reason' => $this->reason,
            'created_at' => $this->created_at,
        ];
    }
}
