<?php

declare(strict_types=1);

namespace Beziworld\DhlExpress\Facades;

use Beziworld\DhlExpress\DhlExpressManager;
use Beziworld\DhlExpress\Testing\DhlExpressFake;
use Closure;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Facade;

/**
 * @method static \Beziworld\DhlExpress\DhlExpressClient connection(?string $name = null)
 * @method static \Beziworld\DhlExpress\DhlExpressClient using(\Beziworld\DhlExpress\DhlExpressConfig|array<string, mixed> $config, string $name = 'runtime')
 * @method static string getDefaultConnection()
 * @method static list<string> connectionNames()
 * @method static void purge(?string $name = null)
 * @method static \Beziworld\DhlExpress\DhlExpressConfig config()
 * @method static string connectionName()
 * @method static \Beziworld\DhlExpress\Shipments\ShipmentBuilder shipment()
 * @method static \Beziworld\DhlExpress\Data\ShipmentResult createShipment(\Beziworld\DhlExpress\Shipments\ShipmentBuilder|array<string, mixed> $shipment)
 * @method static list<string> validateShipment(\Beziworld\DhlExpress\Shipments\ShipmentBuilder|array<string, mixed> $shipment)
 * @method static list<\Beziworld\DhlExpress\Data\Rate> rates(\Beziworld\DhlExpress\Shipments\ShipmentBuilder|array<string, mixed> $shipment)
 * @method static list<\Beziworld\DhlExpress\Data\Rate> products(\Beziworld\DhlExpress\Data\Party $from, \Beziworld\DhlExpress\Data\Party $to, \Beziworld\DhlExpress\Data\Parcel $parcel, ?\DateTimeInterface $date = null, bool $customsDeclarable = false)
 * @method static \Beziworld\DhlExpress\Data\TrackedShipment track(string $trackingNumber, string $view = 'all-checkpoints')
 * @method static list<\Beziworld\DhlExpress\Data\TrackedShipment> trackMany(list<string> $trackingNumbers, string $view = 'all-checkpoints')
 * @method static \Beziworld\DhlExpress\Data\Document proofOfDelivery(string $trackingNumber, string $content = 'epod-summary')
 * @method static list<\Beziworld\DhlExpress\Data\Document> shipmentImages(string $trackingNumber, \DateTimeInterface $shippedAt, string $typeCode = 'commercial-invoice')
 * @method static \Beziworld\DhlExpress\Data\PickupConfirmation schedulePickup(\Beziworld\DhlExpress\Data\PickupRequest $pickup)
 * @method static string|null cancelPickup(string $dispatchConfirmationNumber, string $requestorName, string $reason = 'not needed')
 * @method static list<\Beziworld\DhlExpress\Data\AddressMatch> validateAddress(string $countryCode, ?string $postalCode = null, ?string $cityName = null, string $type = 'delivery')
 * @method static array<array-key, mixed> referenceData(string $datasetName, ?string $filterByAttribute = null, ?string $filterByValue = null)
 * @method static array<array-key, mixed> request(string $method, string $path, array<string, mixed> $body = [], array<string, string> $query = [], bool $write = true)
 *
 * @see \Beziworld\DhlExpress\DhlExpressManager
 * @see \Beziworld\DhlExpress\DhlExpressClient
 */
final class DhlExpress extends Facade
{
    /**
     * Replaces DHL Express HTTP responses with canned ones for the current test.
     *
     * @param array<string, mixed> $responses Overrides keyed by an API path pattern, see DhlExpressFake::fake().
     */
    public static function fake(array $responses = []): DhlExpressFake
    {
        /** @var array<string, array<array-key, mixed>|\GuzzleHttp\Promise\PromiseInterface|\Illuminate\Http\Client\Response|(Closure(\Illuminate\Http\Client\Request): mixed)> $responses */
        return self::testDouble()->fake($responses);
    }

    /**
     * @param (Closure(\Illuminate\Http\Client\Request): bool)|null $callback
     */
    public static function assertSent(?Closure $callback = null): void
    {
        self::testDouble()->assertSent($callback);
    }

    /**
     * @param (Closure(\Illuminate\Http\Client\Request): bool)|null $callback
     */
    public static function assertNotSent(?Closure $callback = null): void
    {
        self::testDouble()->assertNotSent($callback);
    }

    public static function assertSentCount(int $count): void
    {
        self::testDouble()->assertSentCount($count);
    }

    public static function assertNothingSent(): void
    {
        self::testDouble()->assertNothingSent();
    }

    /**
     * @param (Closure(array<array-key, mixed>): bool)|null $callback
     */
    public static function assertShipmentCreated(?Closure $callback = null): void
    {
        self::testDouble()->assertShipmentCreated($callback);
    }

    /**
     * @param (Closure(array<array-key, mixed>): bool)|null $callback
     */
    public static function assertPickupScheduled(?Closure $callback = null): void
    {
        self::testDouble()->assertPickupScheduled($callback);
    }

    public static function assertTracked(?string $trackingNumber = null): void
    {
        self::testDouble()->assertTracked($trackingNumber);
    }

    /**
     * Requests sent to DHL Express, optionally filtered by the callback.
     *
     * @param (Closure(\Illuminate\Http\Client\Request): bool)|null $callback
     * @return \Illuminate\Support\Collection<int, \Illuminate\Http\Client\Request>
     */
    public static function recorded(?Closure $callback = null): \Illuminate\Support\Collection
    {
        return self::testDouble()->recorded($callback);
    }

    protected static function getFacadeAccessor(): string
    {
        return DhlExpressManager::class;
    }

    private static function testDouble(): DhlExpressFake
    {
        return new DhlExpressFake(static::getFacadeApplication()?->make(HttpFactory::class) ?? new HttpFactory());
    }
}
