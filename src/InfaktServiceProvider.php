<?php

declare(strict_types=1);

namespace Beziworld\Infakt;

use Beziworld\Infakt\Console\PingCommand;
use Composer\InstalledVersions;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\Console\AboutCommand;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\ServiceProvider;
use Psr\Log\LoggerInterface;

/**
 * Registers the inFakt client, the webhook route, the console command and
 * the "about" section.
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

        $this->app->singleton(InfaktClient::class, static function (Application $app): InfaktClient {
            $config = $app->make(InfaktConfig::class);

            $logger = $config->logChannel === null ? null : $app->make('log')->channel($config->logChannel);

            return new InfaktClient(
                $app->make(HttpFactory::class),
                $config,
                $logger instanceof LoggerInterface ? $logger : null,
            );
        });
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__ . '/../config/infakt.php' => $this->app->configPath('infakt.php')], 'infakt-config');
            $this->commands([PingCommand::class]);
            $this->registerAboutSection();
        }

        if ((bool) $this->app->make(Config::class)->get('infakt.webhooks.enabled', false)) {
            $this->loadRoutesFrom(__DIR__ . '/../routes/infakt.php');
        }
    }

    /**
     * Adds an "inFakt" section to "php artisan about" without revealing any credential.
     */
    private function registerAboutSection(): void
    {
        if (! class_exists(AboutCommand::class)) {
            return;
        }

        AboutCommand::add('inFakt', function (): array {
            $config = $this->app->make(Config::class);
            $configured = static fn(string $key): bool => is_string($value = $config->get($key)) && trim($value) !== '';
            $status = static fn(bool $set): string => $set ? '<fg=green;options=bold>CONFIGURED</>' : '<fg=yellow;options=bold>MISSING</>';
            $webhooks = (bool) $config->get('infakt.webhooks.enabled', false);

            return [
                'Version' => InstalledVersions::isInstalled('beziworld/laravel-infakt')
                    ? (string) InstalledVersions::getPrettyVersion('beziworld/laravel-infakt')
                    : 'unknown',
                'Environment' => (bool) $config->get('infakt.sandbox', false) ? 'sandbox' : 'production',
                'API key' => $status($configured('infakt.api_key')),
                'Webhooks' => $webhooks
                    ? '/' . ltrim((string) $config->get('infakt.webhooks.path', 'infakt/webhook'), '/')
                    : 'disabled',
                'Webhook secret' => $webhooks ? $status($configured('infakt.webhooks.secret')) : 'not used',
                'Log channel' => is_string($channel = $config->get('infakt.log.channel')) && $channel !== '' ? $channel : 'none',
            ];
        });
    }
}
