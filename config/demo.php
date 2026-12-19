<?php

return [
    'deposit_bonus' => [
        'min_deposit' => (int) env('DEMO_DEPOSIT_BONUS_MIN_DEPOSIT', 500_000),
        'amount' => (int) env('DEMO_DEPOSIT_BONUS_AMOUNT', 10_000),
    ],

    'mock_payment' => [
        'webhook_secret' => env('DEMO_MOCK_PAYMENT_WEBHOOK_SECRET'),
    ],

    'mock_supplier' => [
        'webhook_secret' => env('DEMO_MOCK_SUPPLIER_WEBHOOK_SECRET'),

        'outcomes' => [
            '08000000001' => 'failed',
            '08000000002' => 'timeout',
            '08000000003' => 'pending',
        ],

        'products' => [
            'airtime-mtn' => ['name' => 'MTN Airtime', 'min_amount' => 5_000, 'max_amount' => 5_000_000],
            'airtime-airtel' => ['name' => 'Airtel Airtime', 'min_amount' => 5_000, 'max_amount' => 5_000_000],
            'data-mtn-1gb' => ['name' => 'MTN 1GB (30 days)', 'min_amount' => 100_000, 'max_amount' => 100_000],
            'data-mtn-5gb' => ['name' => 'MTN 5GB (30 days)', 'min_amount' => 350_000, 'max_amount' => 350_000],
            'electricity-ikedc-prepaid' => ['name' => 'IKEDC Prepaid Token', 'min_amount' => 100_000, 'max_amount' => 10_000_000],
        ],
    ],

    'mock_payout' => [
        'failing_accounts' => ['0000000001'],
    ],
];
