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

    /*
    |--------------------------------------------------------------------------
    | Retries and logging
    |--------------------------------------------------------------------------
    |
    | Connection errors, HTTP 429 and 5xx responses of read-only requests
    | (documents, PDF and XML downloads, task and KSeF status checks) are
    | retried with an exponential delay (attempts is the total number of
    | tries, 1 disables retrying). Creating documents, sending e-mails,
    | marking as paid and submitting to KSeF are never retried, because the
    | API has no idempotency key and a repeat could duplicate them.
    |
    | Set a log channel to record the method, URL, status and duration of
    | every request. Bodies, headers and the API key are never logged.
    |
    */

    'retry' => [
        'attempts' => (int) env('INFAKT_RETRY_ATTEMPTS', 3),
        'sleep' => (int) env('INFAKT_RETRY_SLEEP', 200),
    ],

    'log' => [
        'channel' => env('INFAKT_LOG_CHANNEL'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Webhooks
    |--------------------------------------------------------------------------
    |
    | Route receiving inFakt webhook events. Add its URL in the inFakt
    | application (Settings > Other options > Webhooks), verify it there and
    | store the secret key generated for it in INFAKT_WEBHOOK_SECRET. Every
    | event is verified with the HMAC-SHA256 signature of the raw body.
    |
    */

    'webhooks' => [
        'enabled' => (bool) env('INFAKT_WEBHOOKS_ENABLED', false),
        'secret' => env('INFAKT_WEBHOOK_SECRET'),
        'path' => env('INFAKT_WEBHOOK_PATH', 'infakt/webhook'),
        'name' => 'infakt.webhook',
        'middleware' => ['api'],
    ],

];
