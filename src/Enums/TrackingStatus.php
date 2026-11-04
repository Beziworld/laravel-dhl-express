<?php

declare(strict_types=1);

namespace Beziworld\DhlExpress\Enums;

/**
 * Normalised shipment status derived from the DHL Express checkpoint code.
 *
 * The full list of checkpoint codes is available through
 * DhlExpressClient::referenceData('trackingEventCode').
 */
enum TrackingStatus: string
{
    case PickedUp = 'picked_up';
    case InTransit = 'in_transit';
    case OutForDelivery = 'out_for_delivery';
    case Delivered = 'delivered';
    case Exception = 'exception';
    case Returned = 'returned';
    case Unknown = 'unknown';

    public static function fromCode(?string $code): self
    {
        return match (strtoupper((string) $code)) {
            '' => self::Unknown,
            'PU' => self::PickedUp,
            'WC' => self::OutForDelivery,
            'OK', 'DD' => self::Delivered,
            'OH', 'NH', 'BA', 'CA', 'MS', 'HP', 'RD' => self::Exception,
            'RT' => self::Returned,
            default => self::InTransit,
        };
    }

    public function isFinal(): bool
    {
        return $this === self::Delivered || $this === self::Returned;
    }
}
