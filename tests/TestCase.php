<?php

declare(strict_types=1);

namespace Beziworld\Geis\Tests;

use Beziworld\Geis\GeisServiceProvider;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    public const string SANDBOX = 'https://gservicetest.geis.pl';

    public const string PRODUCTION = 'https://gservice.geis.pl';

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    protected function getPackageProviders($app): array
    {
        return [GeisServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('geis.customer_code', '9999001');
        $app['config']->set('geis.password', 'secret');
        $app['config']->set('geis.sandbox', true);
        $app['config']->set('geis.retry.attempts', 2);
        $app['config']->set('geis.retry.sleep', 1);
        $app['config']->set('cache.default', 'array');
        $app['config']->set('geis.sender', [
            'name' => 'ACME Sp. z o.o.',
            'street' => 'ul. Prosta 1',
            'city' => 'Warszawa',
            'zip_code' => '00-001',
            'country' => 'PL',
            'contact' => ['name' => 'Jan Nowak', 'phone' => '+48 500 600 700', 'email' => 'magazyn@example.com'],
        ]);
    }

    /**
     * Official example from the GService OpenAPI document (gservicetest.geis.pl/swagger/v1/swagger.json).
     *
     * @return array<array-key, mixed>
     */
    public static function fixture(string $name): array
    {
        $decoded = json_decode((string) file_get_contents(__DIR__ . '/Fixtures/' . $name . '.json'), true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * Values of a query parameter, including repeated keys.
     *
     * @return list<string>
     */
    public static function queryValues(Request $request, string $key): array
    {
        $query = (string) parse_url($request->url(), PHP_URL_QUERY);
        $values = [];

        foreach (explode('&', $query) as $pair) {
            [$name, $value] = array_pad(explode('=', $pair, 2), 2, '');

            if (rawurldecode($name) === $key) {
                $values[] = rawurldecode($value);
            }
        }

        return $values;
    }

    public static function path(Request $request): string
    {
        return (string) parse_url($request->url(), PHP_URL_PATH);
    }

    public static function hasBasicAuth(Request $request): bool
    {
        return ($request->header('Authorization')[0] ?? '') === 'Basic ' . base64_encode('9999001:secret');
    }
}
