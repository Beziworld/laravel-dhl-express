<?php

declare(strict_types=1);

namespace Beziworld\DhlExpress;

use Beziworld\DhlExpress\Console\CheckCommand;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\ServiceProvider;

/**
 * Registers the DHL Express connection manager and the client of the default connection.
 */
final class DhlExpressServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/dhl-express.php', 'dhl-express');

        $this->app->singleton(DhlExpressManager::class, static fn(Application $app): DhlExpressManager => new DhlExpressManager(
            $app->make(HttpFactory::class),
            $app->make(Config::class),
            $app->bound(Dispatcher::class) ? $app->make(Dispatcher::class) : null,
        ));

        $this->app->bind(DhlExpressClient::class, static fn(Application $app): DhlExpressClient => $app->make(DhlExpressManager::class)->connection());
        $this->app->bind(DhlExpressConfig::class, static fn(Application $app): DhlExpressConfig => $app->make(DhlExpressClient::class)->config());
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__ . '/../config/dhl-express.php' => $this->app->configPath('dhl-express.php')], 'dhl-express-config');

            $this->commands([CheckCommand::class]);
        }
    }
}
