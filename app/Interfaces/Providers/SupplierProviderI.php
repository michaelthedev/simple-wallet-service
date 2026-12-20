<?php

declare(strict_types=1);

namespace App\Interfaces\Providers;

use App\DTO\ProviderResult;
use App\DTO\SupplierWebhookData;
use App\Exceptions\SupplierTimeoutException;
use App\Models\Purchase;
use Illuminate\Http\Request;

interface SupplierProviderI
{
    /** @return array<string, array{name: string, min_amount: int, max_amount: int}> */
    public function products(): array;

    /** @throws SupplierTimeoutException when no response arrives in time */
    public function purchase(Purchase $purchase): ProviderResult;

    /** @throws SupplierTimeoutException */
    public function requery(Purchase $purchase): ProviderResult;

    public function verifyWebhook(Request $request): bool;

    public function parseWebhook(Request $request): SupplierWebhookData;

    public function verifyTransaction(SupplierWebhookData $data): SupplierWebhookData;
}
