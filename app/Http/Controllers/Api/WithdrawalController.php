<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Enums\TransactionStatus;
use App\Http\Requests\WithdrawalRequest;
use App\Http\Resources\WithdrawalResource;
use App\Services\WithdrawalService;
use Illuminate\Http\JsonResponse;

final class WithdrawalController extends BaseController
{
    public function store(WithdrawalRequest $request, WithdrawalService $withdrawals): JsonResponse
    {
        $withdrawal = $withdrawals->withdraw(
            wallet: $this->getUser()->wallet,
            idempotencyKey: $request->validated('idempotency_key'),
            amount: $request->integer('amount'),
            bankCode: $request->validated('bank_code'),
            accountNumber: $request->validated('account_number'),
        );

        [$message, $status] = match ($withdrawal->status) {
            TransactionStatus::Success => ['Withdrawal successful.', 201],
            TransactionStatus::Pending => ['Withdrawal is being processed.', 202],
            TransactionStatus::Failed => ['Withdrawal failed. Your wallet has been refunded.', 422],
        };

        return $this->response($message, new WithdrawalResource($withdrawal), $status);
    }
}
