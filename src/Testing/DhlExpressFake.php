<?php

declare(strict_types=1);

namespace Beziworld\DhlExpress\Testing;

use Closure;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Assert as PHPUnit;

/**
 * Test double for applications that use the DHL Express client.
 *
 * It works at the HTTP layer: it registers canned MyDHL API responses for
 * the test and production environments on the application's HTTP client
 * factory, so the real client, its builders and its data objects run
 * unchanged while no request leaves the test. Assertions inspect only the
 * requests sent to the DHL Express host.
 */
final class DhlExpressFake
{
    /**
     * Base URLs of the test and production environments; both live on one host.
     *
     * @var list<string>
     */
    public const array BASE_URLS = ['https://express.api.dhl.com/mydhlapi/test', 'https://express.api.dhl.com/mydhlapi'];

    public const string HOST = 'express.api.dhl.com';

    public function __construct(private readonly HttpFactory $http) {}

    /**
     * Registers the canned responses.
     *
     * @param array<string, array<array-key, mixed>|PromiseInterface|Response|(Closure(Request): mixed)> $responses
     *        Overrides keyed by a path relative to the base URL, such as "/tracking*" or "/shipments*".
     *        An array becomes a JSON response with HTTP 200.
     */
    public function fake(array $responses = []): self
    {
        $stubs = [];

        foreach ($responses + self::defaults() as $path => $response) {
            foreach (self::BASE_URLS as $base) {
                $stubs[$base . '/' . ltrim($path, '/')] = is_array($response) ? HttpFactory::response($response) : $response;
            }
        }

        $this->http->fake($stubs);

        return $this;
    }

    /**
     * Asserts that at least one DHL Express request matched the callback.
     *
     * @param (Closure(Request): bool)|null $callback
     */
    public function assertSent(?Closure $callback = null): void
    {
        PHPUnit::assertTrue($this->recorded($callback)->isNotEmpty(), 'No matching DHL Express request was sent.');
    }

    /**
     * @param (Closure(Request): bool)|null $callback
     */
    public function assertNotSent(?Closure $callback = null): void
    {
        PHPUnit::assertTrue($this->recorded($callback)->isEmpty(), 'An unexpected DHL Express request was sent.');
    }

    public function assertSentCount(int $count): void
    {
        PHPUnit::assertCount($count, $this->recorded(), sprintf('Expected %d DHL Express requests, %d were sent.', $count, $this->recorded()->count()));
    }

    public function assertNothingSent(): void
    {
        $this->assertSentCount(0);
    }

    /**
     * Asserts that a shipment was created, optionally matching the decoded request body.
     *
     * Validation-only requests (validateDataOnly=true) are not counted.
     *
     * @param (Closure(array<array-key, mixed>): bool)|null $callback
     */
    public function assertShipmentCreated(?Closure $callback = null): void
    {
        $this->assertSent(static fn(Request $request): bool => $request->method() === 'POST'
            && str_ends_with(self::path($request), '/shipments')
            && ! str_contains($request->url(), 'validateDataOnly=true')
            && ($callback === null || $callback($request->data())));
    }

    /**
     * Asserts that a courier pickup was booked, optionally matching the decoded request body.
     *
     * @param (Closure(array<array-key, mixed>): bool)|null $callback
     */
    public function assertPickupScheduled(?Closure $callback = null): void
    {
        $this->assertSent(static fn(Request $request): bool => $request->method() === 'POST'
            && str_ends_with(self::path($request), '/pickups')
            && ($callback === null || $callback($request->data())));
    }

    /**
     * Asserts that a shipment was tracked, optionally the one with the given number (single or batch tracking).
     */
    public function assertTracked(?string $trackingNumber = null): void
    {
        $this->assertSent(static fn(Request $request): bool => $request->method() === 'GET'
            && str_ends_with(self::path($request), '/tracking')
            && ($trackingNumber === null
                || str_contains(self::path($request), '/shipments/' . rawurlencode($trackingNumber) . '/tracking')
                || str_contains($request->url(), 'shipmentTrackingNumber=' . rawurlencode($trackingNumber))));
    }

