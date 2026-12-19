<?php

declare(strict_types=1);

namespace App\DTO;

final readonly class DepositWebhookData
{
    public function __construct(
        public string $provider,
        public string $providerReference,
        public string $customerEmail,
        public int $amount,
        public bool $successful,
        public array $payload,
    ) {}
}
