<?php

use App\DTO\DepositWebhookData;
use App\Models\Deposit;
use App\Models\User;
use App\Services\DepositService;

it('credits a deposit once when duplicate notifications arrive together', function () {
    $user = User::factory()->create();
    $data = new DepositWebhookData('mock', 'PAY-RACE-1', $user->email, 1_000_000, true, []);

    $outcomes = runConcurrently(4, fn () => app(DepositService::class)->process($data));

    expect($outcomes)->toEqual(['ok' => 4])
        ->and(Deposit::count())->toBe(1)
        ->and($user->wallet->fresh()->cash_balance)->toBe(1_000_000)
        ->and($user->wallet->fresh()->bonus_balance)->toBe(config('demo.deposit_bonus.amount'));
});
