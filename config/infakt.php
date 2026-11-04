<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | API key
    |--------------------------------------------------------------------------
    |
    | Key from the inFakt panel (Settings > Other options > API). Sandbox
    | accounts are created at https://konto.sandbox-infakt.pl/rejestracja.
    |
    */

    'api_key' => env('INFAKT_API_KEY'),

    'sandbox' => (bool) env('INFAKT_SANDBOX', false),

    'timeout' => (int) env('INFAKT_TIMEOUT', 30),

    /*
    |--------------------------------------------------------------------------
    | Asynchronous tasks
    |--------------------------------------------------------------------------
    |
    | Invoices are created and marked as paid asynchronously. The blocking
    | helpers poll the task status up to "attempts" times, waiting
    | "interval_ms" milliseconds between polls.
    |
    */

    'polling' => [
        'attempts' => (int) env('INFAKT_POLL_ATTEMPTS', 20),
        'interval_ms' => (int) env('INFAKT_POLL_INTERVAL_MS', 500),
    ],

];
