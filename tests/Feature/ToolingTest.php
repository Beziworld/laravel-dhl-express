<?php

declare(strict_types=1);

use Beziworld\DhlExpress\Data\Parcel;
use Beziworld\DhlExpress\Data\Party;
use Beziworld\DhlExpress\DhlExpressConfig;
use Beziworld\DhlExpress\DhlExpressManager;
use Beziworld\DhlExpress\Exceptions\ApiException;
use Beziworld\DhlExpress\Facades\DhlExpress;
use Beziworld\DhlExpress\Support\HttpLogger;
use Beziworld\DhlExpress\Support\RetryPolicy;
use Beziworld\DhlExpress\Tests\TestCase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\AssertionFailedError;

it('retries rate limited and failed reads up to the configured attempts', function (): void {
    config()->set('dhl-express.retry.attempts', 2);
    Http::fake([TestCase::API . '/shipments/*' => Http::response([], 429)]);

    expect(fn() => DhlExpress::track('1234567890'))->toThrow(ApiException::class);

    Http::assertSentCount(2);
});

it('does not retry client errors', function (): void {
    Http::fake([TestCase::API . '/shipments/*' => Http::response(['detail' => 'No Shipment Found', 'status' => '404'], 404)]);

    expect(fn() => DhlExpress::track('1234567890'))->toThrow(ApiException::class);

    Http::assertSentCount(1);
});

it('never retries a pickup cancellation', function (): void {
    Http::fake([TestCase::API . '/pickups/*' => Http::response([], 503)]);

    expect(fn() => DhlExpress::cancelPickup('PRG1', 'Jan'))->toThrow(ApiException::class);

    Http::assertSentCount(1);
});

it('can disable retrying', function (): void {
    config()->set('dhl-express.retry.attempts', 1);
    Http::fake([TestCase::API . '/shipments/*' => Http::response([], 500)]);

    expect(fn() => DhlExpress::track('1234567890'))->toThrow(ApiException::class);

    Http::assertSentCount(1);
});

it('retries connection errors and wraps the last one', function (): void {
    $attempts = 0;
    Http::fake([TestCase::API . '/*' => function () use (&$attempts): never {
        $attempts++;

        throw new ConnectionException('timed out');
    }]);

    expect(fn() => DhlExpress::track('1234567890'))->toThrow(ApiException::class)
        ->and($attempts)->toBe(3);
});

it('reads the retry options, including the keys of earlier releases', function (): void {
    $config = DhlExpressConfig::fromArray(['username' => 'a', 'password' => 'b', 'retry' => ['attempts' => 5, 'sleep' => 50]]);
    $legacy = DhlExpressConfig::fromArray(['username' => 'a', 'password' => 'b', 'retries' => 1, 'retry_delay' => 300]);

    expect($config->retryPolicy())->toEqual(new RetryPolicy(5, 50))
        ->and($legacy->retryPolicy())->toEqual(new RetryPolicy(2, 300))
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
        ->and(RetryPolicy::isTransientResponse(new Response(new GuzzleHttp\Psr7\Response(429, ['Retry-After' => '10']))))->toBeFalse()
        ->and(RetryPolicy::isTransientStatus(503))->toBeTrue()
        ->and(RetryPolicy::isTransientStatus(404))->toBeFalse();
});

it('logs requests to the configured channel without credentials', function (): void {
    config()->set('dhl-express.log.channel', 'dhl-test');
    $logger = Mockery::mock(Psr\Log\LoggerInterface::class);
    $logger->shouldReceive('log')->once()->withArgs(fn(string $level, string $message, array $context): bool => $level === 'info'
        && $message === 'DHL Express API request'
        && $context['method'] === 'GET'
        && $context['status'] === 200
        && is_int($context['duration_ms'])
        && ! str_contains(json_encode($context, JSON_THROW_ON_ERROR), 'api-secret'));
    Log::shouldReceive('channel')->with('dhl-test')->andReturn($logger);
    Http::fake([TestCase::API . '/shipments/*' => Http::response(TestCase::fixture('tracking'))]);

    app()->forgetInstance(DhlExpressManager::class);
    DhlExpress::clearResolvedInstances();

    expect(DhlExpress::track('9356579890')->isDelivered())->toBeTrue();
});

