<?php

use App\Enums\BalanceType;
use App\Enums\TransactionType;
use App\Models\User;
use App\Models\Withdrawal;
use App\Services\WalletService;
use App\Services\WithdrawalService;

it('deducts once when the same withdrawal request arrives in parallel', function () {
    $wallet = User::factory()->create()->wallet;
    app(WalletService::class)->credit($wallet, BalanceType::Cash, 100_000, TransactionType::Deposit, 'Deposit');

    $outcomes = runConcurrently(4, fn () => app(WithdrawalService::class)
        ->withdraw($wallet, 'same-key', 30_000, '058', '0123456789'));

    expect($outcomes)->toEqual(['ok' => 4])
        ->and(Withdrawal::count())->toBe(1)
        ->and($wallet->fresh()->cash_balance)->toBe(70_000);
});
