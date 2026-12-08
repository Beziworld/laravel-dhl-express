<?php

declare(strict_types=1);

namespace Beziworld\DhlExpress;

use Beziworld\DhlExpress\Exceptions\InvalidConfiguration;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Http\Client\Factory as HttpFactory;
use Psr\Log\LoggerInterface;

/**
 * Resolves DHL Express clients for any number of accounts.
 *
 * Named connections are defined in config/dhl-express.php in the same way as
 * database connections; options outside "connections" are shared defaults.
 * Clients for credentials stored at runtime (for example per tenant) are
 * created with using(). Calls made directly on the manager go to the
 * default connection.
 *
 * @mixin DhlExpressClient
 */
final class DhlExpressManager
{
    /** @var array<string, DhlExpressClient> */
    private array $clients = [];

    public function __construct(
        private readonly HttpFactory $http,
        private readonly Config $config,
        private readonly ?Dispatcher $events = null,
        private readonly ?LoggerInterface $logger = null,
    ) {}

    /**
     * Client of a configured connection; the default connection when no name is given.
     *
     * @throws InvalidConfiguration When the connection is not defined or incomplete.
     */
    public function connection(?string $name = null): DhlExpressClient
    {
        $name ??= $this->getDefaultConnection();

        return $this->clients[$name] ??= $this->make($this->configFor($name), $name);
    }

    /**
     * Client for credentials provided at runtime, merged with the shared options.
     *
     * @param DhlExpressConfig|array<string, mixed> $config Keys as in a connection: username, password, account_number, shipper, ...
     */
    public function using(DhlExpressConfig|array $config, string $name = 'runtime'): DhlExpressClient
    {
        return $this->make($config instanceof DhlExpressConfig ? $config : DhlExpressConfig::fromArray(self::merge($this->shared(), $config)), $name);
    }

    public function getDefaultConnection(): string
    {
        $default = $this->config->get('dhl-express.default');

        return is_string($default) && $default !== '' ? $default : 'default';
    }

    /**
     * Names of the configured connections.
     *
     * @return list<string>
     */
    public function connectionNames(): array
    {
        $connections = $this->config->get('dhl-express.connections');

        return is_array($connections) && $connections !== [] ? array_map(strval(...), array_keys($connections)) : [$this->getDefaultConnection()];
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
            throw new \BadMethodCallException(sprintf('Method %s::%s does not exist.', DhlExpressClient::class, $method));
        }

        return $callable(...$arguments);
    }

    private function make(DhlExpressConfig $config, string $name): DhlExpressClient
    {
        return new DhlExpressClient($config, $this->http, $this->events, $name, $this->logger);
    }

    private function configFor(string $name): DhlExpressConfig
    {
        $connections = $this->config->get('dhl-express.connections');

        if (! is_array($connections) || $connections === []) {
            if ($name !== $this->getDefaultConnection()) {
                throw InvalidConfiguration::unknownConnection($name);
            }

            return DhlExpressConfig::fromArray($this->shared());
        }

        $connection = $connections[$name] ?? null;

        if (! is_array($connection)) {
            throw InvalidConfiguration::unknownConnection($name);
        }

        return DhlExpressConfig::fromArray(self::merge($this->shared(), $connection));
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
            if ($value !== null && $value !== '') {
                $shared[(string) $key] = $value;
            }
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
        $config = $this->config->get('dhl-express', []);
        $config = is_array($config) ? $config : [];
        unset($config['default'], $config['connections']);

        /** @var array<string, mixed> $config */
        return $config;
    }
}
