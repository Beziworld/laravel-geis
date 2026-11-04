<?php

declare(strict_types=1);

use Beziworld\Geis\Data\Address;
use Beziworld\Geis\Data\Contact;
use Beziworld\Geis\Data\Item;
use Beziworld\Geis\Data\SubItem;
use Beziworld\Geis\Enums\ProductCategory;
use Beziworld\Geis\Exceptions\ApiException;
use Beziworld\Geis\Exceptions\AuthenticationFailed;
use Beziworld\Geis\Exceptions\ConnectionFailed;
use Beziworld\Geis\Exceptions\InvalidShipment;
use Beziworld\Geis\Exceptions\RateLimited;
use Beziworld\Geis\Facades\Geis;
use Beziworld\Geis\Tests\TestCase;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

function geisRecipient(): Address
{
    return new Address('Hurtownia Kowalski', 'ul. Długa 5', 'Kraków', '30-001');
}

function nextDay(): CarbonImmutable
{
    return CarbonImmutable::parse('2026-11-05 15:30', 'Europe/Warsaw');
}

it('creates an expedition with the builder', function (): void {
    Http::fake([TestCase::SANDBOX . '/api/Shipment/Export' => Http::response(TestCase::fixture('Shipment_InsertExport'), 201)]);

    $created = Geis::expedition()
        ->to(geisRecipient(), new Contact('Anna Kowalska', '+48 600 700 800', 'anna@example.com'))
        ->pickupDate(nextDay())
        ->units('FP', 150, description: 'Books', reference: 'ROW-1', length: 1.2, width: 0.8, height: 1.5, subItems: [new SubItem('PC', '123456789')])
        ->units('hp', 80.555)
        ->cashOnDelivery('1 499,90', 'pln', '20261105', 'PL61 1090 1014 0000 0712 1981 2874')
        ->insurance(2000, 'PLN')
        ->sms('+48 600 700 800')
        ->category(ProductCategory::B2B)
        ->reference('ORDER-1')
        ->partnerNumber('ERP 1001')
        ->burstId('Batch 1')
        ->note('Fragile')
        ->driverNote('Ramp 3')
        ->send();

    expect($created->packNumber)->toBe('1234567890123')
        ->and($created->burstId)->toBe('Burst number 1');

    Http::assertSent(function (Request $request): bool {
        $body = $request->data();
        $items = is_array($body['ExportItems'] ?? null) ? $body['ExportItems'] : [];
        $services = is_array($body['ExportServices'] ?? null) ? $body['ExportServices'] : [];

        return $request->method() === 'POST'
            && $request->url() === TestCase::SANDBOX . '/api/Shipment/Export'
            && TestCase::hasBasicAuth($request)
            && $request->header('Accept')[0] === 'application/json'
            && $request->header('Accept-Language')[0] === 'pl-PL'
            && str_starts_with($request->header('Content-Type')[0], 'application/json')
            && ($body['PickUpDate'] ?? null) === '2026-11-05T00:00:00'
            && ($body['DeliveryAddress'] ?? null) === ['Name' => 'Hurtownia Kowalski', 'Street' => 'ul. Długa 5', 'City' => 'Kraków', 'ZipCode' => '30-001', 'Country' => 'PL']
            && ($body['DeliveryContact']['Phone'] ?? null) === '+48 600 700 800'
            && ($body['SenderContact']['FullName'] ?? null) === 'Jan Nowak'
            && ! array_key_exists('CoverAddress', $body)
            && ! array_key_exists('ShipmentNumber', $body)
            && count($items) === 2
            && ($items[0]['Type'] ?? null) === 'FP'
            && ($items[0]['Length'] ?? null) === 1.2
            && ($items[0]['SubItems'][0] ?? null) === ['Type' => 'PC', 'Number' => '123456789']
            && ($items[1]['Type'] ?? null) === 'HP'
            && ($items[1]['Weight'] ?? null) === 80.56
            && ($services[0] ?? null) === ['Code' => 'COD', 'Parameter_1' => '1499.90', 'Parameter_2' => 'PLN', 'Parameter_3' => '20261105', 'Parameter_4' => 'PL61109010140000071219812874']
            && ($services[1] ?? null) === ['Code' => 'POJ', 'Parameter_1' => '2000.00', 'Parameter_2' => 'PLN']
            && ($services[2]['Code'] ?? null) === 'SMS'
            && ($body['ProductCategory'] ?? null) === 'B2B'
            && ($body['Reference'] ?? null) === 'ORDER-1'
            && ($body['PartnerNumber'] ?? null) === 'ERP 1001'
            && ($body['NoteDriver'] ?? null) === 'Ramp 3'
            && ($body['ExWorks'] ?? null) === false
            && ($body['PersonalPickUp'] ?? null) === false;
    });
});

