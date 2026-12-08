<?php

declare(strict_types=1);

namespace Beziworld\DhlExpress\Events;

use Beziworld\DhlExpress\Data\TrackedShipment;
use Beziworld\DhlExpress\Data\TrackingEvent;

/**
 * Dispatched by the tracking poller when the status of a shipment differs from the last one seen.
 *
 * Status values are DHL Express checkpoint type codes (for example "PU"
 * for picked up or "OK" for delivered). $previousStatus is null when the
 * shipment is seen for the first time.
 */
final readonly class ShipmentStatusChanged
{
    public function __construct(
        public string $trackingNumber,
        public TrackingEvent $event,
        public ?string $previousStatus,
        public string $status,
        public TrackedShipment $shipment,
        public string $connection = 'default',
    ) {}
}
