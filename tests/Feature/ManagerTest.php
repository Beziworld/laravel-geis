<?php

declare(strict_types=1);

use Beziworld\Geis\Enums\Country;
use Beziworld\Geis\Enums\LabelFormat;
use Beziworld\Geis\Exceptions\InvalidConfiguration;
use Beziworld\Geis\Facades\Geis;
use Beziworld\Geis\GeisClient;
use Beziworld\Geis\GeisConfig;
use Beziworld\Geis\GeisManager;
use Beziworld\Geis\Tests\TestCase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

it('resolves the default connection', function (): void {
    $client = app(GeisClient::class);

    expect($client->connectionName())->toBe('default')
        ->and($client->config()->baseUrl())->toBe(TestCase::SANDBOX)
        ->and($client->config()->language())->toBe('pl-PL')
        ->and($client->config()->sender?->city)->toBe('Warszawa')
        ->and($client->config()->senderContact?->phone)->toBe('+48 500 600 700')
        ->and(app(GeisManager::class)->connection())->toBe(app(GeisManager::class)->connection());
});

it('builds the base URL for every instance', function (): void {
    expect(Country::Poland->baseUrl(false))->toBe(TestCase::PRODUCTION)
        ->and(Country::Czechia->baseUrl(true))->toBe('https://gservicetest.geis.cz')
        ->and(Country::Slovakia->baseUrl(false))->toBe('https://gservice.geis.sk')
        ->and(Country::Czechia->language())->toBe('cs-CZ');
});

it('supports named connections on other instances', function (): void {
    config()->set('geis.connections', [
        'default' => [],
        'cz' => ['customer_code' => 'CZ1', 'password' => 'p', 'country' => 'cz', 'language' => 'en-GB'],
    ]);

    Http::fake(['https://gservicetest.geis.cz/api/PackingType' => Http::response([])]);

    Geis::connection('cz')->packingTypes();

    expect(Geis::connectionNames())->toBe(['default', 'cz']);

    Http::assertSent(fn(Request $request): bool => $request->header('Authorization')[0] === 'Basic ' . base64_encode('CZ1:p')
        && $request->header('Accept-Language')[0] === 'en-GB');
});

it('creates clients for runtime credentials', function (): void {
    Http::fake([TestCase::SANDBOX . '/api/Status' => Http::response([])]);

    $client = Geis::using(['customer_code' => 'T7', 'password' => 'x']);
    $client->statusDefinitions();

    expect($client->connectionName())->toBeNull();
    Http::assertSent(fn(Request $request): bool => $request->header('Authorization')[0] === 'Basic ' . base64_encode('T7:x'));
});

it('accepts a config object with a custom base URL', function (): void {
    $client = Geis::using(new GeisConfig('c', 'p', baseUrl: 'https://proxy.example.com/'));

    expect($client->config()->baseUrl())->toBe('https://proxy.example.com');
});

it('reads label defaults and rejects invalid values', function (): void {
    $config = GeisConfig::fromArray(['customer_code' => 'c', 'password' => 'p', 'label' => ['format' => 'zpl', 'resolution' => 300, 'position' => 0]]);

    expect($config->labelFormat)->toBe(LabelFormat::Zpl)
        ->and($config->labelResolution)->toBe(300)
        ->and($config->labelPosition)->toBe(1)
        ->and($config->sender)->toBeNull()
        ->and(fn() => GeisConfig::fromArray(['customer_code' => 'c', 'password' => 'p', 'country' => 'de']))->toThrow(InvalidConfiguration::class, 'country')
        ->and(fn() => GeisConfig::fromArray(['customer_code' => 'c', 'password' => 'p', 'label' => ['resolution' => 150]]))->toThrow(InvalidConfiguration::class, '200 or 300')
        ->and(fn() => GeisConfig::fromArray(['customer_code' => 'c', 'password' => 'p', 'label' => ['format' => 'GIF']]))->toThrow(InvalidConfiguration::class, 'label.format');
});

it('throws for missing credentials and unknown connections', function (): void {
    expect(fn() => Geis::connection('missing'))->toThrow(InvalidConfiguration::class, 'connection "missing"');

    config()->set('geis.password', null);
    Geis::purge();

    expect(fn() => Geis::connection())->toThrow(InvalidConfiguration::class, 'GEIS_PASSWORD');
});

it('rejects unknown methods on the manager', function (): void {
    app(GeisManager::class)->doesNotExist();
})->throws(BadMethodCallException::class);

it('runs the check command', function (): void {
    Http::fake([
        TestCase::SANDBOX . '/api/PackingType' => Http::response(TestCase::fixture('PackingType_WrapList')),
        TestCase::SANDBOX . '/api/Customer/Service*' => Http::response(TestCase::fixture('Customer_AddServiceList')),
    ]);

    $this->artisan('geis:check')
        ->expectsOutputToContain('Connected to https://gservicetest.geis.pl as 9999001')
        ->expectsTable(['Packing type', 'Description', 'Returnable'], [['FP', 'EUR pallet', 'yes'], ['HP', 'Half-pallet', 'no']])
        ->assertSuccessful();
});

it('reports check command failures', function (): void {
    Http::fake([TestCase::SANDBOX . '/*' => Http::response(['ErrorCode' => 1000, 'Message' => 'Access denied.'], 401)]);

    $this->artisan('geis:check', ['--connection' => 'default'])
        ->expectsOutputToContain('Access denied')
        ->assertFailed();
});
