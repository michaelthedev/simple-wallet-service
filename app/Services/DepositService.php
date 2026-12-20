<?php

declare(strict_types=1);

namespace App\Services;

use App\DTO\DepositWebhookData;
use App\Enums\BalanceType;
use App\Enums\TransactionType;
use App\Models\Deposit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

final class DepositService
{
    public function __construct(
        private readonly WalletService $walletService,
    ) {}

    /**
     * Credits the deposit once. A repeated notification returns the existing deposit untouched.
     */
    public function process(DepositWebhookData $data): ?Deposit
    {
        if (! $data->successful) {
            Log::warning('Deposit not confirmed as successful by provider', [
                'provider' => $data->provider,
                'provider_reference' => $data->providerReference,
            ]);

            return null;
        }

        $wallet = User::where('email', $data->customerEmail)->first()?->wallet;

        if (! $wallet) {
            Log::warning('Deposit webhook for unknown customer', [
                'provider' => $data->provider,
                'provider_reference' => $data->providerReference,
                'customer_email' => $data->customerEmail,
            ]);

            return null;
        }

        return DB::transaction(function () use ($data, $wallet) {
            $deposit = Deposit::createOrFirst(
                ['provider' => $data->provider, 'provider_reference' => $data->providerReference],
                ['wallet_id' => $wallet->id, 'amount' => $data->amount, 'payload' => $data->payload],
            );

            if (! $deposit->wasRecentlyCreated) {
                return $deposit;
            }

            $this->walletService->credit($wallet, BalanceType::Cash, $deposit->amount, TransactionType::Deposit, 'Wallet deposit', $deposit);

            $bonus = config('demo.deposit_bonus');

            if ($deposit->amount >= $bonus['min_deposit'] && $bonus['amount'] > 0) {
                $this->walletService->credit($wallet, BalanceType::Bonus, $bonus['amount'], TransactionType::BonusCredit, 'Deposit bonus', $deposit);
            }

            return $deposit;
        });
    }
}
