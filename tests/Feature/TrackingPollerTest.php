<?php

declare(strict_types=1);

use Beziworld\Geis\Events\ShipmentStatusChanged;
use Beziworld\Geis\Tests\TestCase;
use Beziworld\Geis\Tracking\TrackingPoller;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;

/**
 * Builds a status response.
 *
 * @param array<string, string> $statuses Status codes keyed by shipment number.
 * @return list<array<string, string>>
 */
function geisStatusResponse(array $statuses): array
{
    $rows = [];

    foreach ($statuses as $number => $code) {
        $rows[] = ['ShipmentNumber' => (string) $number, 'StatusCode' => $code, 'StatusName' => 'Status ' . $code];
    }

    return $rows;
}

final class GeisUndeliveredShipments
{
    /**
     * @return list<string>
     */
    public function __invoke(): array
    {
        return ['1000000000001', '1000000000002'];
    }
}

beforeEach(function (): void {
    config()->set('geis.retry.attempts', 1);
});

it('dispatches an event on the first sighting and on every change only', function (): void {
    Event::fake([ShipmentStatusChanged::class]);
    Http::fake([TestCase::SANDBOX . '/api/Shipment/Status*' => Http::sequence()
        ->push(geisStatusResponse(['1000000000001' => '20']))
        ->push(geisStatusResponse(['1000000000001' => '20']))
        ->push(geisStatusResponse(['1000000000001' => '70']))]);

    $this->artisan('geis:track', ['numbers' => ['1000000000001']])->expectsOutputToContain('1 status change(s) dispatched')->assertSuccessful();
    $this->artisan('geis:track', ['numbers' => ['1000000000001']])->expectsOutputToContain('0 status change(s) dispatched')->assertSuccessful();
    $this->artisan('geis:track', ['numbers' => ['1000000000001']])->assertSuccessful();

    Event::assertDispatchedTimes(ShipmentStatusChanged::class, 2);
    Event::assertDispatched(ShipmentStatusChanged::class, fn(ShipmentStatusChanged $event): bool => $event->trackingNumber === '1000000000001'
        && $event->previousStatus === null && $event->status === '20' && $event->event->name === 'Status 20' && $event->connection === 'default');
    Event::assertDispatched(ShipmentStatusChanged::class, fn(ShipmentStatusChanged $event): bool => $event->previousStatus === '20' && $event->status === '70');

    expect(app(TrackingPoller::class)->lastStatus('1000000000001'))->toBe('70');
});

it('tracks the numbers returned by the resolver in one batch request', function (): void {
    Event::fake([ShipmentStatusChanged::class]);
    config()->set('geis.tracking.resolver', GeisUndeliveredShipments::class);
    Http::fake([TestCase::SANDBOX . '/api/Shipment/Status*' => Http::response(geisStatusResponse(['1000000000001' => '20', '1000000000002' => '50']))]);

    $this->artisan('geis:track')->expectsOutputToContain('2 shipment(s) checked, 2 status change(s)')->assertSuccessful();

    Event::assertDispatchedTimes(ShipmentStatusChanged::class, 2);
    Http::assertSentCount(1);
    Http::assertSent(fn(Request $request): bool => TestCase::queryValues($request, 'shipmentNumbers') === ['1000000000001', '1000000000002']);
});

it('reports numbers missing from the response without stopping the others', function (): void {
    Event::fake([ShipmentStatusChanged::class]);
    Http::fake([TestCase::SANDBOX . '/api/Shipment/Status*' => Http::response(geisStatusResponse(['1000000000001' => '20']))]);

    $this->artisan('geis:track', ['numbers' => ['9999999999999', '1000000000001']])
        ->expectsOutputToContain('9999999999999')
        ->expectsOutputToContain('1 failed')
        ->assertFailed();

    Event::assertDispatchedTimes(ShipmentStatusChanged::class, 1);
});

it('reports every number of a failed batch', function (): void {
    Http::fake([TestCase::SANDBOX . '/*' => Http::response(['ErrorCode' => 2003, 'Message' => 'No data was found.'], 404)]);

    $result = app(TrackingPoller::class)->poll(['1000000000001', '1000000000002']);

    expect($result->failed())->toBeTrue()
        ->and(array_map(strval(...), array_keys($result->failures)))->toBe(['1000000000001', '1000000000002']);
});

it('dispatches the event again when a listener failed', function (): void {
    Http::fake([TestCase::SANDBOX . '/api/Shipment/Status*' => Http::response(geisStatusResponse(['1000000000001' => '20']))]);
    $calls = 0;
    Event::listen(ShipmentStatusChanged::class, function () use (&$calls): void {
        if (++$calls === 1) {
            throw new RuntimeException('listener failed');
        }
    });

    $first = app(TrackingPoller::class)->poll(['1000000000001']);
    $second = app(TrackingPoller::class)->poll(['1000000000001', ' ', '1000000000001']);

    expect($first->failures)->toBe(['1000000000001' => 'listener failed'])
        ->and($second->changed)->toBe(['1000000000001'])
        ->and($second->checked)->toBe(1)
        ->and($calls)->toBe(2);

    app(TrackingPoller::class)->forget('1000000000001');

    expect(app(TrackingPoller::class)->lastStatus('1000000000001'))->toBeNull();
});

it('skips statuses without a code', function (): void {
    Event::fake([ShipmentStatusChanged::class]);
    Http::fake([TestCase::SANDBOX . '/api/Shipment/Status*' => Http::response([['ShipmentNumber' => '1000000000001', 'StatusCode' => null]])]);

    expect(app(TrackingPoller::class)->poll(['1000000000001'])->changed)->toBe([]);

    Event::assertNotDispatched(ShipmentStatusChanged::class);
});

it('fails without numbers and without a resolver', function (): void {
    $this->artisan('geis:track')->expectsOutputToContain('no tracking resolver configured')->assertFailed();
});

it('rejects a resolver that is not invokable', function (): void {
    config()->set('geis.tracking.resolver', stdClass::class);

    $this->artisan('geis:track')->expectsOutputToContain('must be invokable')->assertFailed();
});
