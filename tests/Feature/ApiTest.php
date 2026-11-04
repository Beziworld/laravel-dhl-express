<?php

declare(strict_types=1);

use Beziworld\DhlExpress\Data\Parcel;
use Beziworld\DhlExpress\Data\Party;
use Beziworld\DhlExpress\Data\PickupRequest;
use Beziworld\DhlExpress\DhlExpressClient;
use Beziworld\DhlExpress\Enums\TrackingStatus;
use Beziworld\DhlExpress\Events\PickupCancelled;
use Beziworld\DhlExpress\Events\PickupScheduled;
use Beziworld\DhlExpress\Events\ShipmentCreated;
use Beziworld\DhlExpress\Exceptions\ApiException;
use Beziworld\DhlExpress\Exceptions\InvalidConfiguration;
use Beziworld\DhlExpress\Facades\DhlExpress;
use Beziworld\DhlExpress\Shipments\ShipmentBuilder;
use Beziworld\DhlExpress\Tests\TestCase;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;

function dhlShipment(): ShipmentBuilder
{
    return DhlExpress::shipment()
        ->to(new Party('Max Mustermann', 'Potsdamer Str. 1', 'Berlin', '10785', 'DE', '+49301234'))
        ->product('U')
        ->parcel(new Parcel(1.5))
        ->parcel(new Parcel(1.5))
        ->description('Books');
}

it('creates a shipment with basic auth, version headers and decoded documents', function (): void {
    Event::fake([ShipmentCreated::class]);
    Http::fake([TestCase::API . '/shipments' => Http::response(TestCase::fixture('shipment'), 201)]);

    $result = dhlShipment()->create();

    expect($result->trackingNumber)->toBe('1234567890')
        ->and($result->packageTrackingNumbers)->toBe(['JD914600003889482921', 'JD914600003889482922'])
        ->and($result->label()?->content)->toBe('%PDF-1.7 label')
        ->and($result->document('invoice')?->content)->toBe('%PDF-1.7 invoice')
        ->and($result->document('waybillDoc'))->toBeNull()
        ->and($result->dispatchConfirmationNumber)->toBe('PRG201220123456')
        ->and($result->charges?->amount)->toBe('118.25')
        ->and($result->charges?->currency)->toBe('EUR')
        ->and($result->estimatedDelivery)->toBe('2026-11-06')
        ->and($result->warnings)->toBe(['Shipment created with warnings']);

    Http::assertSent(fn(Request $request): bool => $request->url() === TestCase::API . '/shipments'
        && $request->method() === 'POST'
        && $request->hasHeader('Authorization', 'Basic ' . base64_encode('api-key:api-secret'))
        && $request->hasHeader('x-version', '3.4.1')
        && strlen($request->header('Message-Reference')[0] ?? '') === 36
        && str_ends_with($request->header('Message-Reference-Date')[0] ?? '', ' GMT')
        && ($request->data()['productCode'] ?? null) === 'U');
    Event::assertDispatched(ShipmentCreated::class, fn(ShipmentCreated $event): bool => $event->shipment->trackingNumber === '1234567890');
});

it('never retries a shipment and exposes the DHL error code', function (): void {
    Http::fake([TestCase::API . '/shipments' => Http::response(['instance' => '/expressapi/shipments', 'detail' => '999: Process failure occurred. Process ID associated for that transaction', 'title' => 'Internal Server Error', 'message' => 'Internal Server Error', 'code' => '500'], 500)]);

    try {
        dhlShipment()->create();
        $this->fail('Expected an exception.');
    } catch (ApiException $exception) {
        expect($exception->errorCode())->toBe('999')->and($exception->httpStatus())->toBe(500);
    }

    Http::assertSentCount(1);
});

it('validates a shipment without creating it', function (): void {
    Http::fake([TestCase::API . '/shipments*' => Http::response(['warnings' => ['Validation passed']])]);

    expect(dhlShipment()->validate())->toBe(['Validation passed']);

    Http::assertSent(fn(Request $request): bool => $request->url() === TestCase::API . '/shipments?validateDataOnly=true');
});

it('rates products cheapest first and retries a server error', function (): void {
    Http::fake([TestCase::API . '/rates' => Http::sequence()->push([], 503)->push(TestCase::fixture('rates'))]);

    $rates = dhlShipment()->rates();

    expect(array_map(fn($rate): string => $rate->productCode, $rates))->toBe(['U', 'P', 'T'])
        ->and($rates[2]->customerAgreement)->toBeTrue();

    Http::assertSentCount(2);
    Http::assertSent(fn(Request $request): bool => ($request->data()['accounts'] ?? null) === [['typeCode' => 'shipper', 'number' => '123456789']]
        && ($request->data()['unitOfMeasurement'] ?? null) === 'metric');
});

