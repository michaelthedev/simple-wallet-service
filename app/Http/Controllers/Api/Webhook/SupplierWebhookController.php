<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Webhook;

use App\Http\Controllers\Api\BaseController;
use App\Jobs\ProcessSupplierWebhook;
use App\Services\ProviderResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class SupplierWebhookController extends BaseController
{
    public function __invoke(Request $request, string $supplier, ProviderResolver $providers): JsonResponse
    {
        if (! $providers->has('supplier', $supplier)) {
            return $this->response('Unknown supplier.', status: 404);
        }

        $handler = $providers->supplier($supplier);

        if (! $handler->verifyWebhook($request)) {
            return $this->response('Invalid signature.', status: 401);
        }

        ProcessSupplierWebhook::dispatch($handler->parseWebhook($request));

        return $this->response('Notification received.');
    }
}
