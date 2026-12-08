<?php

declare(strict_types=1);

namespace Beziworld\DhlExpress\Tests;

use Beziworld\DhlExpress\DhlExpressServiceProvider;
use Illuminate\Support\Facades\Http;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    public const string API = 'https://express.api.dhl.com/mydhlapi/test';

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    protected function getPackageProviders($app): array
    {
        return [DhlExpressServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('dhl-express.retry.sleep', 1);
        $app['config']->set('cache.default', 'array');
        $app['config']->set('dhl-express.connections.default', [
            'username' => 'api-key',
            'password' => 'api-secret',
            'account_number' => '123456789',
            'sandbox' => true,
            'shipper' => [
                'name' => 'Jan Nowak',
                'company' => 'ACME Sp. z o.o.',
                'phone' => '+48500600700',
                'email' => 'shop@example.com',
                'address' => 'ul. Prosta 1',
                'city' => 'Warszawa',
                'postal_code' => '00-001',
                'country_code' => 'PL',
                'vat_number' => 'PL5250000000',
                'eori' => 'PL525000000000000',
            ],
        ]);
    }

    /**
     * @return array<array-key, mixed>
     */
    public static function fixture(string $name): array
    {
        $data = json_decode((string) file_get_contents(__DIR__ . '/Fixtures/' . $name . '.json'), true);

        return is_array($data) ? $data : [];
    }
}
