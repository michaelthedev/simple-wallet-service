<?php

use App\Services\Providers\MockPaymentProvider;
use App\Services\Providers\MockSupplier;

return [
    'payment' => [
        'mock' => MockPaymentProvider::class,
    ],

    'supplier' => [
        'mock' => MockSupplier::class,
    ],

    'default_supplier' => env('DEFAULT_SUPPLIER', 'mock'),
];
