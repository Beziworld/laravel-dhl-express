<?php

declare(strict_types=1);

namespace Beziworld\DhlExpress\Data;

use Beziworld\DhlExpress\Enums\TrackingStatus;
use Beziworld\DhlExpress\Support\Payload;
use Carbon\CarbonImmutable;

/**
 * Tracking state of a shipment with its checkpoints, newest first.
 */
final readonly class TrackedShipment
{
    /**
     * @param list<TrackingEvent> $events
     * @param list<string> $pieceTrackingNumbers
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public string $trackingNumber,
        public TrackingStatus $status,
        public ?string $productCode,
        public ?string $description,
        public ?int $numberOfPieces,
        public ?CarbonImmutable $shippedAt,
        public ?string $estimatedDelivery,
        public ?string $signedBy,
        public array $pieceTrackingNumbers,
        public array $events,
        public array $raw,
    ) {}

    /**
     * @param array<array-key, mixed> $data A shipments item of the tracking response.
     */
    public static function fromArray(array $data, string $timezone = 'UTC'): self
    {
        $events = array_map(static fn(array $event): TrackingEvent => TrackingEvent::fromArray($event, $timezone), Payload::items($data, 'events'));
        usort($events, static fn(TrackingEvent $a, TrackingEvent $b): int => ($b->occurredAt?->getTimestamp() ?? 0) <=> ($a->occurredAt?->getTimestamp() ?? 0));

        $pieces = [];

        foreach (Payload::items($data, 'pieces') as $piece) {
            $number = Payload::string($piece, 'trackingNumber');

            if ($number !== null) {
                $pieces[] = $number;
            }
        }

        $signedBy = null;

        foreach ($events as $event) {
            $signedBy ??= $event->signedBy;
        }

        $shippedAt = Payload::string($data, 'shipmentTimestamp');
        $count = Payload::string($data, 'numberOfPieces');

        return new self(
            trackingNumber: Payload::string($data, 'shipmentTrackingNumber') ?? '',
            status: ($events[0] ?? null)?->status() ?? TrackingStatus::Unknown,
            productCode: Payload::string($data, 'productCode'),
            description: Payload::string($data, 'description'),
            numberOfPieces: is_numeric($count) ? (int) $count : null,
            shippedAt: $shippedAt !== null ? TrackingEvent::parseTime(substr($shippedAt, 0, 10), strlen($shippedAt) >= 19 ? substr($shippedAt, 11, 8) : null, $timezone) : null,
            estimatedDelivery: Payload::string($data, 'estimatedDeliveryDate'),
            signedBy: $signedBy,
            pieceTrackingNumbers: $pieces,
            events: $events,
            raw: $data,
        );
    }

    public function isDelivered(): bool
    {
        return $this->status === TrackingStatus::Delivered;
    }

    public function latestEvent(): ?TrackingEvent
    {
        return $this->events[0] ?? null;
    }

    public function deliveredAt(): ?CarbonImmutable
    {
        foreach ($this->events as $event) {
            if ($event->isDelivered()) {
                return $event->occurredAt;
            }
        }

        return null;
    }
}
