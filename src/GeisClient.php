<?php

declare(strict_types=1);

namespace Beziworld\Geis;

use Beziworld\Geis\Data\AdditionalServiceInfo;
use Beziworld\Geis\Data\CreatedShipment;
use Beziworld\Geis\Data\DeletionResult;
use Beziworld\Geis\Data\DeliveryRouting;
use Beziworld\Geis\Data\Document;
use Beziworld\Geis\Data\NumberRange;
use Beziworld\Geis\Data\PackingType;
use Beziworld\Geis\Data\PickupInfo;
use Beziworld\Geis\Data\PickupRequest;
use Beziworld\Geis\Data\RangeDetail;
use Beziworld\Geis\Data\RouteEntry;
use Beziworld\Geis\Data\Shipment;
use Beziworld\Geis\Data\ShipmentDetail;
use Beziworld\Geis\Data\ShipmentStatus;
use Beziworld\Geis\Data\ShipmentSummary;
use Beziworld\Geis\Data\StatusDefinition;
use Beziworld\Geis\Enums\LabelFormat;
use Beziworld\Geis\Enums\ShipmentKind;
use Beziworld\Geis\Exceptions\ApiException;
use Beziworld\Geis\Exceptions\AuthenticationFailed;
use Beziworld\Geis\Exceptions\ConnectionFailed;
use Beziworld\Geis\Exceptions\InvalidShipment;
use Beziworld\Geis\Exceptions\RateLimited;
use Beziworld\Geis\Support\HttpLogger;
use Beziworld\Geis\Support\RetryPolicy;
use Beziworld\Geis\Support\Values;
use DateTimeInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Sleep;
use Psr\Log\LoggerInterface;

/**
 * Client of the GService REST API for one account.
 *
 * Requests use HTTP Basic authentication with the customer code and
 * password. Read requests are retried on connection errors, HTTP 5xx and
 * HTTP 429 without Retry-After, with an exponential delay; requests that
 * create or delete something are never retried.
 * Methods that accept many shipment numbers split them into batches of 200,
 * the documented limit per call.
 */
final class GeisClient
{
    public const int BATCH_LIMIT = 200;

    public function __construct(
        private readonly HttpFactory $http,
        private readonly GeisConfig $config,
        private readonly ?string $connection = null,
        private readonly ?LoggerInterface $logger = null,
    ) {}

    public function config(): GeisConfig
    {
        return $this->config;
    }

    /**
     * Name of the configured connection; null for a client created with using().
     */
    public function connectionName(): ?string
    {
        return $this->connection;
    }

    /**
     * Starts an expedition: goods sent from the customer account; a pickup must exist for the pickup date.
     */
    public function expedition(): ShipmentBuilder
    {
        return new ShipmentBuilder(ShipmentKind::Expedition, $this, null, $this->config->senderContact);
    }

    /**
     * Starts an order: goods collected from the configured sender or another address, at the earliest on the next business day.
     */
    public function order(): ShipmentBuilder
    {
        return new ShipmentBuilder(ShipmentKind::Order, $this, $this->config->sender, $this->config->senderContact);
    }

    /**
     * Creates an expedition (POST /api/Shipment/Export) or an order (POST /api/Shipment/Order).
     *
     * The call is never retried: a timeout may still have created the shipment.
     *
     * @throws InvalidShipment When a schema rule is broken.
     */
    public function create(Shipment|ShipmentBuilder $shipment): CreatedShipment
    {
        $shipment = $shipment instanceof ShipmentBuilder ? $shipment->build() : $shipment;
        $shipment->validate();
        $path = $shipment->kind === ShipmentKind::Expedition ? '/api/Shipment/Export' : '/api/Shipment/Order';

        return CreatedShipment::fromArray($this->request('POST', $path, body: self::withoutNulls($shipment->toArray())));
    }

