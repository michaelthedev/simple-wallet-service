<?php

return [
    'deposit_bonus' => [
        'min_deposit' => (int) env('DEMO_DEPOSIT_BONUS_MIN_DEPOSIT', 500_000),
        'amount' => (int) env('DEMO_DEPOSIT_BONUS_AMOUNT', 10_000),
    ],

    'mock_payment' => [
        'webhook_secret' => env('DEMO_MOCK_PAYMENT_WEBHOOK_SECRET'),
    ],
];
