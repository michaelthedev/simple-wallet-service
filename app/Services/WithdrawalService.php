<?php

declare(strict_types=1);

namespace App\Services;

use App\DTO\ProviderResult;
use App\Enums\BalanceType;
use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Models\Wallet;
use App\Models\Withdrawal;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

final class WithdrawalService
{
    public function __construct(
        private readonly WalletService $walletService,
        private readonly ProviderResolver $providers,
    ) {}

    /**
     * Withdraws from the cash balance only. Replays return the withdrawal already made with the same key.
     */
    public function withdraw(Wallet $wallet, string $idempotencyKey, int $amount, string $bankCode, string $accountNumber): Withdrawal
    {
        $existing = $this->findByKey($wallet, $idempotencyKey);

        if ($existing) {
            return $existing;
        }

        $providerName = config('providers.default_payout');

        try {
            $withdrawal = DB::transaction(function () use ($wallet, $idempotencyKey, $amount, $bankCode, $accountNumber, $providerName) {
                $withdrawal = Withdrawal::create([
                    'wallet_id' => $wallet->id,
                    'idempotency_key' => $idempotencyKey,
                    'provider' => $providerName,
                    'amount' => $amount,
                    'bank_code' => $bankCode,
                    'account_number' => $accountNumber,
                ]);

                $this->walletService->debit($wallet, BalanceType::Cash, $amount, TransactionType::Withdrawal, "Withdrawal to {$accountNumber}", $withdrawal);

                return $withdrawal;
            });
        } catch (UniqueConstraintViolationException) {
            return $this->findByKey($wallet, $idempotencyKey);
        }

        try {
            $result = $this->providers->payout($providerName)->payout($withdrawal);
        } catch (Throwable $e) {
            Log::error('Payout call failed; withdrawal left pending for review', ['reference' => $withdrawal->reference, 'error' => $e->getMessage()]);

            return $withdrawal->refresh();
        }

        return $this->settle($withdrawal, $result);
    }

    public function settle(Withdrawal $withdrawal, ProviderResult $result): Withdrawal
    {
        match ($result->status) {
            TransactionStatus::Success => $this->transition($withdrawal, TransactionStatus::Success, array_filter(['payout_reference' => $result->reference])),
            TransactionStatus::Failed => $this->failAndRefund($withdrawal, $result->message ?? 'payout_failed'),
            TransactionStatus::Pending => null,
        };

        return $withdrawal->refresh();
    }

    private function failAndRefund(Withdrawal $withdrawal, string $reason): void
    {
        DB::transaction(function () use ($withdrawal, $reason) {
            if (! $this->transition($withdrawal, TransactionStatus::Failed, ['reason' => $reason])) {
                return;
            }

            $this->walletService->credit($withdrawal->wallet, BalanceType::Cash, $withdrawal->amount, TransactionType::WithdrawalRefund, 'Refund: failed withdrawal', $withdrawal);
        });
    }

    private function transition(Withdrawal $withdrawal, TransactionStatus $to, array $attributes = []): bool
    {
        return Withdrawal::whereKey($withdrawal->id)
            ->whereIn('status', TransactionStatus::sourcesFor($to))
            ->update([...$attributes, 'status' => $to]) === 1;
    }

    private function findByKey(Wallet $wallet, string $idempotencyKey): ?Withdrawal
    {
        return Withdrawal::where('wallet_id', $wallet->id)->where('idempotency_key', $idempotencyKey)->first();
    }
}
