<?php

declare(strict_types=1);

use Beziworld\Geis\Exceptions\ApiException;
use Beziworld\Geis\Exceptions\ConnectionFailed;
use Beziworld\Geis\Facades\Geis;
use Beziworld\Geis\GeisConfig;
use Beziworld\Geis\GeisManager;
use Beziworld\Geis\Support\HttpLogger;
use Beziworld\Geis\Support\RetryPolicy;
use Beziworld\Geis\Tests\TestCase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\AssertionFailedError;

it('retries reads on HTTP 500 and 429 without Retry-After up to the configured attempts', function (): void {
    config()->set('geis.retry.attempts', 3);
    Http::fake([TestCase::SANDBOX . '/*' => Http::sequence()->push([], 500)->push([], 429)->push([], 500)]);

    expect(fn() => Geis::packingTypes())->toThrow(ApiException::class);

    Http::assertSentCount(3);
});

it('does not retry client errors', function (): void {
    Http::fake([TestCase::SANDBOX . '/*' => Http::response(['ErrorCode' => 2003, 'Message' => 'No data was found.'], 404)]);

    expect(fn() => Geis::track('1'))->toThrow(ApiException::class);

    Http::assertSentCount(1);
});

it('never retries a deletion', function (): void {
    Http::fake([TestCase::SANDBOX . '/*' => Http::response([], 503)]);

    expect(fn() => Geis::delete('1234567890123'))->toThrow(ApiException::class);

    Http::assertSentCount(1);
});

it('can disable retrying', function (): void {
    config()->set('geis.retry.attempts', 1);
    $attempts = 0;
    Http::fake(function () use (&$attempts): never {
        $attempts++;

        throw new ConnectionException('down');
    });

    expect(fn() => Geis::packingTypes())->toThrow(ConnectionFailed::class)
        ->and($attempts)->toBe(1);
});

it('reads the retry options, including the key of earlier releases', function (): void {
    $config = GeisConfig::fromArray(['customer_code' => 'a', 'password' => 'b', 'retry' => ['attempts' => 5, 'sleep' => 50]]);
    $legacy = GeisConfig::fromArray(['customer_code' => 'a', 'password' => 'b', 'read_retries' => 1]);

    expect($config->retryPolicy())->toEqual(new RetryPolicy(5, 50))
        ->and($legacy->retryPolicy())->toEqual(new RetryPolicy(2, 200))
        ->and($config->retryPolicy()->delay(3))->toBe(200);
});

it('applies the retry policy to pending requests', function (): void {
    Http::fake(['https://other.test/*' => Http::sequence()->push([], 503)->push(['ok' => true])]);

    $response = (new RetryPolicy(2, 1))->apply(Http::createPendingRequest())->get('https://other.test/x');

    expect($response->json('ok'))->toBeTrue()
        ->and((new RetryPolicy(1))->apply($request = new PendingRequest()))->toBe($request);
});

it('classifies transient failures', function (): void {
    expect(RetryPolicy::isTransient(new ConnectionException('x')))->toBeTrue()
        ->and(RetryPolicy::isTransient(new RuntimeException('x')))->toBeFalse()
        ->and(RetryPolicy::isTransientResponse(new Response(new GuzzleHttp\Psr7\Response(429))))->toBeTrue()
        ->and(RetryPolicy::isTransientResponse(new Response(new GuzzleHttp\Psr7\Response(429, ['Retry-After' => '3600']))))->toBeFalse()
        ->and(RetryPolicy::isTransientStatus(503))->toBeTrue()
        ->and(RetryPolicy::isTransientStatus(404))->toBeFalse();
});

it('logs requests to the configured channel without credentials', function (): void {
    config()->set('geis.log.channel', 'geis-test');
    $logger = Mockery::mock(Psr\Log\LoggerInterface::class);
    $logger->shouldReceive('log')->once()->withArgs(fn(string $level, string $message, array $context): bool => $level === 'info'
        && $message === 'Geis API request'
        && $context['method'] === 'GET'
        && $context['url'] === TestCase::SANDBOX . '/api/PackingType'
        && $context['status'] === 200
        && is_int($context['duration_ms'])
        && ! str_contains(json_encode($context, JSON_THROW_ON_ERROR), 'secret'));
    Log::shouldReceive('channel')->with('geis-test')->andReturn($logger);
    Http::fake([TestCase::SANDBOX . '/api/PackingType' => Http::response(TestCase::fixture('PackingType_WrapList'))]);

    app()->forgetInstance(GeisManager::class);
    Geis::clearResolvedInstances();

    expect(Geis::packingTypes())->toHaveCount(2);
});

