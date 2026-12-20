<?php

declare(strict_types=1);

namespace App\Jobs;

use App\DTO\SupplierWebhookData;
use App\Services\ProviderResolver;
use App\Services\PurchaseService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

final class ProcessSupplierWebhook implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [10, 60];

    public function __construct(
        public readonly SupplierWebhookData $data,
    ) {}

    public function handle(ProviderResolver $providers, PurchaseService $purchases): void
    {
        $purchases->applyWebhook($providers->supplier($this->data->supplier)->verifyTransaction($this->data));
    }
}