it('sends only fields that exist in the official expedition example', function (): void {
    Http::fake([TestCase::SANDBOX . '/api/Shipment/Export' => Http::response(TestCase::fixture('Shipment_InsertExport'), 201)]);

    Geis::expedition()->to(geisRecipient(), new Contact('A', '+48 600 700 800', 'a@example.com'))->from(new Address('Shop', 'ul. Prosta 1', 'Warszawa', '00-001'))
        ->pickupDate(nextDay())->units('FP', 100)->shipmentNumber('1000000000123')->personalPickup()->exWorks()->homeDelivery()->send();

    $allowed = array_keys(TestCase::fixture('Shipment_InsertExport.request'));

    Http::assertSent(fn(Request $request): bool => array_diff(array_keys($request->data()), $allowed) === []
        && ($request->data()['CoverAddress']['City'] ?? null) === 'Warszawa'
        && ($request->data()['ShipmentNumber'] ?? null) === '1000000000123'
        && ($request->data()['PersonalPickUp'] ?? null) === true
        && ($request->data()['ProductCategory'] ?? null) === 'HDS');
});

it('creates an order collected from the configured sender', function (): void {
    Http::fake([TestCase::SANDBOX . '/api/Shipment/Order' => Http::response(TestCase::fixture('Shipment_InsertOrder'), 201)]);

    $created = Geis::order()->to(geisRecipient())->pickupDate(nextDay())->units('FP', 300, 2)->totals(300, 1.5)->send();

    expect($created->packNumber)->toBe('1234567890123');

    $allowed = array_keys(TestCase::fixture('Shipment_InsertOrder.request'));

    Http::assertSent(fn(Request $request): bool => $request->url() === TestCase::SANDBOX . '/api/Shipment/Order'
        && array_diff(array_keys($request->data()), $allowed) === []
        && ($request->data()['SenderAddress']['Name'] ?? null) === 'ACME Sp. z o.o.'
        && ($request->data()['Weight'] ?? null) === 300.0
        && ($request->data()['Volume'] ?? null) === 1.5
        && ($request->data()['ExportItems'][0]['CountItems'] ?? null) === 2);
});

it('accepts a prepared shipment object', function (): void {
    Http::fake([TestCase::SANDBOX . '/api/Shipment/Export' => Http::response(['PackNumber' => '5554446667890'], 201)]);

    $shipment = Geis::expedition()->to(geisRecipient())->pickupDate(nextDay())->item(new Item('FP', 10))->build();

    expect(Geis::create($shipment)->packNumber)->toBe('5554446667890');
});

it('rejects invalid shipments before sending', function (callable $build, string $message): void {
    Http::fake();

    expect(fn() => $build()->send())->toThrow(InvalidShipment::class, $message);
    Http::assertNothingSent();
})->with([
    'no recipient' => [fn() => Geis::expedition()->pickupDate(nextDay())->units('FP', 1), 'recipient is not set'],
    'no pickup date' => [fn() => Geis::expedition()->to(geisRecipient())->units('FP', 1), 'pickup date is not set'],
    'no items' => [fn() => Geis::expedition()->to(geisRecipient())->pickupDate(nextDay()), 'at least one item'],
    'zero weight' => [fn() => Geis::expedition()->to(geisRecipient())->pickupDate(nextDay())->units('FP', 0), 'weight must be greater than 0'],
    'bad packing type' => [fn() => Geis::expedition()->to(geisRecipient())->pickupDate(nextDay())->units('PALLET', 5), 'packing type'],
    'zero count' => [fn() => Geis::expedition()->to(geisRecipient())->pickupDate(nextDay())->units('FP', 5, 0), 'count must be at least 1'],
    'zip too long' => [fn() => Geis::expedition()->to(new Address('A', 'B', 'C', '12345678901'))->pickupDate(nextDay())->units('FP', 1), 'zip code is longer than 10'],
    'bad country' => [fn() => Geis::expedition()->to(new Address('A', 'B', 'C', '1', 'POL'))->pickupDate(nextDay())->units('FP', 1), 'alpha-2'],
    'bad phone' => [fn() => Geis::expedition()->to(geisRecipient(), new Contact(phone: '600700800'))->pickupDate(nextDay())->units('FP', 1), 'international format'],
    'bad email' => [fn() => Geis::expedition()->to(geisRecipient(), new Contact(email: 'nope'))->pickupDate(nextDay())->units('FP', 1), 'e-mail is invalid'],
    'reference too long' => [fn() => Geis::expedition()->to(geisRecipient())->pickupDate(nextDay())->units('FP', 1)->reference(str_repeat('x', 31)), 'reference is longer than 30'],
    'bad own number' => [fn() => Geis::expedition()->to(geisRecipient())->pickupDate(nextDay())->units('FP', 1)->shipmentNumber('123'), 'exactly 13'],
    'order with own number' => [fn() => Geis::order()->to(geisRecipient())->pickupDate(nextDay())->units('FP', 1)->shipmentNumber('1000000000123'), 'expeditions only'],
    'expedition with totals' => [fn() => Geis::expedition()->to(geisRecipient())->pickupDate(nextDay())->units('FP', 1)->totals(5), 'orders only'],
    'too many sub-items' => [fn() => Geis::expedition()->to(geisRecipient())->pickupDate(nextDay())->units('FP', 1, subItems: array_fill(0, 11, new SubItem('PC'))), 'at most 10 sub-items'],
]);

