<?php

use App\Services\Providers\MockPaymentProvider;

return [
    'payment' => [
        'mock' => MockPaymentProvider::class,
    ],
];
