<?php

declare(strict_types=1);

namespace Beziworld\DhlExpress\Data;

/**
 * Monetary amount as a decimal string with its ISO 4217 currency.
 */
final readonly class Money
{
    public function __construct(
        public string $amount,
        public string $currency,
    ) {}

    public static function of(float|int|string $amount, string $currency): self
    {
        return new self(number_format((float) $amount, 2, '.', ''), strtoupper($currency));
    }

    public function toFloat(): float
    {
        return (float) $this->amount;
    }

    public function __toString(): string
    {
        return $this->amount . ' ' . $this->currency;
    }
}