it('requires a collection address for orders', function (): void {
    config()->set('geis.sender', []);
    Geis::purge();
    Http::fake();

    expect(fn() => Geis::order()->to(geisRecipient())->pickupDate(nextDay())->units('FP', 1)->send())->toThrow(InvalidShipment::class, 'sender (collection) address');
});

it('maps API errors to ApiException with code and status', function (): void {
    Http::fake([TestCase::SANDBOX . '/api/Shipment/Export' => Http::response(['ErrorCode' => 3146, 'Message' => "Recipient's zip code is not in a valid format."], 400)]);

    try {
        Geis::expedition()->to(geisRecipient())->pickupDate(nextDay())->units('FP', 1)->send();
        $this->fail('Expected exception');
    } catch (ApiException $exception) {
        expect($exception->errorCode())->toBe(3146)
            ->and($exception->httpStatus())->toBe(400)
            ->and($exception->apiMessage())->toContain('zip code')
            ->and($exception->operation())->toBe('POST /api/Shipment/Export')
            ->and($exception->body())->toHaveKey('ErrorCode')
            ->and($exception->getMessage())->toContain('code 3146');
    }
});

it('maps HTTP 401 to AuthenticationFailed', function (): void {
    Http::fake([TestCase::SANDBOX . '/*' => Http::response(['ErrorCode' => 1000, 'Message' => 'Access denied. Please check login.'], 401)]);

    expect(fn() => Geis::expedition()->to(geisRecipient())->pickupDate(nextDay())->units('FP', 1)->send())->toThrow(AuthenticationFailed::class, 'Access denied');
});

it('maps HTTP 429 to RateLimited with Retry-After', function (): void {
    Http::fake([TestCase::SANDBOX . '/*' => Http::response(['ErrorCode' => 2064, 'Message' => 'Number of requests for method is exceeded.'], 429, ['Retry-After' => '3600'])]);

    try {
        Geis::packingTypes();
        $this->fail('Expected exception');
    } catch (RateLimited $exception) {
        expect($exception->retryAfter())->toBe(3600)->and($exception->errorCode())->toBe(2064);
    }

    Http::assertSentCount(1);
});

it('never retries shipment creation', function (): void {
    $attempts = 0;
    Http::fake(function () use (&$attempts): never {
        $attempts++;

        throw new ConnectionException('timeout');
    });

    expect(fn() => Geis::expedition()->to(geisRecipient())->pickupDate(nextDay())->units('FP', 1)->send())->toThrow(ConnectionFailed::class)
        ->and($attempts)->toBe(1);
});

it('does not retry a 503 on writes', function (): void {
    Http::fakeSequence()->push(['ErrorCode' => 9999, 'Message' => 'Unexpected Error!'], 503)->push(['PackNumber' => 'X'], 201);

    expect(fn() => Geis::expedition()->to(geisRecipient())->pickupDate(nextDay())->units('FP', 1)->send())->toThrow(ApiException::class, 'Unexpected Error');
    Http::assertSentCount(1);
});