it('masks credential-like query parameters in logged URLs', function (): void {
    expect(HttpLogger::maskedUrl('https://user:pw@api.test/v1/x?apiKey=abc&page=2&access_token=t'))
        ->toBe('https://api.test/v1/x?apiKey=***&page=2&access_token=***')
        ->and(HttpLogger::maskedUrl('https://api.test/v1/x'))->toBe('https://api.test/v1/x');
});

it('adds a section to the about command', function (): void {
    Artisan::call('about', ['--only' => 'dhl_express', '--json' => true]);

    $about = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

    expect($about['d_h_l_express'])->toMatchArray(['environment' => 'sandbox', 'connections' => 1, 'tracking_resolver' => 'none', 'log_channel' => 'none'])
        ->and(json_encode($about, JSON_THROW_ON_ERROR))->not->toContain('api-secret');
});

it('pings the API', function (): void {
    DhlExpress::fake();

    $this->artisan('dhl-express:ping')->expectsOutputToContain('credentials accepted')->assertSuccessful();
});

it('reports a failed ping', function (): void {
    Http::fake([TestCase::API . '/address-validate*' => Http::response(['reasons' => [['msg' => 'Invalid Credentials']]], 401)]);

    $this->artisan('dhl-express:ping')->expectsOutputToContain('Invalid Credentials')->assertFailed();
});

it('fakes the whole shipment flow', function (): void {
    DhlExpress::fake();

    $shipment = DhlExpress::shipment()
        ->to(new Party('Max Mustermann', 'Potsdamer Str. 1', 'Berlin', '10785', 'DE', '+49301234'))
        ->product('P')
        ->parcel(new Parcel(1.5))
        ->description('Books')
        ->create();

    expect($shipment->trackingNumber)->toBe('1234567890')
        ->and(DhlExpress::track($shipment->trackingNumber)->latestEvent()?->typeCode)->toBe('PL')
        ->and(DhlExpress::trackMany(['1234567890']))->toHaveCount(1)
        ->and(DhlExpress::rates(['customerDetails' => []]))->toHaveCount(1);

    DhlExpress::assertShipmentCreated(fn(array $body): bool => ($body['productCode'] ?? null) === 'P');
    DhlExpress::assertTracked('1234567890');
    DhlExpress::assertSent(fn(Request $request): bool => $request->hasHeader('x-version'));
    DhlExpress::assertSentCount(4);
});

it('accepts response overrides', function (): void {
    DhlExpress::fake(['/shipments/*/tracking*' => TestCase::fixture('tracking')]);

    expect(DhlExpress::track('9356579890')->isDelivered())->toBeTrue();
});

it('fakes the production environment', function (): void {
    DhlExpress::fake();
    $client = DhlExpress::using(['username' => 'p', 'password' => 's', 'sandbox' => false]);

    expect($client->track('1234567890')->trackingNumber)->toBe('1234567890');

    DhlExpress::assertSent(fn(Request $request): bool => str_starts_with($request->url(), 'https://express.api.dhl.com/mydhlapi/shipments/'));
});

it('fails assertions when nothing matches', function (): void {
    DhlExpress::fake();
    DhlExpress::assertNothingSent();
    DhlExpress::assertNotSent();

    expect(fn() => DhlExpress::assertShipmentCreated())->toThrow(AssertionFailedError::class)
        ->and(fn() => DhlExpress::assertPickupScheduled())->toThrow(AssertionFailedError::class)
        ->and(fn() => DhlExpress::assertTracked('1'))->toThrow(AssertionFailedError::class)
        ->and(DhlExpress::recorded())->toBeEmpty();
});

it('ignores requests to other services in assertions', function (): void {
    DhlExpress::fake();
    Http::fake(['https://other.test/*' => Http::response([])]);
    Http::get('https://other.test/ping');

    DhlExpress::assertNothingSent();
});
