<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Purchase;
use App\Services\PurchaseService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

final class RequeryPurchase implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly Purchase $purchase,
    ) {}

    public function handle(PurchaseService $purchases): void
    {
        $purchases->requery($this->purchase);
    }
}
