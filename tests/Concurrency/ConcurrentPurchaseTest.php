<?php

use App\DTO\ProviderResult;
use App\Enums\BalanceType;
use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Models\Purchase;
use App\Models\User;
use App\Models\Wallet;
use App\Services\PurchaseService;
use App\Services\WalletService;

function walletWithCash(int $cash): Wallet
{
    $wallet = User::factory()->create()->wallet;
    app(WalletService::class)->credit($wallet, BalanceType::Cash, $cash, TransactionType::Deposit, 'Deposit');

    return $wallet;
}

it('charges once when the same idempotency key arrives in parallel', function () {
    $wallet = walletWithCash(100_000);

    $outcomes = runConcurrently(4, fn () => app(PurchaseService::class)
        ->purchase($wallet, 'same-key', 'airtime-mtn', 30_000, '08031234567'));

    expect($outcomes)->toEqual(['ok' => 4])
        ->and(Purchase::count())->toBe(1)
        ->and($wallet->fresh()->cash_balance)->toBe(70_000);
});

it('refunds once when failure notifications for one purchase race', function () {
    $wallet = walletWithCash(100_000);
    $purchase = app(PurchaseService::class)->purchase($wallet, 'key', 'airtime-mtn', 30_000, '08000000003');

    $outcomes = runConcurrently(4, fn () => app(PurchaseService::class)
        ->settle($purchase, new ProviderResult(TransactionStatus::Failed, message: 'Failed')));

    expect($outcomes)->toEqual(['ok' => 4])
        ->and($purchase->fresh()->status)->toBe(TransactionStatus::Failed)
        ->and($wallet->fresh()->cash_balance)->toBe(100_000)
        ->and($purchase->transactions()->where('type', TransactionType::PurchaseRefund)->count())->toBe(1);
});
