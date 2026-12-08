<?php

declare(strict_types=1);

namespace Beziworld\Geis\Testing;

use Closure;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Assert as PHPUnit;

/**
 * Test double for applications that use the Geis client.
 *
 * It works at the HTTP layer: it registers canned GService responses for
 * the test and production hosts of every instance on the application's
 * HTTP client factory, so the real client, its builders and its data
 * objects run unchanged while no request leaves the test. Assertions
 * inspect only the requests sent to the Geis hosts.
 */
final class GeisFake
{
    /**
     * Test and production hosts of the Polish, Czech and Slovak instances.
     *
     * @var list<string>
     */
    public const array HOSTS = [
        'https://gservicetest.geis.pl', 'https://gservice.geis.pl',
        'https://gservicetest.geis.cz', 'https://gservice.geis.cz',
        'https://gservicetest.geis.sk', 'https://gservice.geis.sk',
    ];

    public function __construct(private readonly HttpFactory $http) {}

    /**
     * Registers the canned responses.
     *
     * @param array<string, array<array-key, mixed>|PromiseInterface|Response|(Closure(Request): mixed)> $responses
     *        Overrides keyed by a path pattern such as "/api/Shipment/Status*" or "/api/Shipment/Export".
     *        An array becomes a JSON response with HTTP 200 (201 for created shipments).
     */
    public function fake(array $responses = []): self
    {
        $stubs = [];

        foreach ($responses + self::defaults() as $path => $response) {
            foreach (self::HOSTS as $host) {
                $stubs[$host . '/' . ltrim($path, '/')] = is_array($response)
                    ? HttpFactory::response($response, in_array($path, ['/api/Shipment/Export', '/api/Shipment/Order'], true) ? 201 : 200)
                    : $response;
            }
        }

        $this->http->fake($stubs);

        return $this;
    }

    /**
     * Asserts that at least one Geis request matched the callback.
     *
     * @param (Closure(Request): bool)|null $callback
     */
    public function assertSent(?Closure $callback = null): void
    {
        PHPUnit::assertTrue($this->recorded($callback)->isNotEmpty(), 'No matching Geis request was sent.');
    }

    /**
     * @param (Closure(Request): bool)|null $callback
     */
    public function assertNotSent(?Closure $callback = null): void
    {
        PHPUnit::assertTrue($this->recorded($callback)->isEmpty(), 'An unexpected Geis request was sent.');
    }

    public function assertSentCount(int $count): void
    {
        PHPUnit::assertCount($count, $this->recorded(), sprintf('Expected %d Geis requests, %d were sent.', $count, $this->recorded()->count()));
    }

    public function assertNothingSent(): void
    {
        $this->assertSentCount(0);
    }

    /**
     * Asserts that an expedition or an order was created, optionally matching the decoded request body.
     *
     * @param (Closure(array<array-key, mixed>): bool)|null $callback
     */
    public function assertShipmentCreated(?Closure $callback = null): void
    {
        $this->assertSent(static fn(Request $request): bool => $request->method() === 'POST'
            && in_array(self::path($request), ['/api/Shipment/Export', '/api/Shipment/Order'], true)
            && ($callback === null || $callback($request->data())));
    }

    /**
     * Asserts that a shipment was deleted, optionally the one with the given number.
     */
    public function assertShipmentDeleted(?string $shipmentNumber = null): void
    {
        $this->assertSent(static fn(Request $request): bool => $request->method() === 'DELETE'
            && self::path($request) === '/api/Shipment'
            && ($shipmentNumber === null || in_array($shipmentNumber, self::query($request, 'shipmentNumbers'), true)));
    }

    /**
     * Asserts that labels were requested, optionally for the given shipment number.
     */
    public function assertLabelRequested(?string $shipmentNumber = null): void
    {
        $this->assertSent(static fn(Request $request): bool => $request->method() === 'GET'
            && self::path($request) === '/api/Shipment/Label'
            && ($shipmentNumber === null || in_array($shipmentNumber, self::query($request, 'shipmentNumbers'), true)));
    }

