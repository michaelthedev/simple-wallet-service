<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\BalanceType;
use App\Enums\TransactionType;
use App\Exceptions\InsufficientFundsException;
use App\Models\Deposit;
use App\Models\Purchase;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Models\Withdrawal;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class WalletService
{
    public function credit(
        Wallet $wallet,
        BalanceType $balance,
        int $amount,
        TransactionType $type,
        string $description,
        Deposit|Purchase|Withdrawal|null $source = null,
    ): WalletTransaction {
        if (! $type->isCredit()) {
            throw new InvalidArgumentException("{$type->value} is not a credit.");
        }

        return DB::transaction(fn () => $this->apply($this->lock($wallet->id), $balance, $amount, $type, $description, $source));
    }

    public function debit(
        Wallet $wallet,
        BalanceType $balance,
        int $amount,
        TransactionType $type,
        string $description,
        Deposit|Purchase|Withdrawal|null $source = null,
    ): WalletTransaction {
        if ($type->isCredit()) {
            throw new InvalidArgumentException("{$type->value} is not a debit.");
        }

        return DB::transaction(fn () => $this->apply($this->lock($wallet->id), $balance, $amount, $type, $description, $source));
    }

    /**
     * Saves the purchase and deducts its amount, bonus first, in one transaction.
     */
    public function debitPurchase(Purchase $purchase): Purchase
    {
        return DB::transaction(function () use ($purchase) {
            $wallet = $this->lock($purchase->wallet_id);

            if ($wallet->bonus_balance + $wallet->cash_balance < $purchase->amount) {
                throw new InsufficientFundsException;
            }

            $purchase->bonus_amount = min($wallet->bonus_balance, $purchase->amount);
            $purchase->cash_amount = $purchase->amount - $purchase->bonus_amount;
            $purchase->save();

            $description = "Purchase: {$purchase->product_name}";

            if ($purchase->bonus_amount > 0) {
                $this->apply($wallet, BalanceType::Bonus, $purchase->bonus_amount, TransactionType::Purchase, $description, $purchase);
            }

            if ($purchase->cash_amount > 0) {
                $this->apply($wallet, BalanceType::Cash, $purchase->cash_amount, TransactionType::Purchase, $description, $purchase);
            }

            return $purchase;
        });
    }

    private function lock(int $walletId): Wallet
    {
        return Wallet::lockForUpdate()->findOrFail($walletId);
    }

    private function apply(
        Wallet $wallet,
        BalanceType $balance,
        int $amount,
        TransactionType $type,
        string $description,
        Deposit|Purchase|Withdrawal|null $source,
    ): WalletTransaction {
        if ($amount < 1) {
            throw new InvalidArgumentException('Amount must be greater than zero.');
        }

        $column = $balance->column();
        $balanceAfter = $type->isCredit() ? $wallet->{$column} + $amount : $wallet->{$column} - $amount;

        if ($balanceAfter < 0) {
            throw new InsufficientFundsException;
        }

        $wallet->{$column} = $balanceAfter;
        $wallet->save();

        return $wallet->transactions()->create([
            'type' => $type,
            'balance_type' => $balance,
            'amount' => $amount,
            'balance_after' => $balanceAfter,
            'description' => $description,
            'deposit_id' => $source instanceof Deposit ? $source->id : null,
            'purchase_id' => $source instanceof Purchase ? $source->id : null,
            'withdrawal_id' => $source instanceof Withdrawal ? $source->id : null,
        ]);
    }
}
