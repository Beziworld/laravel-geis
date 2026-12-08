<?php

declare(strict_types=1);

namespace Beziworld\Geis;

use Beziworld\Geis\Console\CheckCommand;
use Beziworld\Geis\Console\TrackCommand;
use Composer\InstalledVersions;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\Console\AboutCommand;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\ServiceProvider;
use Psr\Log\LoggerInterface;

/**
 * Registers the GService manager, the client of the default connection, the artisan commands
 * and the "about" section.
 */
final class GeisServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/geis.php', 'geis');

        $this->app->singleton(GeisManager::class, static function (Application $app): GeisManager {
            $channel = $app->make(Config::class)->get('geis.log.channel');
            $logger = is_string($channel) && $channel !== '' ? $app->make('log')->channel($channel) : null;

            return new GeisManager(
                $app->make(HttpFactory::class),
                $app->make(Config::class),
                $logger instanceof LoggerInterface ? $logger : null,
            );
        });

        $this->app->bind(GeisClient::class, static fn(Application $app): GeisClient => $app->make(GeisManager::class)->connection());
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__ . '/../config/geis.php' => $this->app->configPath('geis.php')], 'geis-config');

            $this->commands([CheckCommand::class, TrackCommand::class]);
            $this->registerAboutSection();
        }
    }

    /**
     * Adds a "Geis" section to "php artisan about" without revealing any credential.
     */
    private function registerAboutSection(): void
    {
        if (! class_exists(AboutCommand::class)) {
            return;
        }

        AboutCommand::add('Geis', function (): array {
            $config = $this->app->make(Config::class);
            $default = $config->get('geis.default');
            $default = is_string($default) && $default !== '' ? $default : 'default';
            $connections = $config->get('geis.connections');
            $connections = is_array($connections) ? $connections : [];
            $connection = is_array($connections[$default] ?? null) ? $connections[$default] : [];
            $value = static fn(string $key): mixed => $connection[$key] ?? $config->get('geis.' . $key);
            $configured = static fn(string $key): bool => is_scalar($value($key)) && trim((string) $value($key)) !== '';
            $country = $value('country');
            $resolver = $config->get('geis.tracking.resolver');

            return [
                'Version' => InstalledVersions::isInstalled('beziworld/laravel-geis')
                    ? (string) InstalledVersions::getPrettyVersion('beziworld/laravel-geis')
                    : 'unknown',
                'Environment' => sprintf('%s (%s)', filter_var($value('sandbox') ?? false, FILTER_VALIDATE_BOOL) ? 'sandbox' : 'production', is_string($country) && $country !== '' ? strtolower($country) : 'pl'),
                'Credentials' => $configured('customer_code') && $configured('password')
                    ? '<fg=green;options=bold>CONFIGURED</>'
                    : '<fg=yellow;options=bold>MISSING</>',
                'Connections' => max(1, count($connections)),
                'Tracking resolver' => is_string($resolver) && $resolver !== '' ? $resolver : 'none',
                'Log channel' => is_string($channel = $config->get('geis.log.channel')) && $channel !== '' ? $channel : 'none',
            ];
        });
    }
}
