<?php

use App\Enums\BalanceType;
use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Models\User;
use App\Models\Withdrawal;
use App\Services\WalletService;
use Illuminate\Testing\TestResponse;

function withdrawer(int $bonus, int $cash): User
{
    $user = User::factory()->create();
    $wallets = app(WalletService::class);

    if ($bonus > 0) {
        $wallets->credit($user->wallet, BalanceType::Bonus, $bonus, TransactionType::BonusCredit, 'Bonus');
    }

    if ($cash > 0) {
        $wallets->credit($user->wallet, BalanceType::Cash, $cash, TransactionType::Deposit, 'Deposit');
    }

    return $user;
}

function withdraw(User $user, array $overrides = [], ?string $key = 'wd-1'): TestResponse
{
    return test()->actingAs($user, 'sanctum')->postJson('/api/withdrawals', [
        'amount' => 30_000,
        'bank_code' => '058',
        'account_number' => '0123456789',
        ...$overrides,
    ], $key === null ? [] : ['Idempotency-Key' => $key]);
}

function walletBalances(User $user): array
{
    return $user->wallet->fresh()->only('bonus_balance', 'cash_balance');
}

it('withdraws from cash and records it in history', function () {
    $user = withdrawer(bonus: 50_000, cash: 100_000);

    withdraw($user)->assertCreated()->assertJsonPath('data.status', 'success');

    $entry = $user->wallet->transactions()->where('type', TransactionType::Withdrawal)->sole();

    expect(walletBalances($user))->toBe(['bonus_balance' => 50_000, 'cash_balance' => 70_000])
        ->and($entry->balance_type)->toBe(BalanceType::Cash)
        ->and($entry->withdrawal_id)->toBe(Withdrawal::sole()->id);
});

it('never pays out bonus funds', function () {
    $user = withdrawer(bonus: 500_000, cash: 10_000);

    withdraw($user, ['amount' => 20_000])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Insufficient wallet balance.');

    expect(walletBalances($user))->toBe(['bonus_balance' => 500_000, 'cash_balance' => 10_000])
        ->and(Withdrawal::count())->toBe(0);
});

it('allows withdrawing the full cash balance but not more', function () {
    $user = withdrawer(bonus: 0, cash: 30_000);

    withdraw($user, ['amount' => 30_001], key: 'over')->assertUnprocessable();
    withdraw($user, ['amount' => 30_000], key: 'exact')->assertCreated();

    expect(walletBalances($user)['cash_balance'])->toBe(0);
});

it('deducts once for a repeated request with the same idempotency key', function () {
    $user = withdrawer(bonus: 0, cash: 100_000);

    $first = withdraw($user)->assertCreated()->json('data.reference');
    $second = withdraw($user)->assertCreated()->json('data.reference');

    expect($second)->toBe($first)
        ->and(Withdrawal::count())->toBe(1)
        ->and(walletBalances($user)['cash_balance'])->toBe(70_000);
});

it('returns the money to cash when the payout fails', function () {
    $user = withdrawer(bonus: 0, cash: 100_000);

    withdraw($user, ['account_number' => '0000000001'])
        ->assertUnprocessable()
        ->assertJsonPath('data.status', 'failed');

    expect(Withdrawal::sole()->status)->toBe(TransactionStatus::Failed)
        ->and(walletBalances($user)['cash_balance'])->toBe(100_000)
        ->and($user->wallet->transactions()->where('type', TransactionType::WithdrawalRefund)->sole()->amount)->toBe(30_000);
});

it('validates the request', function () {
    $user = withdrawer(bonus: 0, cash: 100_000);

    withdraw($user, ['amount' => 0])->assertUnprocessable()->assertJsonValidationErrors('amount', 'data');
    withdraw($user, ['account_number' => '123'])->assertUnprocessable()->assertJsonValidationErrors('account_number', 'data');
    withdraw($user, key: null)->assertUnprocessable()->assertJsonValidationErrors('idempotency_key', 'data');
});

it('requires authentication', function () {
    $this->postJson('/api/withdrawals', [], ['Idempotency-Key' => 'k'])->assertUnauthorized();
});
