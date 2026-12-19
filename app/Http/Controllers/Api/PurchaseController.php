<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Enums\TransactionStatus;
use App\Http\Requests\PurchaseRequest;
use App\Http\Resources\PurchaseResource;
use App\Services\PurchaseService;
use Illuminate\Http\JsonResponse;

final class PurchaseController extends BaseController
{
    public function store(PurchaseRequest $request, PurchaseService $purchases): JsonResponse
    {
        $purchase = $purchases->purchase(
            wallet: $this->getUser()->wallet,
            idempotencyKey: $request->validated('idempotency_key'),
            productCode: $request->validated('product_code'),
            amount: $request->integer('amount'),
            recipient: $request->validated('recipient'),
        );

        [$message, $status] = match ($purchase->status) {
            TransactionStatus::Success => ['Purchase successful.', 201],
            TransactionStatus::Pending => ['Purchase is being processed.', 202],
            TransactionStatus::Failed => ['Purchase failed. Your wallet has been refunded.', 422],
        };

        return $this->response($message, new PurchaseResource($purchase), $status);
    }
}