    /**
     * Requests sent to DHL Express, optionally filtered by the callback.
     *
     * @param (Closure(Request): bool)|null $callback
     * @return Collection<int, Request>
     */
    public function recorded(?Closure $callback = null): Collection
    {
        return $this->http->recorded()
            ->map(static fn(array $pair): Request => $pair[0])
            ->filter(static fn(Request $request): bool => parse_url($request->url(), PHP_URL_HOST) === self::HOST
                && ($callback === null || $callback($request)))
            ->values();
    }

    /**
     * Canned responses in the shape returned by the MyDHL API.
     *
     * @return array<string, array<array-key, mixed>>
     */
    private static function defaults(): array
    {
        $tracking = ['shipments' => [[
            'shipmentTrackingNumber' => '1234567890',
            'status' => 'Success',
            'shipmentTimestamp' => '2026-11-05T10:00:00',
            'productCode' => 'P',
            'numberOfPieces' => 1,
            'events' => [
                ['date' => '2026-11-05', 'time' => '16:30:00', 'GMTOffset' => '+01:00', 'typeCode' => 'PU', 'description' => 'Shipment picked up', 'serviceArea' => [['code' => 'WAW', 'description' => 'Warsaw-PL']]],
                ['date' => '2026-11-06', 'time' => '06:10:00', 'GMTOffset' => '+01:00', 'typeCode' => 'PL', 'description' => 'Processed at LEIPZIG-DE', 'serviceArea' => [['code' => 'LEJ', 'description' => 'Leipzig-DE']]],
            ],
        ]]];
        $products = ['products' => [[
            'productName' => 'EXPRESS WORLDWIDE',
            'productCode' => 'P',
            'totalPrice' => [['currencyType' => 'BILLC', 'priceCurrency' => 'EUR', 'price' => 118.25]],
            'deliveryCapabilities' => ['estimatedDeliveryDateAndTime' => '2026-11-06T23:59:00', 'totalTransitDays' => '1'],
        ]]];
        $document = ['documents' => [['imageFormat' => 'PDF', 'content' => 'JVBERi0xLjcgZG9jdW1lbnQ=', 'typeCode' => 'pod']]];

        return [
            '/shipments/*/tracking*' => $tracking,
            '/shipments/*/proof-of-delivery*' => $document,
            '/shipments/*/get-image*' => $document,
            '/shipments*' => [
                'shipmentTrackingNumber' => '1234567890',
                'dispatchConfirmationNumber' => 'PRG201220123456',
                'packages' => [['referenceNumber' => 1, 'trackingNumber' => 'JD914600003889482921']],
                'documents' => [['imageFormat' => 'PDF', 'content' => 'JVBERi0xLjcgbGFiZWw=', 'typeCode' => 'label']],
                'shipmentCharges' => [['currencyType' => 'BILLC', 'priceCurrency' => 'EUR', 'price' => 118.25]],
            ],
            '/tracking*' => $tracking,
            '/rates*' => $products,
            '/products*' => $products,
            '/pickups/*' => ['message' => 'Pickup cancelled'],
            '/pickups' => ['dispatchConfirmationNumbers' => ['CBJ201220123456'], 'readyByTime' => '10:00', 'nextPickupDate' => '2026-11-06'],
            '/address-validate*' => ['address' => [['countryCode' => 'PL', 'postalCode' => '00-001', 'cityName' => 'WARSZAWA', 'serviceArea' => ['code' => 'WAW', 'description' => 'Warsaw-PL', 'GMTOffset' => '+01:00']]]],
            '/reference-data*' => ['reference-data' => []],
        ];
    }

    private static function path(Request $request): string
    {
        $path = parse_url($request->url(), PHP_URL_PATH);

        return is_string($path) ? $path : '';
    }
}
