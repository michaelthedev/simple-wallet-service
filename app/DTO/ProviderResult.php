<?php

declare(strict_types=1);

namespace App\DTO;

use App\Enums\TransactionStatus;

final readonly class ProviderResult
{
    public function __construct(
        public TransactionStatus $status,
        public ?string $reference = null,
        public ?string $message = null,
    ) {}
}
