<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Resources\WalletTransactionResource;
use Illuminate\Http\JsonResponse;

final class WalletController extends BaseController
{
    public function show(): JsonResponse
    {
        $wallet = $this->getUser()->wallet;

        return $this->response('Wallet balance', [
            'cash_balance' => $wallet->cash_balance,
            'cash_balance_formatted' => format_naira($wallet->cash_balance),
            'bonus_balance' => $wallet->bonus_balance,
            'bonus_balance_formatted' => format_naira($wallet->bonus_balance),
        ]);
    }

    public function transactions(): JsonResponse
    {
        $transactions = $this->getUser()->wallet->transactions()
            ->with(['purchase', 'withdrawal', 'deposit'])
            ->orderByDesc('id')
            ->paginate(20);

        return $this->response('Wallet transactions', [
            'transactions' => WalletTransactionResource::collection($transactions->items()),
            'pagination' => [
                'current_page' => $transactions->currentPage(),
                'per_page' => $transactions->perPage(),
                'total' => $transactions->total(),
                'last_page' => $transactions->lastPage(),
            ],
        ]);
    }
}
