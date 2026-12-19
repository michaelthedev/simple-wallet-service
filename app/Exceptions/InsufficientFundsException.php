<?php

declare(strict_types=1);

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

final class InsufficientFundsException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Insufficient wallet balance.');
    }

    public function render(): JsonResponse
    {
        return api_response($this->getMessage(), status: 422);
    }
}
