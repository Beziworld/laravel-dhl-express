<?php

declare(strict_types=1);

namespace Beziworld\DhlExpress\Data;

use Beziworld\DhlExpress\Exceptions\ApiException;
use Beziworld\DhlExpress\Support\Payload;

/**
 * Decoded label, waybill, invoice, receipt or proof of delivery returned by MyDHL.
 */
final readonly class Document
{
    public function __construct(
        public string $typeCode,
        public string $format,
        public string $content,
        public ?string $packageReference = null,
        public ?string $trackingNumber = null,
    ) {}

    /**
     * @param array<array-key, mixed> $data A documents item.
     *
     * @throws ApiException When the content is missing or not valid base64.
     */
    public static function fromArray(array $data): self
    {
        $encoded = Payload::string($data, 'content') ?? throw ApiException::malformed('document without content');

        return new self(
            typeCode: Payload::string($data, 'typeCode') ?? 'label',
            format: strtoupper(Payload::string($data, 'imageFormat') ?? Payload::string($data, 'encodingFormat') ?? 'PDF'),
            content: Payload::decode($encoded) ?? throw ApiException::malformed('document is not valid base64'),
            packageReference: Payload::string($data, 'packageReferenceNumber'),
            trackingNumber: Payload::string($data, 'shipmentTrackingNumber'),
        );
    }

    public function isLabel(): bool
    {
        return strtolower($this->typeCode) === 'label';
    }

    public function extension(): string
    {
        return strtolower($this->format);
    }

    public function base64(): string
    {
        return base64_encode($this->content);
    }
}
