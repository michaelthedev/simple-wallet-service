<?php

declare(strict_types=1);

use Illuminate\Http\JsonResponse;

if (! function_exists('api_response')) {
    function api_response(string $message, null|array|JsonSerializable $data = null, int $status = 200): JsonResponse
    {
        return response()->json([
            'success' => $status < 300,
            'message' => $message,
            'data' => $data,
        ], $status);
    }
}