    /**
     * Labels of expeditions created through the web service (GET /api/Shipment/Label), one document per shipment.
     *
     * @param string|list<string> $shipmentNumbers
     * @return list<Document>
     */
    public function labels(string|array $shipmentNumbers, ?LabelFormat $format = null, ?int $position = null, ?int $resolution = null): array
    {
        $format ??= $this->config->labelFormat;
        $documents = [];

        foreach (array_chunk(self::numbers($shipmentNumbers), self::BATCH_LIMIT) as $batch) {
            $result = $this->request('GET', '/api/Shipment/Label', [
                'format' => $format->value,
                'resolution' => $format->needsResolution() ? ($resolution ?? $this->config->labelResolution) : null,
                'position' => $format->needsPosition() ? ($position ?? $this->config->labelPosition) : null,
                'shipmentNumbers' => $batch,
            ], read: true);

            foreach (Values::list($result, 'LabelData') as $index => $label) {
                $documents[] = Document::fromBase64($label['Data'] ?? null, $format, count($batch) === count(Values::list($result, 'LabelData')) ? $batch[$index] : null);
            }
        }

        return $documents;
    }

    /**
     * Pickup list (handover protocol) as PDF (GET /api/Shipment/PickupList).
     *
     * Without shipment numbers it covers every expedition planned for the date.
     *
     * @param list<string> $shipmentNumbers
     */
    public function pickupList(?DateTimeInterface $date = null, array $shipmentNumbers = []): Document
    {
        $result = $this->request('GET', '/api/Shipment/PickupList', [
            'expeditionCreateDate' => $date !== null ? Values::day($date) : null,
            'shipmentNumbers' => $shipmentNumbers,
        ], read: true);

        return Document::fromBase64($result['PickupListData'] ?? null);
    }

    /**
     * Deletes shipments that have no operational status yet (DELETE /api/Shipment).
     *
     * An order can be deleted until the day before the pickup; deleting it
     * also cancels its pickup. Check DeletionResult::$deleted for each number.
     *
     * @param string|list<string> $shipmentNumbers
     * @return list<DeletionResult>
     */
    public function delete(string|array $shipmentNumbers): array
    {
        $results = [];

        foreach (array_chunk(self::numbers($shipmentNumbers), self::BATCH_LIMIT) as $batch) {
            foreach ($this->listOf($this->request('DELETE', '/api/Shipment', ['shipmentNumbers' => $batch])) as $row) {
                $results[] = DeletionResult::fromArray($row);
            }
        }

        return $results;
    }

    /**
     * Latest status of shipments (GET /api/Shipment/Status).
     *
     * @param string|list<string> $shipmentNumbers
     * @return list<ShipmentStatus>
     */
    public function statuses(string|array $shipmentNumbers): array
    {
        $statuses = [];

        foreach (array_chunk(self::numbers($shipmentNumbers), self::BATCH_LIMIT) as $batch) {
            foreach ($this->listOf($this->request('GET', '/api/Shipment/Status', ['shipmentNumbers' => $batch], read: true)) as $row) {
                $statuses[] = ShipmentStatus::fromArray($row);
            }
        }

        return $statuses;
    }

    /**
     * Latest status of one shipment.
     */
    public function status(string $shipmentNumber): ?ShipmentStatus
    {
        return $this->statuses($shipmentNumber)[0] ?? null;
    }

    /**
     * Complete Track and Trace record by shipment number (GET /api/Shipment/Detail).
     */
    public function track(string $shipmentNumber): ShipmentDetail
    {
        return ShipmentDetail::fromArray($this->request('GET', '/api/Shipment/Detail', ['shipmentNumber' => trim($shipmentNumber)], read: true));
    }

    /**
     * Track and Trace record by the external number or the reference of the shipment.
     */
    public function trackBy(?string $partnerNumber = null, ?string $reference = null): ShipmentDetail
    {
        if ($partnerNumber === null && $reference === null) {
            throw InvalidShipment::because('a partner number or a reference is required.');
        }

        return ShipmentDetail::fromArray($this->request('GET', '/api/Shipment/Detail', ['partnerNumber' => $partnerNumber, 'shipmentReference' => $reference], read: true));
    }

    /**
     * Shipments created by the customer, filtered by batch, creation date or pickup date (GET /api/Shipment).
     *
     * @return list<ShipmentSummary>
     */
    public function shipments(?string $burstId = null, ?DateTimeInterface $created = null, ?DateTimeInterface $pickupDate = null): array
    {
        $result = $this->request('GET', '/api/Shipment', [
            'burstId' => $burstId,
            'created' => $created !== null ? Values::day($created) : null,
            'exportOrOrderDate' => $pickupDate !== null ? Values::day($pickupDate) : null,
        ], read: true);

        return array_map(ShipmentSummary::fromArray(...), $this->listOf($result));
    }

