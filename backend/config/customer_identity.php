<?php

return [
    // One-click local sign-in. Off unless a developer turns it on, and refused
    // outside local and testing whatever it says.
    'dev_login' => filter_var(env('CUSTOMER_IDENTITY_DEV_LOGIN', false), FILTER_VALIDATE_BOOL),

    'enabled' => (bool) env('CUSTOMER_IDENTITY_ENABLED', false),
    'project_id' => env('FIREBASE_PROJECT_ID'),
    'credentials' => env('FIREBASE_CREDENTIALS'),
    'auth_emulator_host' => env('FIREBASE_AUTH_EMULATOR_HOST'),
    'web_origin' => env('CUSTOMER_WEB_ORIGIN', 'http://127.0.0.1:5175'),
    'mobile_api_origins' => array_filter(explode(',', (string) env('CUSTOMER_MOBILE_API_ORIGINS', ''))),
    'session_cookie' => '__Host-dental-customer',
    'csrf_cookie' => '__Host-dental-customer-csrf',
    'session_lifetime_seconds' => 7 * 24 * 60 * 60,
    'fresh_auth_seconds' => 5 * 60,
    // Both cookies this identity sets are `__Host-` names, and a `__Host-` cookie must
    // be Secure or the browser discards it. Setting this false therefore does not give
    // the browser a plain cookie, it gives it an invalid one and every session and
    // guest cart silently loses its token. Keep it true; a plain-http run on localhost
    // or 127.0.0.1 still works, because browsers treat those origins as secure.
    'secure_cookies' => (bool) env('CUSTOMER_IDENTITY_SECURE_COOKIES', true),
];
