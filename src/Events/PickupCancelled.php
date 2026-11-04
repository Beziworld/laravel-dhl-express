<?php

declare(strict_types=1);

namespace Beziworld\DhlExpress\Events;

/**
 * Dispatched after a pickup cancellation has been accepted through the given connection.
 */
final readonly class PickupCancelled
{
    public function __construct(
        public string $connection,
        public string $dispatchConfirmationNumber,
    ) {}
}
