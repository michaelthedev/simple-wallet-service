<?php

declare(strict_types=1);

namespace App\DTO;

use App\Enums\TransactionStatus;

final readonly class SupplierResult
{
    public function __construct(
        public TransactionStatus $status,
        public ?string $supplierReference = null,
        public ?string $message = null,
    ) {}
}
