<?php

declare(strict_types=1);

namespace Beziworld\Geis;

use Beziworld\Geis\Console\CheckCommand;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\ServiceProvider;

/**
 * Registers the GService manager, the client of the default connection and the artisan command.
 */
final class GeisServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/geis.php', 'geis');

        $this->app->singleton(GeisManager::class, static fn(Application $app): GeisManager => new GeisManager(
            $app->make(HttpFactory::class),
            $app->make(Config::class),
        ));

        $this->app->bind(GeisClient::class, static fn(Application $app): GeisClient => $app->make(GeisManager::class)->connection());
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__ . '/../config/geis.php' => $this->app->configPath('geis.php')], 'geis-config');
            $this->commands([CheckCommand::class]);
        }
    }
}
