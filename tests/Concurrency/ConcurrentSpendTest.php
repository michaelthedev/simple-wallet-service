<?php

use App\Enums\BalanceType;
use App\Enums\TransactionType;
use App\Exceptions\InsufficientFundsException;
use App\Models\User;
use App\Services\WalletService;
use Illuminate\Support\Facades\DB;

it('lets simultaneous requests spend a balance only once', function () {
    $wallet = User::factory()->create()->wallet;
    app(WalletService::class)->credit($wallet, BalanceType::Cash, 100_000, TransactionType::Deposit, 'Deposit');

    $workers = 5;
    $startAt = microtime(true) + 0.5;

    DB::disconnect();

    $pids = [];
    for ($i = 0; $i < $workers; $i++) {
        $pid = pcntl_fork();

        if ($pid === 0) {
            time_sleep_until($startAt);

            try {
                app(WalletService::class)->debit($wallet, BalanceType::Cash, 30_000, TransactionType::Withdrawal, 'Withdrawal');
                $code = 0;
            } catch (InsufficientFundsException) {
                $code = 1;
            } catch (Throwable) {
                $code = 2;
            }

            DB::disconnect();
            posix_kill(posix_getpid(), $code === 0 ? SIGUSR1 : ($code === 1 ? SIGUSR2 : SIGTERM));
        }

        $pids[] = $pid;
    }

    $outcomes = [];
    foreach ($pids as $pid) {
        pcntl_waitpid($pid, $status);
        $outcomes[] = match (pcntl_wtermsig($status)) {
            SIGUSR1 => 'spent',
            SIGUSR2 => 'insufficient',
            default => 'error',
        };
    }

    expect(array_count_values($outcomes))->toEqual(['spent' => 3, 'insufficient' => 2])
        ->and($wallet->fresh()->cash_balance)->toBe(10_000)
        ->and($wallet->transactions()->where('type', TransactionType::Withdrawal)->count())->toBe(3);
});
