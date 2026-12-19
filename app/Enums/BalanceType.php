<?php

declare(strict_types=1);

namespace App\Enums;

enum BalanceType: string
{
    case Cash = 'cash';
    case Bonus = 'bonus';

    public function column(): string
    {
        return "{$this->value}_balance";
    }
}
