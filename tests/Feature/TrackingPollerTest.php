<?php

declare(strict_types=1);

use Beziworld\DhlExpress\Events\ShipmentStatusChanged;
use Beziworld\DhlExpress\Tests\TestCase;
use Beziworld\DhlExpress\Tracking\TrackingPoller;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;

/**
 * Builds a multi-shipment tracking response with the latest checkpoint of every number.
 *
 * @param array<string, string> $statuses Checkpoint type codes keyed by tracking number.
 * @return array<string, mixed>
 */
function dhlTrackingResponse(array $statuses): array
{
    $shipments = [];

    foreach ($statuses as $number => $code) {
        $shipments[] = [
            'shipmentTrackingNumber' => (string) $number,
            'status' => 'Success',
            'events' => [['date' => '2026-11-06', 'time' => '08:00:00', 'GMTOffset' => '+01:00', 'typeCode' => $code, 'description' => 'Checkpoint ' . $code]],
        ];
    }

    return ['shipments' => $shipments];
}

final class DhlExpressUndeliveredShipments
{
    /**
     * @return list<string>
     */
    public function __invoke(): array
    {
        return ['1111111111', '2222222222'];
    }
}

beforeEach(function (): void {
    config()->set('dhl-express.retry.attempts', 1);
});

it('dispatches an event on the first sighting and on every change only', function (): void {
    Event::fake([ShipmentStatusChanged::class]);
    Http::fake([TestCase::API . '/tracking*' => Http::sequence()
        ->push(dhlTrackingResponse(['1111111111' => 'PU']))
        ->push(dhlTrackingResponse(['1111111111' => 'PU']))
        ->push(dhlTrackingResponse(['1111111111' => 'OK']))]);

    $this->artisan('dhl-express:track', ['numbers' => ['1111111111']])->expectsOutputToContain('1 status change(s) dispatched')->assertSuccessful();
    $this->artisan('dhl-express:track', ['numbers' => ['1111111111']])->expectsOutputToContain('0 status change(s) dispatched')->assertSuccessful();
    $this->artisan('dhl-express:track', ['numbers' => ['1111111111']])->assertSuccessful();

    Event::assertDispatchedTimes(ShipmentStatusChanged::class, 2);
    Event::assertDispatched(ShipmentStatusChanged::class, fn(ShipmentStatusChanged $event): bool => $event->trackingNumber === '1111111111'
        && $event->previousStatus === null && $event->status === 'PU' && $event->event->typeCode === 'PU' && $event->connection === 'default');
    Event::assertDispatched(ShipmentStatusChanged::class, fn(ShipmentStatusChanged $event): bool => $event->previousStatus === 'PU'
        && $event->status === 'OK' && $event->shipment->isDelivered());

    expect(app(TrackingPoller::class)->lastStatus('1111111111'))->toBe('OK');
});

it('tracks the numbers returned by the resolver in one batch request', function (): void {
    Event::fake([ShipmentStatusChanged::class]);
    config()->set('dhl-express.tracking.resolver', DhlExpressUndeliveredShipments::class);
    Http::fake([TestCase::API . '/tracking*' => Http::response(dhlTrackingResponse(['1111111111' => 'PU', '2222222222' => 'WC']))]);

    $this->artisan('dhl-express:track')->expectsOutputToContain('2 shipment(s) checked, 2 status change(s)')->assertSuccessful();

    Event::assertDispatchedTimes(ShipmentStatusChanged::class, 2);
    Http::assertSentCount(1);
    Http::assertSent(fn(Request $request): bool => str_contains($request->url(), 'shipmentTrackingNumber=1111111111&shipmentTrackingNumber=2222222222'));
});

it('reports numbers missing from the response without stopping the others', function (): void {
    Event::fake([ShipmentStatusChanged::class]);
    Http::fake([TestCase::API . '/tracking*' => Http::response(dhlTrackingResponse(['1111111111' => 'PU']))]);

    $this->artisan('dhl-express:track', ['numbers' => ['9999999999', '1111111111']])
        ->expectsOutputToContain('9999999999')
        ->expectsOutputToContain('1 failed')
        ->assertFailed();

    Event::assertDispatchedTimes(ShipmentStatusChanged::class, 1);
});

it('reports every number of a failed batch', function (): void {
    Http::fake([TestCase::API . '/tracking*' => Http::response(['detail' => 'No Shipment Found', 'status' => '404'], 404)]);

    $result = app(TrackingPoller::class)->poll(['1111111111', '2222222222']);

    expect($result->failed())->toBeTrue()
        ->and(array_map(strval(...), array_keys($result->failures)))->toBe(['1111111111', '2222222222']);
});

it('dispatches the event again when a listener failed', function (): void {
    Http::fake([TestCase::API . '/tracking*' => Http::response(dhlTrackingResponse(['1111111111' => 'PU']))]);
    $calls = 0;
    Event::listen(ShipmentStatusChanged::class, function () use (&$calls): void {
        if (++$calls === 1) {
            throw new RuntimeException('listener failed');
        }
    });

    $first = app(TrackingPoller::class)->poll(['1111111111']);
    $second = app(TrackingPoller::class)->poll(['1111111111', ' ', '1111111111']);

    expect($first->failures)->toBe(['1111111111' => 'listener failed'])
        ->and($second->changed)->toBe(['1111111111'])
        ->and($second->checked)->toBe(1)
        ->and($calls)->toBe(2);

    app(TrackingPoller::class)->forget('1111111111');

    expect(app(TrackingPoller::class)->lastStatus('1111111111'))->toBeNull();
});

it('skips shipments without checkpoints', function (): void {
    Event::fake([ShipmentStatusChanged::class]);
    Http::fake([TestCase::API . '/tracking*' => Http::response(['shipments' => [['shipmentTrackingNumber' => '1111111111', 'events' => []]]])]);

    expect(app(TrackingPoller::class)->poll(['1111111111'])->changed)->toBe([]);

    Event::assertNotDispatched(ShipmentStatusChanged::class);
});

it('fails without numbers and without a resolver', function (): void {
    $this->artisan('dhl-express:track')->expectsOutputToContain('no tracking resolver configured')->assertFailed();
});

it('rejects a resolver that is not invokable', function (): void {
    config()->set('dhl-express.tracking.resolver', stdClass::class);

    $this->artisan('dhl-express:track')->expectsOutputToContain('must be invokable')->assertFailed();
});
