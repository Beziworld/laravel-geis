<?php

declare(strict_types=1);

use Beziworld\Geis\Data\Contact;
use Beziworld\Geis\Data\PickupItem;
use Beziworld\Geis\Data\PickupRequest;
use Beziworld\Geis\Enums\LabelFormat;
use Beziworld\Geis\Enums\ShipmentKind;
use Beziworld\Geis\Exceptions\ApiException;
use Beziworld\Geis\Exceptions\ConnectionFailed;
use Beziworld\Geis\Exceptions\InvalidShipment;
use Beziworld\Geis\Facades\Geis;
use Beziworld\Geis\Tests\TestCase;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

it('downloads PDF labels with repeated shipment number parameters', function (): void {
    Http::fake([TestCase::SANDBOX . '/api/Shipment/Label*' => Http::response(TestCase::fixture('Shipment_GetLabel'))]);

    $labels = Geis::labels(['1234567890123', '9876543210987']);

    expect($labels)->toHaveCount(2)
        ->and($labels[0]->content)->toBe('SampleData1')
        ->and($labels[0]->shipmentNumber)->toBe('1234567890123')
        ->and($labels[1]->filename())->toBe('label-9876543210987.pdf')
        ->and($labels[1]->mimeType())->toBe('application/pdf');

    Http::assertSent(fn(Request $request): bool => $request->method() === 'GET'
        && TestCase::path($request) === '/api/Shipment/Label'
        && TestCase::hasBasicAuth($request)
        && TestCase::queryValues($request, 'format') === ['PDF']
        && TestCase::queryValues($request, 'position') === ['1']
        && TestCase::queryValues($request, 'resolution') === []
        && TestCase::queryValues($request, 'shipmentNumbers') === ['1234567890123', '9876543210987']);
});

it('sends the resolution for ZPL labels', function (): void {
    Http::fake([TestCase::SANDBOX . '/api/Shipment/Label*' => Http::response(['LabelData' => [['Data' => base64_encode('^XA^XZ')]]])]);

    $labels = Geis::labels('1234567890123', LabelFormat::Zpl, resolution: 300);

    expect($labels[0]->content)->toBe('^XA^XZ')->and($labels[0]->filename())->toBe('label-1234567890123.zpl');

    Http::assertSent(fn(Request $request): bool => TestCase::queryValues($request, 'resolution') === ['300']
        && TestCase::queryValues($request, 'position') === []
        && TestCase::queryValues($request, 'format') === ['ZPL']);
});

it('splits more than 200 shipment numbers into batches', function (): void {
    Http::fake([TestCase::SANDBOX . '/api/Shipment/Status*' => Http::response([['ShipmentNumber' => 'X', 'StatusCode' => 'DLV', 'StatusName' => 'Delivered']])]);

    $numbers = array_map(static fn(int $i): string => sprintf('%013d', $i), range(1, 250));
    $statuses = Geis::statuses($numbers);

    expect($statuses)->toHaveCount(2);
    Http::assertSentCount(2);
    Http::assertSent(fn(Request $request): bool => count(TestCase::queryValues($request, 'shipmentNumbers')) === 200);
    Http::assertSent(fn(Request $request): bool => count(TestCase::queryValues($request, 'shipmentNumbers')) === 50);
});

it('returns the latest status of shipments', function (): void {
    Http::fake([TestCase::SANDBOX . '/api/Shipment/Status*' => Http::response(TestCase::fixture('Shipment_ShipmentStatus'))]);

    $status = Geis::status('1234567890123');

    expect($status?->code)->toBe('BCK')->and($status?->name)->toBe('Back to sender');
});

it('requires shipment numbers', function (): void {
    Http::fake();

    expect(fn() => Geis::statuses([]))->toThrow(InvalidShipment::class);
    Http::assertNothingSent();
});

it('returns the full track and trace record', function (): void {
    Http::fake([TestCase::SANDBOX . '/api/Shipment/Detail*' => Http::response(TestCase::fixture('Shipment_ShipmentDetail'))]);

    $detail = Geis::track(' 5554446667890 ');

    expect($detail->shipmentNumber)->toBe('5554446667890')
        ->and($detail->customerNumber)->toBe('150F99Q654')
        ->and($detail->weight)->toBe('230.00')
        ->and($detail->codValue)->toBe('500')
        ->and($detail->deliveryDate?->toDateString())->toBe('2026-11-05')
        ->and($detail->deliveryPerson)->toBe('Karel')
        ->and($detail->recipient?->city)->toBe('Ejpovice')
        ->and($detail->sender?->street)->toBe('Vodičková 18')
        ->and($detail->history)->toHaveCount(2)
        ->and($detail->latest()?->code)->toBe('50')
        ->and($detail->colli('555444666789001'))->toHaveCount(2)
        ->and($detail->services[0]->price)->toBe('500.00')
        ->and($detail->services[0]->currency)->toBe('CZK')
        ->and($detail->rows[1]->packingType)->toBe('HP')
        ->and($detail->rows[1]->volume)->toBe('0.600');

    Http::assertSent(fn(Request $request): bool => TestCase::queryValues($request, 'shipmentNumber') === ['5554446667890']);
});

