<?php

return [

    'default_plan' => env('FS_DEFAULT_PLAN', 'starter'),

    'trial_days' => (int) env('FS_TRIAL_DAYS', 14),

    'bootstrap_token_ttl_minutes' => (int) env('FS_BOOTSTRAP_TOKEN_TTL', 10),

    'device_token_ttl_minutes' => (int) env('FS_DEVICE_TOKEN_TTL', 60),

    'billing' => [
        'default_provider' => env('FS_BILLING_PROVIDER', 'razorpay'),
        'grace_days' => (int) env('FS_BILLING_GRACE_DAYS', 3),
        'invoice_prefix' => env('FS_INVOICE_PREFIX', 'FS'),
        'providers' => [
            'razorpay' => [
                'key_id' => env('RAZORPAY_KEY_ID'),
                'key_secret' => env('RAZORPAY_KEY_SECRET'),
                'webhook_secret' => env('RAZORPAY_WEBHOOK_SECRET'),
            ],
            'stripe' => [
                'key' => env('STRIPE_KEY'),
                'secret' => env('STRIPE_SECRET'),
                'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
            ],
        ],
    ],

    'rate_limits' => [
        'auth' => (int) env('FS_RATE_LIMIT_AUTH', 10),
        'api' => (int) env('FS_RATE_LIMIT_API', 300),
    ],

    'storage' => [
        // Must be a private path outside public/. Never expose this directory over HTTP.
        'primary_path' => (function (): string {
            $path = env('FS_STORAGE_PATH');

            if (empty($path)) {
                return storage_path('app/private/foldersync');
            }

            return str_starts_with($path, DIRECTORY_SEPARATOR) ? $path : base_path($path);
        })(),
        's3_disk' => env('FS_S3_DISK', 's3'),
        'replicate_after_commit' => env('FS_REPLICATE', true),
        'max_chunk_bytes' => (int) env('FS_MAX_CHUNK_BYTES', 2 * 1024 * 1024),
        'max_manifest_bytes' => (int) env('FS_MAX_MANIFEST_BYTES', 50 * 1024 * 1024),
        'max_file_bytes' => (int) env('FS_MAX_FILE_BYTES', 5 * 1024 * 1024 * 1024),
        'job_ttl_minutes' => (int) env('FS_JOB_TTL_MINUTES', 180),
        'gc_grace_days' => (int) env('FS_GC_GRACE_DAYS', 14),
        'gc_batch_size' => (int) env('FS_GC_BATCH', 100),
        'replication' => [
            'tries' => (int) env('FS_REPLICATION_TRIES', 5),
            'backoff_seconds' => array_map('intval', explode(',', (string) env('FS_REPLICATION_BACKOFF', '5,20,60,180,600'))),
        ],
    ],

    'chunking' => [
        'strategy' => env('FS_CHUNK_STRATEGY', 'cdc'),
        'fixed_size' => (int) env('FS_FIXED_CHUNK_SIZE', 1024 * 1024),
        'cdc' => [
            'min_size' => (int) env('FS_CDC_MIN_SIZE', 256 * 1024),
            'average_size' => (int) env('FS_CDC_AVG_SIZE', 1024 * 1024),
            'max_size' => (int) env('FS_CDC_MAX_SIZE', 2 * 1024 * 1024),
        ],
    ],

    'compression' => [
        'driver' => 'zstd',
        'level' => (int) env('FS_ZSTD_LEVEL', 3),
    ],

    'tally' => [
        'restore_download_ttl_minutes' => (int) env('FS_RESTORE_DOWNLOAD_TTL', 5),
        // Empty by default: a native export method is usable only after a specific
        // Tally version has been verified and added here by configuration.
        'verified_export_versions' => array_values(array_filter(
            explode(',', (string) env('FS_TALLY_VERIFIED_VERSIONS', '')),
        )),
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
        [
            'code' => 'starter_yearly',
            'name' => 'Starter (annual)',
            'storage_bytes' => 5 * 1024 * 1024 * 1024,
            'max_devices' => 2,
            'max_backup_sets' => 5,
            'retention_days' => 30,
            'price' => 9990.00,
            'currency' => 'INR',
            'interval' => 'yearly',
            'features' => ['backup' => true, 'restore' => true],
            'sort_order' => 11,
        ],
        [
            'code' => 'professional_yearly',
            'name' => 'Professional (annual)',
            'storage_bytes' => 50 * 1024 * 1024 * 1024,
            'max_devices' => 10,
            'max_backup_sets' => 50,
            'retention_days' => 180,
            'price' => 39990.00,
            'currency' => 'INR',
            'interval' => 'yearly',
            'features' => ['backup' => true, 'restore' => true, 'priority_support' => true],
            'sort_order' => 12,
        ],
        [
            'code' => 'business_yearly',
            'name' => 'Business (annual)',
            'storage_bytes' => 250 * 1024 * 1024 * 1024,
            'max_devices' => 50,
            'max_backup_sets' => 500,
            'retention_days' => 365,
            'price' => 129990.00,
            'currency' => 'INR',
            'interval' => 'yearly',
            'features' => ['backup' => true, 'restore' => true, 'priority_support' => true, 'staff_admin' => true],
            'sort_order' => 13,
        ],
    ],
];
