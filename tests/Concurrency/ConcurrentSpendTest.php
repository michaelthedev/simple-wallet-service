<?php

use App\Enums\BalanceType;
use App\Enums\TransactionType;
use App\Models\User;
use App\Services\WalletService;

it('lets simultaneous requests spend a balance only once', function () {
    $wallet = User::factory()->create()->wallet;
    app(WalletService::class)->credit($wallet, BalanceType::Cash, 100_000, TransactionType::Deposit, 'Deposit');

    $outcomes = runConcurrently(5, fn () => app(WalletService::class)
        ->debit($wallet, BalanceType::Cash, 30_000, TransactionType::Withdrawal, 'Withdrawal'));

    expect($outcomes)->toEqual(['ok' => 3, 'InsufficientFundsException' => 2])
        ->and($wallet->fresh()->cash_balance)->toBe(10_000)
        ->and($wallet->transactions()->where('type', TransactionType::Withdrawal)->count())->toBe(3);
});