it('tracks by partner number or reference', function (): void {
    Http::fake([TestCase::SANDBOX . '/api/Shipment/Detail*' => Http::response(TestCase::fixture('Shipment_ShipmentDetail'))]);

    Geis::trackBy(reference: 'ORDER-1');

    Http::assertSent(fn(Request $request): bool => TestCase::queryValues($request, 'shipmentReference') === ['ORDER-1']
        && TestCase::queryValues($request, 'partnerNumber') === []);

    expect(fn() => Geis::trackBy())->toThrow(InvalidShipment::class);
});

it('maps 404 to ApiException', function (): void {
    Http::fake([TestCase::SANDBOX . '/api/Shipment/Detail*' => Http::response(['ErrorCode' => 2003, 'Message' => 'No data was found.'], 404)]);

    expect(fn() => Geis::track('0000000000000'))->toThrow(ApiException::class, 'No data was found');
});

it('lists shipments of a day', function (): void {
    Http::fake([TestCase::SANDBOX . '/api/Shipment?*' => Http::response(TestCase::fixture('Shipment_ListOfShipments'))]);

    $shipments = Geis::shipments(pickupDate: CarbonImmutable::parse('2026-11-05 18:00', 'Europe/Warsaw'));

    expect($shipments)->toHaveCount(3)
        ->and($shipments[0]->isOrder)->toBeTrue()
        ->and($shipments[1]->shipmentNumber)->toBe('9876543210987');

    Http::assertSent(fn(Request $request): bool => TestCase::queryValues($request, 'exportOrOrderDate') === ['2026-11-05T00:00:00']
        && TestCase::queryValues($request, 'burstId') === []);
});

it('deletes shipments and reports each result', function (): void {
    Http::fake([TestCase::SANDBOX . '/api/Shipment?*' => Http::response(TestCase::fixture('Shipment_DeleteShipment'))]);

    $results = Geis::delete(['1234567890123', '9876543210987']);

    expect($results[0]->deleted)->toBeTrue()
        ->and($results[1]->deleted)->toBeFalse()
        ->and($results[1]->errorMessage)->toContain('cannot be deleted');

    Http::assertSent(fn(Request $request): bool => $request->method() === 'DELETE'
        && TestCase::queryValues($request, 'shipmentNumbers') === ['1234567890123', '9876543210987']);
});

it('downloads the pickup list', function (): void {
    Http::fake([TestCase::SANDBOX . '/api/Shipment/PickupList*' => Http::response(TestCase::fixture('Shipment_GetPickupList'))]);

    $document = Geis::pickupList(CarbonImmutable::parse('2026-11-05', 'Europe/Warsaw'), ['1234567890123']);

    expect($document->content)->toBe('This is a sample pickup list data.')
        ->and($document->filename('pickup-list'))->toBe('pickup-list.pdf');

    Http::assertSent(fn(Request $request): bool => TestCase::queryValues($request, 'expeditionCreateDate') === ['2026-11-05T00:00:00']
        && TestCase::queryValues($request, 'shipmentNumbers') === ['1234567890123']);
});

it('creates a pickup', function (): void {
    Http::fake([TestCase::SANDBOX . '/api/Pickup' => Http::response([], 201)]);

    Geis::createPickup(new PickupRequest(
        date: CarbonImmutable::parse('2026-11-05 08:00', 'UTC'),
        contact: new Contact('Jan Nowak', '+48 500 600 700', 'magazyn@example.com'),
        count: 3,
        totalWeight: 420,
        note: 'Gate B',
        items: [new PickupItem('FP', 3, 420, 'ORDER-1')],
    ));

    $allowed = array_keys(TestCase::fixture('Pickup_CreatePickup.request'));

    Http::assertSent(fn(Request $request): bool => $request->method() === 'POST'
        && array_diff(array_keys($request->data()), $allowed) === []
        && ($request->data()['PickupDate'] ?? null) === '2026-11-05T09:00:00'
        && ($request->data()['CountItems'] ?? null) === 3
        && ($request->data()['PickUpItems'][0] ?? null) === ['CountItems' => 3, 'Weight' => 420.0, 'Type' => 'FP', 'Reference' => 'ORDER-1']);
});

it('validates pickups before sending', function (): void {
    Http::fake();

    expect(fn() => Geis::createPickup(new PickupRequest(CarbonImmutable::now(), new Contact(), 0)))->toThrow(InvalidShipment::class, 'between 1 and 99');
    Http::assertNothingSent();
});

