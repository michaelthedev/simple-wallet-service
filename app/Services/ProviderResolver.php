<?php

declare(strict_types=1);

namespace App\Services;

use App\Interfaces\Providers\PaymentProviderI;
use App\Interfaces\Providers\PayoutProviderI;
use App\Interfaces\Providers\SupplierProviderI;
use InvalidArgumentException;

final class ProviderResolver
{
    public function payment(string $name): PaymentProviderI
    {
        return $this->resolve('payment', $name);
    }

    public function supplier(?string $name = null): SupplierProviderI
    {
        return $this->resolve('supplier', $name ?? config('providers.default_supplier'));
    }

    public function payout(?string $name = null): PayoutProviderI
    {
        return $this->resolve('payout', $name ?? config('providers.default_payout'));
    }

    public function has(string $type, string $name): bool
    {
        return is_string(config("providers.{$type}.{$name}"));
    }

    private function resolve(string $type, string $name): object
    {
        if (! $this->has($type, $name)) {
            throw new InvalidArgumentException("Unknown {$type} provider: {$name}");
        }

        return app(config("providers.{$type}.{$name}"));
    }
}
