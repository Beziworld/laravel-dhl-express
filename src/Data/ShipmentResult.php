<?php

declare(strict_types=1);

namespace Beziworld\DhlExpress\Data;

use Beziworld\DhlExpress\Exceptions\ApiException;
use Beziworld\DhlExpress\Support\Payload;

/**
 * Shipment created by the MyDHL API with its decoded documents.
 *
 * MyDHL offers no endpoint to print a label again, so store the documents
 * when the shipment is created.
 */
final readonly class ShipmentResult
{
    /**
     * @param list<string> $packageTrackingNumbers
     * @param list<Document> $documents
     * @param list<string> $warnings
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public string $trackingNumber,
        public array $packageTrackingNumbers,
        public array $documents,
        public ?string $trackingUrl,
        public ?string $dispatchConfirmationNumber,
        public ?Money $charges,
        public ?string $estimatedDelivery,
        public array $warnings,
        public array $raw,
    ) {}

    /**
     * @param array<array-key, mixed> $data Decoded response body.
     */
    public static function fromArray(array $data): self
    {
        $packages = [];

        foreach (Payload::items($data, 'packages') as $package) {
            $number = Payload::string($package, 'trackingNumber');

            if ($number !== null) {
                $packages[] = $number;
            }
        }

        return new self(
            trackingNumber: Payload::string($data, 'shipmentTrackingNumber') ?? throw ApiException::malformed('shipmentTrackingNumber is missing'),
            packageTrackingNumbers: $packages,
            documents: array_map(Document::fromArray(...), Payload::items($data, 'documents')),
            trackingUrl: Payload::string($data, 'trackingUrl'),
            dispatchConfirmationNumber: Payload::string($data, 'dispatchConfirmationNumber'),
            charges: Rate::price(Payload::items($data, 'shipmentCharges')),
            estimatedDelivery: Payload::string($data, 'estimatedDeliveryDate.estimatedDeliveryDate'),
            warnings: Payload::strings($data, 'warnings'),
            raw: $data,
        );
    }

    /**
     * The first label; DHL returns all package labels in one document unless asked to split them.
     */
    public function label(): ?Document
    {
        foreach ($this->documents as $document) {
            if ($document->isLabel()) {
                return $document;
            }
        }

        return null;
    }

    /**
     * First document of the given type, e.g. "invoice" or "waybillDoc".
     */
    public function document(string $typeCode): ?Document
    {
        foreach ($this->documents as $document) {
            if (strcasecmp($document->typeCode, $typeCode) === 0) {
                return $document;
            }
        }

        return null;
    }
}
