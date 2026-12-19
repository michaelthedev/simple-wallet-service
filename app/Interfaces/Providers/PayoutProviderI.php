<?php

declare(strict_types=1);

namespace App\Interfaces\Providers;

use App\DTO\ProviderResult;
use App\Models\Withdrawal;

interface PayoutProviderI
{
    public function payout(Withdrawal $withdrawal): ProviderResult;
}
