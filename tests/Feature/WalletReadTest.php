<?php

use App\Enums\BalanceType;
use App\Enums\TransactionType;
use App\Models\User;
use App\Services\PurchaseService;
use App\Services\WalletService;
use Illuminate\Support\Facades\DB;

function walletOwner(int $bonus = 50_000, int $cash = 100_000): User
{
    $user = User::factory()->create();
    $wallets = app(WalletService::class);
    $wallets->credit($user->wallet, BalanceType::Bonus, $bonus, TransactionType::BonusCredit, 'Deposit bonus');
    $wallets->credit($user->wallet, BalanceType::Cash, $cash, TransactionType::Deposit, 'Wallet deposit');

    return $user->fresh();
}

it('returns the cash and bonus balances', function () {
    $user = walletOwner(bonus: 50_000, cash: 100_000);

    $this->actingAs($user, 'sanctum')->getJson('/api/wallet')
        ->assertOk()
        ->assertJsonPath('data', [
            'cash_balance' => 100_000,
            'cash_balance_formatted' => '₦1,000.00',
            'bonus_balance' => 50_000,
            'bonus_balance_formatted' => '₦500.00',
        ]);
});

it('lists the wallet history newest first with status, balance and source', function () {
    $user = walletOwner(bonus: 50_000, cash: 100_000);
    $purchase = app(PurchaseService::class)->purchase($user->wallet, 'key', 'airtime-mtn', 80_000, '08000000001');
    walletOwner();

    $rows = $this->actingAs($user, 'sanctum')->getJson('/api/wallet/transactions')
        ->assertOk()
        ->assertJsonPath('data.pagination.total', 6)
        ->json('data.transactions');

    expect(collect($rows)->map(fn ($row) => [$row['type'], $row['balance_type'], $row['direction'], $row['amount'], $row['balance_after'], $row['status']])->all())
        ->toBe([
            ['purchase_refund', 'cash', 'credit', 30_000, 100_000, 'success'],
            ['purchase_refund', 'bonus', 'credit', 50_000, 50_000, 'success'],
            ['purchase', 'cash', 'debit', 30_000, 70_000, 'failed'],
            ['purchase', 'bonus', 'debit', 50_000, 0, 'failed'],
            ['deposit', 'cash', 'credit', 100_000, 100_000, 'success'],
            ['bonus_credit', 'bonus', 'credit', 50_000, 50_000, 'success'],
        ])
        ->and($rows[0]['source_reference'])->toBe($purchase->reference)
        ->and($rows[0]['amount_formatted'])->toBe('₦300.00')
        ->and($rows[0]['balance_after_formatted'])->toBe('₦1,000.00')
        ->and($rows[0])->toHaveKeys(['reference', 'description', 'created_at']);
});

it('reports wallets in balance', function () {
    walletOwner();

    $this->artisan('wallet:reconcile')
        ->expectsOutput('All wallet balances match their transaction history.')
        ->assertSuccessful();
});

it('flags a wallet whose stored balance drifted from its history', function () {
    $user = walletOwner(bonus: 50_000, cash: 100_000);
    DB::table('wallets')->where('id', $user->wallet->id)->update(['cash_balance' => 120_000]);

    $this->artisan('wallet:reconcile')
        ->expectsOutput('1 wallet(s) do not match their transaction history:')
        ->expectsTable(['Wallet', 'Cash', 'History cash', 'Bonus', 'History bonus'], [[$user->wallet->id, 120_000, 100_000, 50_000, 50_000]])
        ->assertFailed();
});
