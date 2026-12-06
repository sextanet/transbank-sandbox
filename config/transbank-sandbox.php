<?php

return [
    'enabled' => env('TRANSBANK_SANDBOX_ENABLED'),
    'prefix' => env('TRANSBANK_SANDBOX_PREFIX', 'transbank-sandbox'),
    'store' => env('TRANSBANK_SANDBOX_STORE'),
    'screens' => env('TRANSBANK_SANDBOX_SCREENS', 'cards'),
];
