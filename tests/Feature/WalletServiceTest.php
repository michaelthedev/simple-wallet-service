<?php

use App\Enums\BalanceType;
use App\Enums\TransactionType;
use App\Exceptions\InsufficientFundsException;
use App\Models\Purchase;
use App\Models\User;
use App\Models\Wallet;
use App\Services\WalletService;

function fundedWallet(int $bonus, int $cash): Wallet
{
    $wallet = User::factory()->create()->wallet;
    $service = app(WalletService::class);

    if ($bonus > 0) {
        $service->credit($wallet, BalanceType::Bonus, $bonus, TransactionType::BonusCredit, 'Welcome bonus');
    }

    if ($cash > 0) {
        $service->credit($wallet, BalanceType::Cash, $cash, TransactionType::Deposit, 'Deposit');
    }

    return $wallet->fresh();
}

function newPurchase(Wallet $wallet, int $amount): Purchase
{
    return new Purchase([
        'wallet_id' => $wallet->id,
        'idempotency_key' => fake()->uuid(),
        'supplier' => 'mock',
        'product_code' => 'airtime-mtn',
        'product_name' => 'MTN Airtime',
        'recipient' => '08030000000',
        'amount' => $amount,
    ]);
}

it('spends bonus before cash', function () {
    $wallet = fundedWallet(bonus: 50_000, cash: 100_000);

    $purchase = app(WalletService::class)->debitPurchase(newPurchase($wallet, 80_000));

    expect($purchase->bonus_amount)->toBe(50_000)
        ->and($purchase->cash_amount)->toBe(30_000)
        ->and($wallet->fresh()->bonus_balance)->toBe(0)
        ->and($wallet->fresh()->cash_balance)->toBe(70_000)
        ->and($purchase->transactions()->pluck('amount', 'balance_type')->all())
        ->toBe(['bonus' => 50_000, 'cash' => 30_000]);
});

it('uses only bonus when it covers the purchase', function () {
    $wallet = fundedWallet(bonus: 50_000, cash: 100_000);

    $purchase = app(WalletService::class)->debitPurchase(newPurchase($wallet, 20_000));

    expect($purchase->cash_amount)->toBe(0)
        ->and($purchase->transactions()->count())->toBe(1)
        ->and($wallet->fresh()->cash_balance)->toBe(100_000);
});

it('rejects a purchase the combined balance cannot cover and deducts nothing', function () {
    $wallet = fundedWallet(bonus: 50_000, cash: 20_000);

    expect(fn () => app(WalletService::class)->debitPurchase(newPurchase($wallet, 80_000)))
        ->toThrow(InsufficientFundsException::class);

    expect($wallet->fresh()->only('bonus_balance', 'cash_balance'))->toBe(['bonus_balance' => 50_000, 'cash_balance' => 20_000])
        ->and(Purchase::count())->toBe(0)
        ->and($wallet->transactions()->count())->toBe(2);
});

it('never lets a debit take a balance below zero', function () {
    $wallet = fundedWallet(bonus: 0, cash: 10_000);

    expect(fn () => app(WalletService::class)->debit($wallet, BalanceType::Cash, 10_001, TransactionType::Withdrawal, 'Withdrawal'))
        ->toThrow(InsufficientFundsException::class);

    expect($wallet->fresh()->cash_balance)->toBe(10_000);
});

it('records the running balance on every history row', function () {
    $wallet = fundedWallet(bonus: 0, cash: 10_000);
    app(WalletService::class)->debit($wallet, BalanceType::Cash, 4_000, TransactionType::Withdrawal, 'Withdrawal');

    expect($wallet->transactions()->orderBy('id')->pluck('balance_after')->all())->toBe([10_000, 6_000]);
});
