<?php

declare(strict_types=1);

namespace Beziworld\DhlExpress\Data;

use DateTimeInterface;

/**
 * Export declaration of a dutiable shipment; DHL prints the commercial invoice from it.
 */
final readonly class Customs
{
    /**
     * @param list<CustomsItem> $items
     * @param string $exportReasonType permanent, temporary, return, commercial_purpose_or_sale, sample, gift, ...
     * @param string $shipmentType commercial or personal.
     */
    public function __construct(
        public array $items,
        public string $currency,
        public string $invoiceNumber,
        public ?DateTimeInterface $invoiceDate = null,
        public string $exportReasonType = 'permanent',
        public string $shipmentType = 'commercial',
        public ?string $exportReason = null,
        public ?string $placeOfIncoterm = null,
        public ?string $termsOfPayment = null,
        public bool $generateInvoice = true,
    ) {}

    public function total(): Money
    {
        $total = 0.0;

        foreach ($this->items as $item) {
            $total += $item->total();
        }

        return Money::of($total, $this->currency);
    }
}