    /**
     * Creates a pickup for expeditions (POST /api/Pickup).
     *
     * @throws InvalidShipment When a schema rule is broken.
     */
    public function createPickup(PickupRequest $pickup): void
    {
        $pickup->validate();
        $this->request('POST', '/api/Pickup', body: self::withoutNulls($pickup->toArray()));
    }

    /**
     * Pickups planned for a date (GET /api/Pickup); isOrder filters orders or expeditions.
     *
     * @return list<PickupInfo>
     */
    public function pickups(DateTimeInterface $date, ?bool $isOrder = null): array
    {
        $result = $this->request('GET', '/api/Pickup', ['date' => Values::day($date), 'isOrder' => $isOrder], read: true);

        return array_map(PickupInfo::fromArray(...), Values::list($result, 'Pickups'));
    }

    /**
     * Additional services enabled for a destination country and shipment kind (GET /api/Customer/Service).
     *
     * @return list<AdditionalServiceInfo>
     */
    public function services(string $deliveryCountry = 'PL', ShipmentKind $kind = ShipmentKind::Expedition): array
    {
        $result = $this->request('GET', '/api/Customer/Service', ['deliveryCountry' => strtoupper($deliveryCountry), 'service' => $kind->value], read: true);

        return array_map(AdditionalServiceInfo::fromArray(...), $this->listOf($result));
    }

    /**
     * Packing types (handling units) allowed for the customer (GET /api/PackingType).
     *
     * @return list<PackingType>
     */
    public function packingTypes(): array
    {
        return array_map(PackingType::fromArray(...), $this->listOf($this->request('GET', '/api/PackingType', read: true)));
    }

    /**
     * Shipment statuses visible in Track and Trace (GET /api/Status).
     *
     * @return list<StatusDefinition>
     */
    public function statusDefinitions(): array
    {
        return array_map(StatusDefinition::fromArray(...), $this->listOf($this->request('GET', '/api/Status', read: true)));
    }

    /**
     * Currency codes accepted by the service (GET /api/Currency).
     *
     * @return list<string>
     */
    public function currencies(): array
    {
        return array_values(array_filter($this->listOf($this->request('GET', '/api/Currency', read: true), scalars: true), is_string(...)));
    }

    /**
     * Delivery depot and route for a recipient (GET /api/Routing/Delivery), needed only for self-printed labels.
     */
    public function deliveryRouting(string $zipCodeIn, string $countryIn = 'PL', ?string $zipCodeOut = null, ?string $countryOut = null): DeliveryRouting
    {
        $sender = $this->config->sender;

        return DeliveryRouting::fromArray($this->request('GET', '/api/Routing/Delivery', [
            'countryIn' => strtoupper($countryIn),
            'countryOut' => strtoupper($countryOut ?? $sender->country ?? 'PL'),
            'zipCodeIn' => $zipCodeIn,
            'zipCodeOut' => $zipCodeOut ?? $sender->zipCode ?? throw InvalidShipment::because('the sender zip code is required; pass it or configure geis.sender.'),
        ], read: true));
    }

    /**
     * Routing table valid on a date, up to 7 days ahead (GET /api/Routing/Table).
     *
     * @return list<RouteEntry>
     */
    public function routeTable(DateTimeInterface $date): array
    {
        return array_map(RouteEntry::fromArray(...), $this->listOf($this->request('GET', '/api/Routing/Table', ['validDate' => Values::day($date)], read: true)));
    }

    /**
     * Assigns a new range of 5000 shipment numbers (POST /api/Customer/Range); allowed when fewer than 500 numbers remain.
     */
    public function assignRange(): NumberRange
    {
        return NumberRange::fromArray($this->request('POST', '/api/Customer/Range'));
    }

    /**
     * Number ranges assigned to the customer (GET /api/Customer/Range).
     *
     * @return list<RangeDetail>
     */
    public function ranges(): array
    {
        return array_map(RangeDetail::fromArray(...), $this->listOf($this->request('GET', '/api/Customer/Range', read: true)));
    }