it('lists pickups of a date', function (): void {
    Http::fake([TestCase::SANDBOX . '/api/Pickup?*' => Http::response(TestCase::fixture('Pickup_PickupInfo'))]);

    $pickups = Geis::pickups(CarbonImmutable::parse('2026-11-04', 'Europe/Warsaw'), isOrder: false);

    expect($pickups)->toHaveCount(2)
        ->and($pickups[1]->city)->toBe('Brno')
        ->and($pickups[1]->state)->toBe('Confirmed');

    Http::assertSent(fn(Request $request): bool => TestCase::queryValues($request, 'isOrder') === ['false']);
});

it('reads dictionaries', function (): void {
    Http::fake([
        TestCase::SANDBOX . '/api/Customer/Service*' => Http::response(TestCase::fixture('Customer_AddServiceList')),
        TestCase::SANDBOX . '/api/PackingType' => Http::response(TestCase::fixture('PackingType_WrapList')),
        TestCase::SANDBOX . '/api/Status' => Http::response(TestCase::fixture('Status_StatusList')),
        TestCase::SANDBOX . '/api/Currency' => Http::response(['UND', 'CZK', 'EUR', 'PLN']),
    ]);

    $services = Geis::services('de', ShipmentKind::Order);
    $types = Geis::packingTypes();
    $statuses = Geis::statusDefinitions();

    expect($services[0]->abbreviation)->toBe('ABC')
        ->and($types[0]->code)->toBe('FP')
        ->and($types[0]->returnable)->toBeTrue()
        ->and($statuses[0]->description)->toBe('Delivered')
        ->and(Geis::currencies())->toBe(['UND', 'CZK', 'EUR', 'PLN']);

    Http::assertSent(fn(Request $request): bool => TestCase::queryValues($request, 'deliveryCountry') === ['DE']
        && TestCase::queryValues($request, 'service') === ['Order']);
});

it('reads routing for self-printed labels', function (): void {
    Http::fake([
        TestCase::SANDBOX . '/api/Routing/Delivery*' => Http::response(TestCase::fixture('Routing_DeliveryRouting')),
        TestCase::SANDBOX . '/api/Routing/Table*' => Http::response(TestCase::fixture('Routing_RouteTable')),
    ]);

    $routing = Geis::deliveryRouting('30-001');
    $table = Geis::routeTable(CarbonImmutable::parse('2026-11-04', 'Europe/Warsaw'));

    expect($routing->route)->toBe('7001')
        ->and($routing->depot)->toBe('70')
        ->and($table[1]->country)->toBe('PL')
        ->and($table[1]->zipCodeFrom)->toBe('52327')
        ->and($table[1]->validDate?->toDateString())->toBe('2026-11-04');

    Http::assertSent(fn(Request $request): bool => TestCase::path($request) === '/api/Routing/Delivery'
        && TestCase::queryValues($request, 'zipCodeOut') === ['00-001']
        && TestCase::queryValues($request, 'countryOut') === ['PL']
        && TestCase::queryValues($request, 'zipCodeIn') === ['30-001']);
});

it('assigns and lists number ranges', function (): void {
    Http::fake([
        TestCase::SANDBOX . '/api/Customer/Range' => Http::sequence()
            ->push(TestCase::fixture('Customer_AssignRange'), 201)
            ->push([['RangeLow' => '1000000000001', 'RangeHigh' => '1000000005001', 'RemainingNumbers' => '4999', 'LastUsedNumber' => '1000000000001']]),
    ]);

    $range = Geis::assignRange();
    $ranges = Geis::ranges();

    expect($range->low)->toBe('1000000000001')
        ->and($range->high)->toBe('1000000005001')
        ->and($ranges[0]->remaining)->toBe(4999);

    Http::assertSent(fn(Request $request): bool => $request->method() === 'POST' && TestCase::path($request) === '/api/Customer/Range');
});

it('checks the health endpoint', function (): void {
    Http::fake([TestCase::SANDBOX . '/healthcheck' => Http::response('Healthy 1.4.1.0')]);

    expect(Geis::isHealthy())->toBeTrue();
});

it('reports an unreachable service as unhealthy', function (): void {
    Http::fake(fn() => throw new ConnectionException('down'));

    expect(Geis::isHealthy())->toBeFalse();
});

it('retries read requests after a connection error', function (): void {
    $attempts = 0;
    Http::fake(function () use (&$attempts) {
        if ($attempts++ === 0) {
            throw new ConnectionException('reset');
        }

        return Http::response(TestCase::fixture('PackingType_WrapList'));
    });

    expect(Geis::packingTypes())->toHaveCount(2)->and($attempts)->toBe(2);
});

it('gives up reads after the configured retries', function (): void {
    Http::fake(fn() => throw new ConnectionException('down'));

    expect(fn() => Geis::packingTypes())->toThrow(ConnectionFailed::class, 'GET /api/PackingType');
});

it('retries reads on HTTP 503', function (): void {
    Http::fakeSequence()->push('', 503)->push(TestCase::fixture('Status_StatusList'));

    expect(Geis::statusDefinitions())->toHaveCount(2);
    Http::assertSentCount(2);
});
