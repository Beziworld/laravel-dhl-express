<?php

declare(strict_types=1);

namespace Beziworld\DhlExpress\Events;

use Beziworld\DhlExpress\Data\PickupConfirmation;

/**
 * Dispatched after a courier pickup has been booked through the given connection.
 */
final readonly class PickupScheduled
{
    public function __construct(
        public string $connection,
        public PickupConfirmation $pickup,
    ) {}
}