it('masks credential-like query parameters in logged URLs', function (): void {
    expect(HttpLogger::maskedUrl('https://user:pw@api.test/v1/x?apiKey=abc&page=2&access_token=t'))
        ->toBe('https://api.test/v1/x?apiKey=***&page=2&access_token=***')
        ->and(HttpLogger::maskedUrl('https://api.test/v1/x'))->toBe('https://api.test/v1/x');
});

it('adds a section to the about command', function (): void {
    Artisan::call('about', ['--only' => 'geis', '--json' => true]);

    $about = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

    expect($about['geis'])->toMatchArray(['environment' => 'sandbox (pl)', 'connections' => 1, 'tracking_resolver' => 'none', 'log_channel' => 'none'])
        ->and(json_encode($about, JSON_THROW_ON_ERROR))->not->toContain('secret');
});

it('pings the API', function (): void {
    Geis::fake();

    $this->artisan('geis:ping')->expectsOutputToContain('Connected to https://gservicetest.geis.pl')->assertSuccessful();
});

it('reports a failed ping', function (): void {
    Http::fake([TestCase::SANDBOX . '/*' => Http::response(['ErrorCode' => 1001, 'Message' => 'Invalid credentials'], 401)]);

    $this->artisan('geis:ping')->expectsOutputToContain('Invalid credentials')->assertFailed();
});

it('fakes the whole shipment flow', function (): void {
    Geis::fake();

    $created = Geis::expedition()
        ->to(geisRecipient())
        ->pickupDate(nextDay())
        ->units('FP', 150)
        ->reference('ORDER-7')
        ->send();

    $labels = Geis::labels($created->packNumber);
    $status = Geis::status($created->packNumber);
    $detail = Geis::track($created->packNumber);
    $deleted = Geis::delete($created->packNumber);

    expect($created->packNumber)->toBe('1234567890123')
        ->and($labels)->toHaveCount(1)
        ->and($status?->code)->toBe('50')
        ->and($detail->history)->toHaveCount(2)
        ->and($deleted[0]->deleted)->toBeTrue()
        ->and(Geis::shipments())->toHaveCount(1)
        ->and(Geis::isHealthy())->toBeTrue();

    Geis::assertShipmentCreated(fn(array $body): bool => str_contains(json_encode($body, JSON_THROW_ON_ERROR), 'ORDER-7'));
    Geis::assertLabelRequested('1234567890123');
    Geis::assertShipmentDeleted('1234567890123');
    Geis::assertSent(fn(Request $request): bool => $request->hasHeader('Authorization'));
    Geis::assertSentCount(7);
});

it('accepts response overrides', function (): void {
    Geis::fake(['/api/Shipment/Status*' => [['ShipmentNumber' => '1', 'StatusCode' => '70', 'StatusName' => 'Delivered']]]);

    expect(Geis::status('1')?->name)->toBe('Delivered');
});

it('fakes the other instances', function (): void {
    Geis::fake();
    $client = Geis::using(['customer_code' => 'c', 'password' => 'p', 'country' => 'cz', 'sandbox' => false]);

    expect($client->packingTypes())->toHaveCount(1);

    Geis::assertSent(fn(Request $request): bool => str_starts_with($request->url(), 'https://gservice.geis.cz/api/PackingType'));
});

it('fails assertions when nothing matches', function (): void {
    Geis::fake();
    Geis::assertNothingSent();
    Geis::assertNotSent();

    expect(fn() => Geis::assertShipmentCreated())->toThrow(AssertionFailedError::class)
        ->and(fn() => Geis::assertShipmentDeleted('1'))->toThrow(AssertionFailedError::class)
        ->and(fn() => Geis::assertLabelRequested())->toThrow(AssertionFailedError::class)
        ->and(Geis::recorded())->toBeEmpty();
});

it('ignores requests to other services in assertions', function (): void {
    Geis::fake();
    Http::fake(['https://other.test/*' => Http::response([])]);
    Http::get('https://other.test/ping');

    Geis::assertNothingSent();
});
