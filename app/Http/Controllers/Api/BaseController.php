<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use JsonSerializable;

abstract class BaseController extends Controller
{
    final protected function getUser(): User
    {
        return auth('sanctum')->user();
    }

    final protected function response(
        string $message,
        null|array|JsonSerializable $data = null,
        int $status = 200
    ): JsonResponse {
        return api_response($message, $data, $status);
    }
}
