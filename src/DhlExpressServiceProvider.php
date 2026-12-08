<?php

declare(strict_types=1);

namespace Beziworld\DhlExpress;

use Beziworld\DhlExpress\Console\CheckCommand;
use Beziworld\DhlExpress\Console\TrackCommand;
use Composer\InstalledVersions;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\Console\AboutCommand;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\ServiceProvider;
use Psr\Log\LoggerInterface;

/**
 * Registers the DHL Express connection manager, the client of the default connection,
 * the console commands and the "about" section.
 */
final class DhlExpressServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/dhl-express.php', 'dhl-express');

        $this->app->singleton(DhlExpressManager::class, static function (Application $app): DhlExpressManager {
            $channel = $app->make(Config::class)->get('dhl-express.log.channel');
            $logger = is_string($channel) && $channel !== '' ? $app->make('log')->channel($channel) : null;

            return new DhlExpressManager(
                $app->make(HttpFactory::class),
                $app->make(Config::class),
                $app->bound(Dispatcher::class) ? $app->make(Dispatcher::class) : null,
                $logger instanceof LoggerInterface ? $logger : null,
            );
        });

        $this->app->bind(DhlExpressClient::class, static fn(Application $app): DhlExpressClient => $app->make(DhlExpressManager::class)->connection());
        $this->app->bind(DhlExpressConfig::class, static fn(Application $app): DhlExpressConfig => $app->make(DhlExpressClient::class)->config());
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__ . '/../config/dhl-express.php' => $this->app->configPath('dhl-express.php')], 'dhl-express-config');

            $this->commands([CheckCommand::class, TrackCommand::class]);
            $this->registerAboutSection();
        }
    }

    /**
     * Adds a "DHL Express" section to "php artisan about" without revealing any credential.
     */
    private function registerAboutSection(): void
    {
        if (! class_exists(AboutCommand::class)) {
            return;
        }

        AboutCommand::add('DHL Express', function (): array {
            $config = $this->app->make(Config::class);
            $default = $config->get('dhl-express.default');
            $default = is_string($default) && $default !== '' ? $default : 'default';
            $connections = $config->get('dhl-express.connections');
            $connections = is_array($connections) ? $connections : [];
            $connection = is_array($connections[$default] ?? null) ? $connections[$default] : [];
            $value = static fn(string $key): mixed => $connection[$key] ?? $config->get('dhl-express.' . $key);
            $configured = static fn(string $key): bool => is_scalar($value($key)) && trim((string) $value($key)) !== '';
            $resolver = $config->get('dhl-express.tracking.resolver');

            return [
                'Version' => InstalledVersions::isInstalled('beziworld/laravel-dhl-express')
                    ? (string) InstalledVersions::getPrettyVersion('beziworld/laravel-dhl-express')
                    : 'unknown',
                'Environment' => filter_var($value('sandbox') ?? false, FILTER_VALIDATE_BOOL) ? 'sandbox' : 'production',
                'Credentials' => $configured('username') && $configured('password')
                    ? '<fg=green;options=bold>CONFIGURED</>'
                    : '<fg=yellow;options=bold>MISSING</>',
                'Connections' => max(1, count($connections)),
                'Tracking resolver' => is_string($resolver) && $resolver !== '' ? $resolver : 'none',
                'Log channel' => is_string($channel = $config->get('dhl-express.log.channel')) && $channel !== '' ? $channel : 'none',
            ];
        });
    }
}
