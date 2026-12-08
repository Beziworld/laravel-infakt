<?php

declare(strict_types=1);

namespace Beziworld\Infakt\Tests;

use Beziworld\Infakt\InfaktServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [InfaktServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('infakt.api_key', 'key-123');
        $app['config']->set('infakt.polling.interval_ms', 0);
        $app['config']->set('infakt.polling.attempts', 3);
        $app['config']->set('infakt.webhooks.enabled', true);
        $app['config']->set('infakt.webhooks.secret', 'whsec-test');
    }
}
