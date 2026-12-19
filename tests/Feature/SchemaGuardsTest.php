<?php

use App\Enums\BalanceType;
use App\Enums\TransactionType;
use App\Models\Purchase;
use App\Models\User;
use App\Models\WalletTransaction;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

function makePurchase(): Purchase
{
    $wallet = User::factory()->create()->wallet;

    return Purchase::create([
        'wallet_id' => $wallet->id,
        'supplier' => 'mock',
        'product_code' => 'airtime-mtn',
        'product_name' => 'MTN Airtime',
        'idempotency_key' => 'key-1',
        'recipient' => '08030000000',
        'amount' => 80_000,
        'bonus_amount' => 50_000,
        'cash_amount' => 30_000,
    ]);
}

it('gives every new user an empty wallet', function () {
    $wallet = User::factory()->create()->wallet;

    expect($wallet->cash_balance)->toBe(0)->and($wallet->bonus_balance)->toBe(0);
});

it('rejects negative balances at the database level', function () {
    $wallet = User::factory()->create()->wallet;

    DB::table('wallets')->where('id', $wallet->id)->update(['cash_balance' => -1]);
})->throws(QueryException::class, 'wallets_cash_balance_non_negative');

it('keeps wallet history append-only even for raw queries', function (string $operation) {
    $purchase = makePurchase();

    $entry = WalletTransaction::create([
        'wallet_id' => $purchase->wallet_id, 'type' => TransactionType::Purchase, 'balance_type' => BalanceType::Cash,
        'amount' => 30_000, 'balance_after' => 0, 'description' => 'Test', 'purchase_id' => $purchase->id,
    ]);

    $query = DB::table('wallet_transactions')->where('id', $entry->id);

    $operation === 'update' ? $query->update(['amount' => 1]) : $query->delete();
})->with(['update', 'delete'])->throws(QueryException::class, 'append-only');

it('allows only one refund row per purchase and balance', function () {
    $purchase = makePurchase();

    $refund = fn () => WalletTransaction::create([
        'wallet_id' => $purchase->wallet_id, 'type' => TransactionType::PurchaseRefund, 'balance_type' => BalanceType::Bonus,
        'amount' => 50_000, 'balance_after' => 50_000, 'description' => 'Refund', 'purchase_id' => $purchase->id,
    ]);

    $refund();
    $refund();
})->throws(QueryException::class, 'unique');