    /**
     * Availability check (GET /healthcheck); true when the service answers with a success status.
     */
    public function isHealthy(): bool
    {
        try {
            $response = $this->send('GET', $this->config->baseUrl() . '/healthcheck', null, 'healthcheck', 0);
        } catch (ConnectionFailed) {
            return false;
        }

        return $response->successful();
    }

    /**
     * Sends any request to GService and returns the decoded JSON body.
     *
     * @param array<string, scalar|list<scalar>|null> $query
     * @param array<array-key, mixed>|null $body
     * @return array<array-key, mixed>
     *
     * @throws AuthenticationFailed On HTTP 401.
     * @throws RateLimited On HTTP 429.
     * @throws ApiException On any other error status.
     * @throws ConnectionFailed When the service cannot be reached.
     */
    public function request(string $method, string $path, array $query = [], ?array $body = null, bool $read = false): array
    {
        $queryString = Values::query($query);
        $url = $this->config->baseUrl() . $path . ($queryString !== '' ? '?' . $queryString : '');
        $operation = $method . ' ' . $path;
        // Only read requests are repeated; a repeated create or delete could act twice.
        $response = $this->send($method, $url, $body, $operation, $read ? $this->config->readRetries : 0);
        $json = $response->json();
        $json = is_array($json) ? $json : [];

        if ($response->successful()) {
            return $json;
        }

        $status = $response->status();

        if ($status === 401) {
            throw AuthenticationFailed::fromResponse($operation, $status, $json);
        }

        if ($status === 429) {
            $retryAfter = $response->header('Retry-After');

            throw RateLimited::fromResponse($operation, $status, $json)->withRetryAfter(is_numeric($retryAfter) ? (int) $retryAfter : null);
        }

        throw ApiException::fromResponse($operation, $status, $json);
    }

    /**
     * @param array<array-key, mixed>|null $body
     */
    private function send(string $method, string $url, ?array $body, string $operation, int $retries): Response
    {
        $attempt = 0;

        while (true) {
            try {
                $request = $this->http->createPendingRequest();

                if ($this->logger !== null) {
                    $request->withMiddleware(HttpLogger::middleware($this->logger, 'Geis'));
                }

                $request = $request
                    ->timeout($this->config->timeout)
                    ->withBasicAuth($this->config->customerCode, $this->config->password)
                    ->acceptJson()
                    ->withHeaders(['Accept-Language' => $this->config->language()]);

                $response = $body !== null
                    ? $request->asJson()->send($method, $url, ['json' => $body])
                    : $request->send($method, $url);
            } catch (ConnectionException $exception) {
                if ($attempt++ < $retries) {
                    Sleep::usleep($this->config->retryPolicy()->delay($attempt) * 1000);

                    continue;
                }

                throw ConnectionFailed::during($operation, $exception);
            }

            if (RetryPolicy::isTransientResponse($response) && $attempt++ < $retries) {
                Sleep::usleep($this->config->retryPolicy()->delay($attempt) * 1000);

                continue;
            }

            return $response;
        }
    }

    /**
     * @param array<array-key, mixed> $result
     * @return ($scalars is true ? list<mixed> : list<array<array-key, mixed>>)
     */
    private function listOf(array $result, bool $scalars = false): array
    {
        if (! array_is_list($result)) {
            return [];
        }

        return $scalars ? $result : array_values(array_filter($result, is_array(...)));
    }

    /**
     * Removes null values recursively so that only the fields that are set are sent.
     *
     * @param array<array-key, mixed> $data
     * @return array<array-key, mixed>
     */
    private static function withoutNulls(array $data): array
    {
        $clean = [];

        foreach ($data as $key => $value) {
            if ($value === null) {
                continue;
            }

            $clean[$key] = is_array($value) ? self::withoutNulls($value) : $value;
        }

        return $clean;
    }

    /**
     * @param string|list<string> $numbers
     * @return list<string>
     */
    private static function numbers(string|array $numbers): array
    {
        $numbers = array_values(array_filter(array_map(trim(...), is_array($numbers) ? $numbers : [$numbers]), static fn(string $number): bool => $number !== ''));

        if ($numbers === []) {
            throw InvalidShipment::because('at least one shipment number is required.');
        }

        return $numbers;
    }
}
