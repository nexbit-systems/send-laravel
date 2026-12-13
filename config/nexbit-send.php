<?php

// Merged into config('services.nexbit'); set values in .env or in config/services.php.
return [
    'key' => env('NEXBIT_SEND_API_KEY'),
    'base_url' => env('NEXBIT_SEND_API_URL'),
    'timeout' => env('NEXBIT_SEND_TIMEOUT', 30),
    'max_retries' => env('NEXBIT_SEND_MAX_RETRIES', 2),
    'account' => env('NEXBIT_SEND_ACCOUNT'),
];
