<?php

declare(strict_types=1);

use Beziworld\Infakt\Http\Controllers\WebhookController;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Route;

$middleware = Config::get('infakt.webhooks.middleware', []);

Route::post((string) Config::get('infakt.webhooks.path', 'infakt/webhook'), WebhookController::class)
    ->middleware(is_array($middleware) ? $middleware : [])
    ->name((string) Config::get('infakt.webhooks.name', 'infakt.webhook'));