    /**
     * Requests sent to Geis, optionally filtered by the callback.
     *
     * @param (Closure(Request): bool)|null $callback
     * @return Collection<int, Request>
     */
    public function recorded(?Closure $callback = null): Collection
    {
        $hosts = array_map(static fn(string $url): mixed => parse_url($url, PHP_URL_HOST), self::HOSTS);

        return $this->http->recorded()
            ->map(static fn(array $pair): Request => $pair[0])
            ->filter(static fn(Request $request): bool => in_array(parse_url($request->url(), PHP_URL_HOST), $hosts, true)
                && ($callback === null || $callback($request)))
            ->values();
    }

    /**
     * Canned responses in the shape returned by GService.
     *
     * Paths shared by several methods (listing and deleting shipments,
     * listing and creating pickups, number ranges) answer by method.
     *
     * @return array<string, array<array-key, mixed>|(Closure(Request): PromiseInterface)>
     */
    private static function defaults(): array
    {
        $byMethod = static fn(array $get, array $other): Closure => static fn(Request $request): PromiseInterface => $request->method() === 'GET'
            ? HttpFactory::response($get)
            : HttpFactory::response($other);
        $shipments = $byMethod(
            [['ShipmentNumber' => '1234567890123', 'IsOrder' => false]],
            [['ShipmentNumber' => '1234567890123', 'IsStorno' => true, 'ErrorMessage' => null]],
        );

        return [
            '/api/Shipment/Export' => ['PackNumber' => '1234567890123', 'BurstId' => 'fake-burst'],
            '/api/Shipment/Order' => ['PackNumber' => '1234567890124', 'BurstId' => 'fake-burst'],
            '/api/Shipment/Label*' => ['LabelData' => [['Data' => 'JVBERi0xLjcgbGFiZWw=']]],
            '/api/Shipment/PickupList*' => ['PickupListData' => 'JVBERi0xLjcgbGlzdA=='],
            '/api/Shipment/Status*' => [['ShipmentNumber' => '1234567890123', 'StatusCode' => '50', 'StatusName' => 'Loaded to delivery']],
            '/api/Shipment/Detail*' => [
                'ShipmentNumber' => '1234567890123',
                'Weight' => 150.0,
                'History' => [
                    ['StatusDate' => '2026-11-04T08:00:00', 'StatusName' => 'Entry depot', 'StatusCode' => '20', 'DepName' => 'Warszawa'],
                    ['StatusDate' => '2026-11-05T07:00:00', 'StatusName' => 'Loaded to delivery', 'StatusCode' => '50', 'DepName' => 'Warszawa'],
                ],
                'ColliHistory' => [],
                'Services' => [],
                'Rows' => [],
            ],
            '/api/Shipment?*' => $shipments,
            '/api/Shipment' => $shipments,
            '/api/Pickup*' => $byMethod(['Pickups' => []], []),
            '/api/Customer/Service*' => [['Code' => '1000', 'Abbreviation' => 'COD', 'Description' => 'Cash on delivery']],
            '/api/Customer/Range' => $byMethod(
                [['RangeLow' => '1000000000001', 'RangeHigh' => '1000000005001', 'RemainingNumbers' => '5000', 'LastUsedNumber' => null]],
                ['RangeLow' => '1000000000001', 'RangeHigh' => '1000000005001'],
            ),
            '/api/PackingType' => [['Code' => 'FP', 'Description' => 'EUR pallet', 'Returnable' => true]],
            '/api/Status' => [['Code' => '70', 'Description' => 'Delivered'], ['Code' => '50', 'Description' => 'Loaded to delivery']],
            '/api/Currency' => ['PLN', 'EUR', 'CZK'],
            '/api/Routing/Delivery*' => ['DeliveryRoute' => '7001', 'DepCode' => '70'],
            '/api/Routing/Table*' => [],
            '/healthcheck' => [],
        ];
    }

    /**
     * Values of a query parameter, including repeated keys.
     *
     * @return list<string>
     */
    private static function query(Request $request, string $key): array
    {
        $values = [];

        foreach (explode('&', (string) parse_url($request->url(), PHP_URL_QUERY)) as $pair) {
            [$name, $value] = array_pad(explode('=', $pair, 2), 2, '');

            if (rawurldecode($name) === $key) {
                $values[] = rawurldecode($value);
            }
        }

        return $values;
    }

    private static function path(Request $request): string
    {
        $path = parse_url($request->url(), PHP_URL_PATH);

        return is_string($path) ? $path : '';
    }
}