it('lists products for a lane', function (): void {
    Http::fake([TestCase::API . '/products*' => Http::response(TestCase::fixture('rates'))]);

    $products = DhlExpress::products(
        app(DhlExpressClient::class)->config()->requireShipper(),
        new Party('Max', 'Potsdamer Str. 1', 'Berlin', '10785', 'DE', '1'),
        new Parcel(1.5, 20, 15, 10),
        CarbonImmutable::parse('2026-11-05'),
    );

    expect($products)->toHaveCount(3);

    Http::assertSent(fn(Request $request): bool => $request->method() === 'GET'
        && str_contains($request->url(), 'accountNumber=123456789')
        && str_contains($request->url(), 'originCityName=Warszawa')
        && str_contains($request->url(), 'destinationCountryCode=DE')
        && str_contains($request->url(), 'plannedShippingDate=2026-11-05')
        && str_contains($request->url(), 'isCustomsDeclarable=false'));
});

it('tracks a shipment with typed checkpoints', function (): void {
    Http::fake([TestCase::API . '/shipments/9356579890/tracking*' => Http::response(TestCase::fixture('tracking'))]);

    $shipment = DhlExpress::track('9356579890');

    expect($shipment->status)->toBe(TrackingStatus::Delivered)
        ->and($shipment->isDelivered())->toBeTrue()
        ->and($shipment->signedBy)->toBe('MUSTERMANN')
        ->and($shipment->deliveredAt()?->format('Y-m-d H:i P'))->toBe('2026-11-06 11:40 +01:00')
        ->and($shipment->pieceTrackingNumbers)->toBe(['JD914600003889482921'])
        ->and($shipment->numberOfPieces)->toBe(1)
        ->and($shipment->shippedAt?->format('Y-m-d H:i'))->toBe('2026-11-05 10:00')
        ->and(array_map(fn($event): ?string => $event->typeCode, $shipment->events))->toBe(['OK', 'WC', 'PU'])
        ->and($shipment->latestEvent()?->location)->toBe('Berlin-DE');

    Http::assertSent(fn(Request $request): bool => str_contains($request->url(), 'trackingView=all-checkpoints') && $request->hasHeader('Accept-Language', 'eng'));
});

it('tracks several shipments with repeated query parameters', function (): void {
    Http::fake([TestCase::API . '/tracking*' => Http::response(TestCase::fixture('tracking'))]);

    expect(DhlExpress::trackMany(['9356579890', '4818240420']))->toHaveCount(1);

    Http::assertSent(fn(Request $request): bool => str_starts_with($request->url(), TestCase::API . '/tracking?shipmentTrackingNumber=9356579890&shipmentTrackingNumber=4818240420&trackingView='));
});

it('reports unknown shipments and gateway authentication errors', function (): void {
    Http::fake([
        TestCase::API . '/shipments/1/tracking*' => Http::response(['instance' => '/expressapi/shipments/1/tracking', 'detail' => 'No Shipment Found', 'title' => 'Not Found', 'status' => '404'], 404),
        TestCase::API . '/address-validate*' => Http::response(['reasons' => [['msg' => 'Invalid Credentials']], 'details' => ['msgId' => 'Id-1']], 401),
    ]);

    expect(fn() => DhlExpress::track('1'))->toThrow(ApiException::class, 'No Shipment Found');

    try {
        DhlExpress::validateAddress('PL', '00-001');
        $this->fail('Expected an exception.');
    } catch (ApiException $exception) {
        expect($exception->isAuthenticationError())->toBeTrue()->and($exception->details())->toBe(['Invalid Credentials']);
    }
});

it('downloads the proof of delivery and shipment images', function (): void {
    Http::fake([
        TestCase::API . '/shipments/9356579890/proof-of-delivery*' => Http::response(['documents' => [['encodingFormat' => 'PDF', 'content' => base64_encode('%PDF-1.7 epod'), 'typeCode' => 'POD']]]),
        TestCase::API . '/shipments/9356579890/get-image*' => Http::response(['documents' => [['shipmentTrackingNumber' => '9356579890', 'typeCode' => 'commercial-invoice', 'function' => 'export', 'encodingFormat' => 'pdf', 'content' => base64_encode('%PDF-1.7 ci')]]]),
    ]);

    expect(DhlExpress::proofOfDelivery('9356579890')->content)->toBe('%PDF-1.7 epod')
        ->and(DhlExpress::shipmentImages('9356579890', CarbonImmutable::parse('2026-11-05'))[0]->trackingNumber)->toBe('9356579890');

    Http::assertSent(fn(Request $request): bool => str_contains($request->url(), 'proof-of-delivery?shipperAccountNumber=123456789&content=epod-summary'));
    Http::assertSent(fn(Request $request): bool => str_contains($request->url(), 'get-image?') && str_contains($request->url(), 'pickupYearAndMonth=2026-11'));
});

