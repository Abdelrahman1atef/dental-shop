<?php

return [
    // No scanner is configured for non-test runtime until the operational gate is approved.
    'synthetic_scanner_enabled' => env('CATALOG_SYNTHETIC_SCANNER', false),
    'synthetic_scanner_outcome' => env('CATALOG_SYNTHETIC_SCANNER_OUTCOME', 'unavailable'),
];
