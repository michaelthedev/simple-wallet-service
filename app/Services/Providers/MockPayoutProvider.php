<?php

declare(strict_types=1);

namespace App\Services\Providers;

use App\DTO\ProviderResult;
use App\Enums\TransactionStatus;
use App\Interfaces\Providers\PayoutProviderI;
use App\Models\Withdrawal;
use Illuminate\Support\Str;

final class MockPayoutProvider implements PayoutProviderI
{
    public function payout(Withdrawal $withdrawal): ProviderResult
    {
        if (in_array($withdrawal->account_number, config('demo.mock_payout.failing_accounts'), true)) {
            return new ProviderResult(TransactionStatus::Failed, message: 'Beneficiary account could not be credited.');
        }

        return new ProviderResult(TransactionStatus::Success, 'PAYOUT-'.Str::upper(Str::random(12)));
    }
}
