<?php

declare(strict_types=1);

namespace Beziworld\Geis;

use Beziworld\Geis\Exceptions\InvalidConfiguration;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Http\Client\Factory as HttpFactory;
use Psr\Log\LoggerInterface;

/**
 * Resolves GService clients for any number of accounts.
 *
 * Named connections (each with its own customer code, instance and sender)
 * are defined in config/geis.php, in the same way as database connections;
 * options outside "connections" are shared defaults. Clients for
 * credentials stored at runtime (for example per tenant in the database)
 * are created with using(). Calls made directly on the manager go to the
 * default connection.
 *
 * @mixin GeisClient
 */
final class GeisManager
{
    /** @var array<string, GeisClient> */
    private array $clients = [];

    public function __construct(
        private readonly HttpFactory $http,
        private readonly Config $config,
        private readonly ?LoggerInterface $logger = null,
    ) {}

    /**
     * Client of a configured connection; the default connection when no name is given.
     *
     * @throws InvalidConfiguration When the connection is not defined or incomplete.
     */
    public function connection(?string $name = null): GeisClient
    {
        $name ??= $this->getDefaultConnection();

        return $this->clients[$name] ??= new GeisClient($this->http, $this->configFor($name), $name, $this->logger);
    }

    /**
     * Client for credentials provided at runtime, merged with the shared options.
     *
     * @param GeisConfig|array<string, mixed> $config Keys as in a connection: customer_code, password, country, sandbox, sender, ...
     */
    public function using(GeisConfig|array $config): GeisClient
    {
        return new GeisClient($this->http, $config instanceof GeisConfig ? $config : GeisConfig::fromArray(self::merge($this->shared(), $config)), logger: $this->logger);
    }

    public function getDefaultConnection(): string
    {
        $default = $this->config->get('geis.default');

        return is_string($default) && $default !== '' ? $default : 'default';
    }

    /**
     * Names of the configured connections.
     *
     * @return list<string>
     */
    public function connectionNames(): array
    {
        $connections = $this->config->get('geis.connections');

        if (! is_array($connections) || $connections === []) {
            return [$this->getDefaultConnection()];
        }

        return array_map(strval(...), array_keys($connections));
    }

    /**
     * Forgets resolved clients, for example after the configuration changed.
     */
    public function purge(?string $name = null): void
    {
        if ($name === null) {
            $this->clients = [];

            return;
        }

        unset($this->clients[$name]);
    }

    /**
     * @param array<array-key, mixed> $arguments
     */
    public function __call(string $method, array $arguments): mixed
    {
        $callable = [$this->connection(), $method];

        if (! is_callable($callable)) {
            throw new \BadMethodCallException(sprintf('Method %s::%s does not exist.', GeisClient::class, $method));
        }

        return $callable(...$arguments);
    }

    private function configFor(string $name): GeisConfig
    {
        $connections = $this->config->get('geis.connections');

        if (! is_array($connections) || $connections === []) {
            if ($name !== $this->getDefaultConnection()) {
                throw InvalidConfiguration::unknownConnection($name);
            }

            return GeisConfig::fromArray($this->shared());
        }

        $connection = $connections[$name] ?? null;

        if (! is_array($connection)) {
            throw InvalidConfiguration::unknownConnection($name);
        }

        return GeisConfig::fromArray(self::merge($this->shared(), $connection));
    }

    /**
     * Applies connection options over the shared ones; empty values (unset environment variables) do not override.
     *
     * @param array<string, mixed> $shared
     * @param array<array-key, mixed> $connection
     * @return array<string, mixed>
     */
    private static function merge(array $shared, array $connection): array
    {
        foreach ($connection as $key => $value) {
            if ($value === null || $value === '') {
                continue;
            }

            $key = (string) $key;
            $shared[$key] = is_array($value) && is_array($shared[$key] ?? null) ? self::merge($shared[$key], $value) : $value;
        }

        return $shared;
    }

    /**
     * Options shared by every connection: everything outside "default" and "connections".
     *
     * @return array<string, mixed>
     */
    private function shared(): array
    {
        $config = $this->config->get('geis', []);
        $config = is_array($config) ? $config : [];
        unset($config['default'], $config['connections']);

        /** @var array<string, mixed> $config */
        return $config;
    }
}
