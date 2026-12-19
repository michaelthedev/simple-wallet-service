<?php

declare(strict_types=1);

namespace App\Enums;

enum TransactionType: string
{
    case Deposit = 'deposit';
    case BonusCredit = 'bonus_credit';
    case Purchase = 'purchase';
    case PurchaseRefund = 'purchase_refund';
    case Withdrawal = 'withdrawal';
    case WithdrawalRefund = 'withdrawal_refund';

    public function isCredit(): bool
    {
        return match ($this) {
            self::Deposit, self::BonusCredit, self::PurchaseRefund, self::WithdrawalRefund => true,
            self::Purchase, self::Withdrawal => false,
        };
    }
}
