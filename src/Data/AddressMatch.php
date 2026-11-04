<?php

declare(strict_types=1);

namespace Beziworld\DhlExpress\Data;

use Beziworld\DhlExpress\Support\Payload;

/**
 * Locality served by DHL Express, returned by address validation.
 */
final readonly class AddressMatch
{
    /**
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public string $countryCode,
        public ?string $postalCode,
        public ?string $cityName,
        public ?string $serviceAreaCode,
        public ?string $serviceAreaDescription,
        public ?string $gmtOffset,
        public array $raw,
    ) {}

    /**
     * @param array<array-key, mixed> $data An address item.
     */
    public static function fromArray(array $data): self
    {
        return new self(
            countryCode: Payload::string($data, 'countryCode') ?? '',
            postalCode: Payload::string($data, 'postalCode'),
            cityName: Payload::string($data, 'cityName'),
            serviceAreaCode: Payload::string($data, 'serviceArea.code'),
            serviceAreaDescription: Payload::string($data, 'serviceArea.description'),
            gmtOffset: Payload::string($data, 'serviceArea.GMTOffset'),
            raw: $data,
        );
    }
}
