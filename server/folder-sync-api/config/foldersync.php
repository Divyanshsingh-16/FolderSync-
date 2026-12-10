<?php

return [

    'default_plan' => env('FS_DEFAULT_PLAN', 'starter'),

    'trial_days' => (int) env('FS_TRIAL_DAYS', 14),

    'bootstrap_token_ttl_minutes' => (int) env('FS_BOOTSTRAP_TOKEN_TTL', 10),

    'device_token_ttl_minutes' => (int) env('FS_DEVICE_TOKEN_TTL', 60),

    'rate_limits' => [
        'auth' => (int) env('FS_RATE_LIMIT_AUTH', 10),
        'api' => (int) env('FS_RATE_LIMIT_API', 300),
    ],

    'plans' => [
        [
            'code' => 'starter',
            'name' => 'Starter',
            'storage_bytes' => 5 * 1024 * 1024 * 1024,
            'max_devices' => 2,
            'max_backup_sets' => 5,
            'retention_days' => 30,
            'price' => 999.00,
            'currency' => 'INR',
            'interval' => 'monthly',
            'features' => ['backup' => true, 'restore' => true],
            'sort_order' => 1,
        ],
        [
            'code' => 'professional',
            'name' => 'Professional',
            'storage_bytes' => 50 * 1024 * 1024 * 1024,
            'max_devices' => 10,
            'max_backup_sets' => 50,
            'retention_days' => 180,
            'price' => 3999.00,
            'currency' => 'INR',
            'interval' => 'monthly',
            'features' => ['backup' => true, 'restore' => true, 'priority_support' => true],
            'sort_order' => 2,
        ],
        [
            'code' => 'business',
            'name' => 'Business',
            'storage_bytes' => 250 * 1024 * 1024 * 1024,
            'max_devices' => 50,
            'max_backup_sets' => 500,
            'retention_days' => 365,
            'price' => 12999.00,
            'currency' => 'INR',
            'interval' => 'monthly',
            'features' => ['backup' => true, 'restore' => true, 'priority_support' => true, 'staff_admin' => true],
            'sort_order' => 3,
        ],
    ],
];
