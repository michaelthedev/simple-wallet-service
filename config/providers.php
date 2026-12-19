<?php

use App\Services\Providers\MockPaymentProvider;
use App\Services\Providers\MockPayoutProvider;
use App\Services\Providers\MockSupplier;

return [
    'payment' => [
        'mock' => MockPaymentProvider::class,
    ],

    'supplier' => [
        'mock' => MockSupplier::class,
    ],

    'payout' => [
        'mock' => MockPayoutProvider::class,
    ],

    'default_supplier' => env('DEFAULT_SUPPLIER', 'mock'),

    'default_payout' => env('DEFAULT_PAYOUT_PROVIDER', 'mock'),
];
