<?php

declare(strict_types=1);

namespace App\DTO;

final readonly class SupplierWebhookData
{
    public function __construct(
        public string $supplier,
        public string $purchaseReference,
        public ProviderResult $result,
    ) {}
}
