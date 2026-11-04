<?php

declare(strict_types=1);

namespace Beziworld\DhlExpress\Data;

use DateTimeInterface;

/**
 * Courier pickup booking for shipments created without a pickup.
 */
final readonly class PickupRequest
{
    /**
     * @param DateTimeInterface $readyAt Planned pickup date and time, with the time zone of the pickup location.
     * @param list<Parcel> $parcels
     * @param string $closeTime Latest pickup time, HH:MM.
     * @param string $locationType business or residence.
     */
    public function __construct(
        public DateTimeInterface $readyAt,
        public string $closeTime,
        public array $parcels,
        public string $productCode = 'P',
        public bool $customsDeclarable = false,
        public ?Party $address = null,
        public ?string $location = null,
        public string $locationType = 'business',
        public ?string $remark = null,
    ) {}
}
