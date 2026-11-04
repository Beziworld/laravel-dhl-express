<?php

declare(strict_types=1);

namespace Beziworld\DhlExpress\Data;

use Beziworld\DhlExpress\Exceptions\ApiException;
use Beziworld\DhlExpress\Support\Payload;

/**
 * Booked pickup; keep the dispatch confirmation number to cancel it.
 */
final readonly class PickupConfirmation
{
    /**
     * @param list<string> $dispatchConfirmationNumbers
     * @param list<string> $warnings
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public array $dispatchConfirmationNumbers,
        public ?string $readyByTime,
        public ?string $nextPickupDate,
        public array $warnings,
        public array $raw,
    ) {}

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $numbers = Payload::strings($data, 'dispatchConfirmationNumbers');

        if ($numbers === []) {
            throw ApiException::malformed('dispatchConfirmationNumbers is missing');
        }

        return new self(
            dispatchConfirmationNumbers: $numbers,
            readyByTime: Payload::string($data, 'readyByTime'),
            nextPickupDate: Payload::string($data, 'nextPickupDate'),
            warnings: Payload::strings($data, 'warnings'),
            raw: $data,
        );
    }

    public function number(): string
    {
        return $this->dispatchConfirmationNumbers[0];
    }
}
