<?php

declare(strict_types=1);

namespace Beziworld\Geis\Tracking;

use Beziworld\Geis\Data\ShipmentStatus;
use Beziworld\Geis\Events\ShipmentStatusChanged;
use Beziworld\Geis\Exceptions\ApiException;
use Beziworld\Geis\Exceptions\InvalidConfiguration;
use Beziworld\Geis\GeisClient;
use Beziworld\Geis\GeisManager;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Events\Dispatcher;
use Throwable;

/**
 * Detects status changes of Geis shipments by polling GService.
 *
 * Statuses are read in batches of up to BATCH_SIZE numbers per request
 * (GET /api/Shipment/Status).
 *
 * The last status seen for every tracking number is kept in the cache
 * (tracking.cache_store, tracking.ttl). ShipmentStatusChanged is
 * dispatched when the current status differs from the remembered one,
 * including the first time a number is seen. The status is stored only
 * after the event has been dispatched, so a failing listener leads to the
 * event being dispatched again on the next run. A failure for one number
 * is recorded in the result and does not stop the others.
 */
final class TrackingPoller
{
    public const int DEFAULT_TTL = 60 * 60 * 24 * 30;

    /** Maximum number of shipment numbers accepted by one status request. */
    public const int BATCH_SIZE = GeisClient::BATCH_LIMIT;

    public function __construct(
        private readonly GeisManager $manager,
        private readonly CacheFactory $cache,
        private readonly Dispatcher $events,
        private readonly Config $config,
        private readonly Container $container,
    ) {}

    /**
     * Tracks the given numbers, or the numbers returned by the configured resolver when null.
     *
     * @param iterable<mixed>|null $numbers
     */
    public function poll(?iterable $numbers = null, ?string $connection = null): TrackingResult
    {
        $client = $this->manager->connection($connection);
        $numbers = self::normalize($numbers ?? $this->resolve());
        $changed = [];
        $failures = [];

        foreach (array_chunk($numbers, self::BATCH_SIZE) as $batch) {
            try {
                $shipments = [];

                foreach ($client->statuses($batch) as $status) {
                    if ($status->shipmentNumber !== null) {
                        $shipments[$status->shipmentNumber] = $status;
                    }
                }
            } catch (Throwable $exception) {
                foreach ($batch as $number) {
                    $failures[$number] = $exception->getMessage();
                }

                continue;
            }

            foreach ($batch as $number) {
                try {
                    $status = $shipments[$number] ?? throw ApiException::fromResponse('GET /api/Shipment/Status', 404, ['Message' => sprintf('No status was returned for %s.', $number)]);

                    if ($this->check($client, $number, $status)) {
                        $changed[] = $number;
                    }
                } catch (Throwable $exception) {
                    $failures[$number] = $exception->getMessage();
                }
            }
        }

        return new TrackingResult(count($numbers), $changed, $failures);
    }

    /**
     * Whether a tracking resolver is configured.
     */
    public function hasResolver(): bool
    {
        $resolver = $this->config->get('geis.tracking.resolver');

        return is_string($resolver) && $resolver !== '';
    }

    /**
     * Status last seen for a tracking number, or null when it has not been tracked yet.
     */
    public function lastStatus(string $trackingNumber, ?string $connection = null): ?string
    {
        $status = $this->repository()->get($this->key($connection ?? $this->manager->getDefaultConnection(), $trackingNumber));

        return is_string($status) ? $status : null;
    }

    /**
     * Forgets the remembered status, so the next run dispatches the event again.
     */
    public function forget(string $trackingNumber, ?string $connection = null): void
    {
        $this->repository()->forget($this->key($connection ?? $this->manager->getDefaultConnection(), $trackingNumber));
    }

    /**
     * Compares the status of a shipment with the remembered one and dispatches the event on a change.
     */
    private function check(GeisClient $client, string $number, ShipmentStatus $event): bool
    {
        if ($event->code === null) {
            return false;
        }

        $connection = $client->connectionName() ?? 'default';
        $key = $this->key($connection, $number);
        $previous = $this->repository()->get($key);
        $previous = is_string($previous) ? $previous : null;
        $changed = $previous !== $event->code;

        if ($changed) {
            $this->events->dispatch(new ShipmentStatusChanged($number, $event, $previous, $event->code, $connection));
        }

        $this->repository()->put($key, $event->code, $this->ttl());

        return $changed;
    }

    /**
     * @return iterable<mixed>
     *
     * @throws InvalidConfiguration When the resolver is missing or not invokable.
     */
    private function resolve(): iterable
    {
        if (! $this->hasResolver()) {
            throw InvalidConfiguration::invalid('tracking.resolver', 'no tracking numbers given and no tracking resolver configured.');
        }

        $resolver = $this->container->make((string) $this->config->get('geis.tracking.resolver'));

        if (! is_callable($resolver)) {
            throw InvalidConfiguration::invalid('tracking.resolver', sprintf('%s must be invokable.', get_debug_type($resolver)));
        }

        $numbers = $resolver();

        return is_iterable($numbers) ? $numbers : [];
    }

    /**
     * @param iterable<mixed> $numbers
     * @return list<string>
     */
    private static function normalize(iterable $numbers): array
    {
        $unique = [];

        foreach ($numbers as $number) {
            if (is_scalar($number) && ($number = trim((string) $number)) !== '') {
                $unique[$number] = true;
            }
        }

        return array_map(strval(...), array_keys($unique));
    }

    private function key(string $connection, string $number): string
    {
        return sprintf('geis:tracking:%s:%s', $connection, $number);
    }

    private function ttl(): int
    {
        $ttl = $this->config->get('geis.tracking.ttl');

        return is_numeric($ttl) && (int) $ttl > 0 ? (int) $ttl : self::DEFAULT_TTL;
    }

    private function repository(): Repository
    {
        $store = $this->config->get('geis.tracking.cache_store');

        return $this->cache->store(is_string($store) && $store !== '' ? $store : null);
    }
}
