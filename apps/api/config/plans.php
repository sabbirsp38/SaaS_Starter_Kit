<?php

/*
|--------------------------------------------------------------------------
| Plans (BIL-1)
|--------------------------------------------------------------------------
| Plans, prices and limits are defined here and seeded into the plans table.
| The API serves them to the UI, so prices and limits never live in UI code.
| Prices are in the smallest currency unit (cents). Stripe price IDs come
| from environment variables.
*/

return [
    'default' => 'free',

    'currency' => env('CASHIER_CURRENCY', 'usd'),

    'plans' => [
        'free' => [
            'name' => 'Free',
            'description' => 'For individuals getting started.',
            'sort_order' => 1,
            'prices' => ['monthly' => 0, 'yearly' => 0],
            'stripe_price_ids' => ['monthly' => null, 'yearly' => null],
            'limits' => [
                'seats' => 2,
                'projects' => 3,
                'api_keys' => 1,
            ],
            'features' => ['projects'],
        ],
        'pro' => [
            'name' => 'Pro',
            'description' => 'For growing teams that need more room.',
            'sort_order' => 2,
            'prices' => ['monthly' => 2900, 'yearly' => 29000],
            'stripe_price_ids' => [
                'monthly' => env('STRIPE_PRICE_PRO_MONTHLY'),
                'yearly' => env('STRIPE_PRICE_PRO_YEARLY'),
            ],
            'limits' => [
                'seats' => 10,
                'projects' => 50,
                'api_keys' => 10,
            ],
            'features' => ['projects', 'api_keys', 'priority_support'],
        ],
        'business' => [
            'name' => 'Business',
            'description' => 'For organizations with advanced needs.',
            'sort_order' => 3,
            'prices' => ['monthly' => 9900, 'yearly' => 99000],
            'stripe_price_ids' => [
                'monthly' => env('STRIPE_PRICE_BUSINESS_MONTHLY'),
                'yearly' => env('STRIPE_PRICE_BUSINESS_YEARLY'),
            ],
            'limits' => [
                'seats' => null,
                'projects' => null,
                'api_keys' => null,
            ],
            'features' => ['projects', 'api_keys', 'priority_support', 'audit_log', 'advanced_security'],
        ],
    ],
];
