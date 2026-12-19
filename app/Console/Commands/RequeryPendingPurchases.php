<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\TransactionStatus;
use App\Jobs\RequeryPurchase;
use App\Models\Purchase;
use Illuminate\Console\Command;

final class RequeryPendingPurchases extends Command
{
    protected $signature = 'purchases:requery';

    protected $description = 'Ask the supplier for the final status of pending purchases';

    public function handle(): int
    {
        $purchases = Purchase::where('status', TransactionStatus::Pending)
            ->where('created_at', '<=', now()->subMinutes(2))
            ->orderBy('created_at')
            ->limit(100)
            ->get();

        $purchases->each(fn (Purchase $purchase) => RequeryPurchase::dispatch($purchase));

        $this->info("Dispatched requery for {$purchases->count()} pending purchase(s).");

        return self::SUCCESS;
    }
}
