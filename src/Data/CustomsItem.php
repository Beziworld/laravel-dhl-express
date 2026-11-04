<?php

declare(strict_types=1);

namespace Beziworld\DhlExpress\Data;

/**
 * One export declaration line item.
 */
final readonly class CustomsItem
{
    /**
     * @param string $unitPrice Price of a single unit, as a decimal string, in the declaration currency.
     * @param float $netWeight Net weight of the whole line in the connection unit system.
     * @param string $unit Quantity unit, e.g. PCS, PRS, SET, KG.
     */
    public function __construct(
        public string $description,
        public int $quantity,
        public string $unitPrice,
        public float $netWeight,
        public string $originCountry,
        public ?string $hsCode = null,
        public string $unit = 'PCS',
        public ?float $grossWeight = null,
    ) {}

    public function total(): float
    {
        return round($this->quantity * (float) $this->unitPrice, 2);
    }
}
