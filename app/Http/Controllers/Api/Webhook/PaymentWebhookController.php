<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Webhook;

use App\Http\Controllers\Api\BaseController;
use App\Jobs\ProcessDepositWebhook;
use App\Services\ProviderResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class PaymentWebhookController extends BaseController
{
    public function __invoke(Request $request, string $provider, ProviderResolver $providers): JsonResponse
    {
        if (! $providers->has('payment', $provider)) {
            return $this->response('Unknown payment provider.', status: 404);
        }

        $handler = $providers->payment($provider);

        if (! $handler->verifyWebhook($request)) {
            return $this->response('Invalid signature.', status: 401);
        }

        $data = $handler->parseWebhook($request);

        if (! $data->successful) {
            return $this->response('Notification ignored: payment not successful.');
        }

        ProcessDepositWebhook::dispatch($data);

        return $this->response('Notification received.');
    }
}