it('books and cancels a pickup', function (): void {
    Event::fake([PickupScheduled::class, PickupCancelled::class]);
    Http::fake([
        TestCase::API . '/pickups' => Http::response(['dispatchConfirmationNumbers' => ['PRG201220123456'], 'readyByTime' => '10:00', 'nextPickupDate' => '2026-11-05'], 201),
        TestCase::API . '/pickups/PRG201220123456*' => Http::response(['instance' => '/pickups/PRG201220123456', 'message' => 'Successfully cancelled.']),
    ]);

    $pickup = DhlExpress::schedulePickup(new PickupRequest(
        readyAt: CarbonImmutable::parse('2026-11-05 14:00', 'Europe/Warsaw'),
        closeTime: '18:00',
        parcels: [new Parcel(1.5, 20, 15, 10)],
        productCode: 'U',
        location: 'reception',
        remark: 'Gate B',
    ));

    expect($pickup->number())->toBe('PRG201220123456')
        ->and($pickup->readyByTime)->toBe('10:00')
        ->and(DhlExpress::cancelPickup($pickup->number(), 'Jan Nowak'))->toBe('Successfully cancelled.');

    Http::assertSent(function (Request $request): bool {
        $data = $request->data();

        return $request->method() === 'POST'
            && ($data['plannedPickupDateAndTime'] ?? null) === '2026-11-05T14:00:00 GMT+01:00'
            && ($data['closeTime'] ?? null) === '18:00'
            && ($data['specialInstructions'] ?? null) === [['value' => 'Gate B']]
            && ($data['shipmentDetails'][0]['productCode'] ?? null) === 'U'
            && ($data['shipmentDetails'][0]['packages'][0]['weight'] ?? null) === 1.5
            && ($data['customerDetails']['shipperDetails']['postalAddress']['postalCode'] ?? null) === '00-001';
    });
    Http::assertSent(fn(Request $request): bool => $request->method() === 'DELETE' && str_contains($request->url(), 'requestorName=Jan+Nowak&reason=not+needed'));
    Event::assertDispatched(PickupScheduled::class);
    Event::assertDispatched(PickupCancelled::class, fn(PickupCancelled $event): bool => $event->dispatchConfirmationNumber === 'PRG201220123456');
});

it('validates addresses and reads reference data', function (): void {
    Http::fake([
        TestCase::API . '/address-validate*' => Http::response(['address' => [['countryCode' => 'PL', 'postalCode' => '00-001', 'cityName' => 'WARSZAWA', 'serviceArea' => ['code' => 'WAW', 'description' => 'Warsaw-PL', 'GMTOffset' => '+01:00']]]]),
        TestCase::API . '/reference-data*' => Http::response(['datasetName' => 'trackingEventCode', 'data' => [['code' => 'OK', 'description' => 'Delivered']]]),
    ]);

    $matches = DhlExpress::validateAddress('pl', '00-001', 'Warszawa', 'pickup');

    expect($matches[0]->serviceAreaCode)->toBe('WAW')
        ->and($matches[0]->gmtOffset)->toBe('+01:00')
        ->and(DhlExpress::referenceData('trackingEventCode')['datasetName'] ?? null)->toBe('trackingEventCode');

    Http::assertSent(fn(Request $request): bool => str_contains($request->url(), '/address-validate?type=pickup&countryCode=PL&postalCode=00-001&cityName=Warszawa'));
});

it('resolves connections and checks credentials with a read-only call', function (): void {
    config()->set('dhl-express.connections.de', ['username' => 'de-key', 'password' => 'de-secret', 'account_number' => '999999999']);
    Http::fake([TestCase::API . '/address-validate*' => Http::response(['address' => [['countryCode' => 'PL', 'postalCode' => '00-001']]])]);

    expect(DhlExpress::connection('de')->config()->accountNumber)->toBe('999999999')
        ->and(DhlExpress::connection('de')->config()->sandbox)->toBeFalse()
        ->and(DhlExpress::using(['username' => 'tenant', 'password' => 'x'])->config()->username)->toBe('tenant')
        ->and(DhlExpress::connectionNames())->toBe(['default', 'de'])
        ->and(fn() => DhlExpress::connection('missing'))->toThrow(InvalidConfiguration::class);

    $this->artisan('dhl-express:check', ['connection' => 'default'])->expectsOutputToContain('credentials accepted')->assertSuccessful();
});
