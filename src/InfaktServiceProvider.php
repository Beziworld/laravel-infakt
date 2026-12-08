<?php

declare(strict_types=1);

namespace Beziworld\Infakt;

use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\ServiceProvider;

/**
 * Registers the inFakt client and the webhook route.
 */
final class InfaktServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/infakt.php', 'infakt');

        $this->app->singleton(InfaktConfig::class, static function (Application $app): InfaktConfig {
            /** @var array<string, mixed> $config */
            $config = $app->make(Config::class)->get('infakt', []);

            return InfaktConfig::fromArray($config);
        });

        $this->app->singleton(InfaktClient::class, static fn(Application $app): InfaktClient => new InfaktClient(
            $app->make(HttpFactory::class),
            $app->make(InfaktConfig::class),
        ));
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__ . '/../config/infakt.php' => $this->app->configPath('infakt.php')], 'infakt-config');
        }

        if ((bool) $this->app->make(Config::class)->get('infakt.webhooks.enabled', false)) {
            $this->loadRoutesFrom(__DIR__ . '/../routes/infakt.php');
        }
    }
}
