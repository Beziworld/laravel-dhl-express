<?php

declare(strict_types=1);

namespace Beziworld\DhlExpress\Data;

use Beziworld\DhlExpress\Enums\TrackingStatus;
use Beziworld\DhlExpress\Support\Payload;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * One checkpoint of a shipment; occurredAt is the local time of the checkpoint.
 */
final readonly class TrackingEvent
{
    /**
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public ?CarbonImmutable $occurredAt,
        public ?string $typeCode,
        public ?string $description,
        public ?string $serviceAreaCode,
        public ?string $location,
        public ?string $signedBy,
        public array $raw,
    ) {}

    /**
     * @param array<array-key, mixed> $data An events item.
     * @param string $timezone Used when DHL sends no GMT offset.
     */
    public static function fromArray(array $data, string $timezone = 'UTC'): self
    {
        $area = Payload::items($data, 'serviceArea')[0] ?? [];

        return new self(
            occurredAt: self::parseTime(Payload::string($data, 'date'), Payload::string($data, 'time'), Payload::string($data, 'GMTOffset') ?? $timezone),
            typeCode: Payload::string($data, 'typeCode'),
            description: Payload::string($data, 'description'),
            serviceAreaCode: Payload::string($area, 'code'),
            location: Payload::string($area, 'description'),
            signedBy: Payload::string($data, 'signedBy'),
            raw: $data,
        );
    }

    public function status(): TrackingStatus
    {
        return TrackingStatus::fromCode($this->typeCode);
    }

    public function isDelivered(): bool
    {
        return $this->status() === TrackingStatus::Delivered;
    }

    public static function parseTime(?string $date, ?string $time, string $timezone): ?CarbonImmutable
    {
        if ($date === null) {
            return null;
        }

        try {
            $parsed = CarbonImmutable::createFromFormat('Y-m-d H:i:s', $date . ' ' . ($time ?? '00:00:00'), $timezone);
        } catch (Throwable) {
            return null;
        }

        return $parsed instanceof CarbonImmutable ? $parsed : null;
    }
}
