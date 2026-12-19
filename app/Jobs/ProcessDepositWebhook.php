<?php

declare(strict_types=1);

namespace App\Jobs;

use App\DTO\DepositWebhookData;
use App\Services\DepositService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

final class ProcessDepositWebhook implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [10, 60];

    public function __construct(
        public readonly DepositWebhookData $data,
    ) {}

    public function handle(DepositService $deposits): void
    {
        $deposits->process($this->data);
    }
}
