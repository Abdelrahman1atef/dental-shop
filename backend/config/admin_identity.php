<?php

return [
    // One-click local sign-in. Off unless a developer turns it on, and refused
    // outside local and testing whatever it says.
    'dev_login' => filter_var(env('ADMIN_IDENTITY_DEV_LOGIN', false), FILTER_VALIDATE_BOOL),

    'blocklist_path' => config_path('admin-password-blocklist.txt'),
    // Whether this deployment has an admin surface at all. Off by default; a deployment that forgets to set it
    // answers 503 on /api/v1/admin and logs at error level, and the storefront keeps selling.
    // `ADMIN_IDENTITY_SYNTHETIC` is the name this variable had before it was renamed, and it still works for one
    // release so an existing deployment does not lose its panel on upgrade. Nothing new should use it.
    'enabled' => env('ADMIN_IDENTITY_ENABLED', env('ADMIN_IDENTITY_SYNTHETIC', false)),
    'owner_preview' => (bool) env('ADMIN_IDENTITY_OWNER_PREVIEW', false),
    'origin' => env('ADMIN_IDENTITY_ORIGIN', 'http://127.0.0.1:5174'),
    'idle' => 30 * 60,
    'absolute' => 8 * 3600,
    'mfa' => 60 * 60,
    'restricted' => 10 * 60,
    'fresh' => 5 * 60,
    'challenge' => 2 * 60,
    'activation' => 24 * 3600,
    'staff_recovery' => 24 * 3600,
    'retention_attempt_days' => (int) env('ADMIN_IDENTITY_ATTEMPT_DAYS', 180),
    'retention_lifecycle_months' => (int) env('ADMIN_IDENTITY_LIFECYCLE_MONTHS', 12),
];
