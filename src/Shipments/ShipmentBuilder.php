<?php

declare(strict_types=1);

namespace Beziworld\DhlExpress\Shipments;

use Beziworld\DhlExpress\Data\Customs;
use Beziworld\DhlExpress\Data\CustomsItem;
use Beziworld\DhlExpress\Data\Money;
use Beziworld\DhlExpress\Data\Parcel;
use Beziworld\DhlExpress\Data\Party;
use Beziworld\DhlExpress\Data\Rate;
use Beziworld\DhlExpress\Data\ShipmentResult;
use Beziworld\DhlExpress\DhlExpressClient;
use Beziworld\DhlExpress\Enums\LabelFormat;
use Beziworld\DhlExpress\Enums\Product;
use Beziworld\DhlExpress\Exceptions\InvalidConfiguration;
use Beziworld\DhlExpress\Support\Payload;
use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * Fluent builder of a DHL Express shipment, used both to create the shipment and to rate it.
 *
 * Units follow the connection configuration ("metric": kg and cm,
 * "imperial": lb and in). The shipper defaults to the configured address
 * and the shipper account pays. The planned shipping time defaults to
 * fifteen minutes from now in the configured time zone, because MyDHL
 * rejects times in the past.
 */
final class ShipmentBuilder
{
    private ?Party $shipper = null;

    private ?Party $recipient = null;

    private ?string $productCode = null;

    /** @var list<Parcel> */
    private array $parcels = [];

    private ?string $description = null;

    private string $incoterm = 'DAP';

    /** @var list<string> */
    private array $references = [];

    private ?DateTimeInterface $plannedAt = null;

    private ?LabelFormat $labelFormat = null;

    private ?string $labelTemplate = null;

    private bool $requestWaybill = false;

    private bool $pickupRequested = false;

    private ?string $pickupCloseTime = null;

    private ?string $pickupLocation = null;

    /** @var list<array<string, mixed>> */
    private array $services = [];

    /** @var list<array{typeCode: string, number: string}> */
    private array $accounts = [];

    private ?Customs $customs = null;

    /** @var list<array<string, mixed>> */
    private array $notifications = [];

    private bool $rateEstimates = false;

    /** @var array<string, mixed> */
    private array $extra = [];

    public function __construct(private readonly DhlExpressClient $client) {}

    /**
     * Shipper; defaults to the configured shipper.
     */
    public function shipper(Party $shipper): self
    {
        $this->shipper = $shipper;

        return $this;
    }

    public function to(Party $recipient): self
    {
        $this->recipient = $recipient;

        return $this;
    }

    /**
     * Global product code (e.g. P, D, U, N); take the codes available for the lane from rates().
     */
    public function product(Product|string $productCode): self
    {
        $this->productCode = $productCode instanceof Product ? $productCode->value : $productCode;

        return $this;
    }

    public function parcel(Parcel $parcel): self
    {
        $this->parcels[] = $parcel;

        return $this;
    }

    /**
     * @param list<Parcel> $parcels
     */
    public function parcels(array $parcels): self
    {
        $this->parcels = $parcels;

        return $this;
    }

    /**
     * Description of the contents (up to 70 characters), required by MyDHL.
     */
    public function description(string $description): self
    {
        $this->description = $description;

        return $this;
    }

    public function incoterm(string $incoterm): self
    {
        $this->incoterm = strtoupper($incoterm);

        return $this;
    }

    /**
     * Shipment reference (type CU, up to 35 characters).
     */
    public function reference(string $reference): self
    {
        $this->references[] = $reference;

        return $this;
    }

    /**
     * Planned shipping date and time with the shipper's time zone (at most ten days ahead).
     */
    public function plannedAt(DateTimeInterface $plannedAt): self
    {
        $this->plannedAt = $plannedAt;

        return $this;
    }

    /**
     * Label encoding and template (e.g. ECOM26_84_001 for 4x6 inch, ECOM26_84_A4_001 for A4).
     */
    public function labelFormat(LabelFormat $format, ?string $template = null): self
    {
        $this->labelFormat = $format;
        $this->labelTemplate = $template;

        return $this;
    }

    /**
     * Also returns the waybill document.
     */
    public function withWaybill(bool $enabled = true): self
    {
        $this->requestWaybill = $enabled;

        return $this;
    }

    /**
     * Books a courier pickup together with the shipment.
     */
    public function requestPickup(?string $closeTime = null, ?string $location = null): self
    {
        $this->pickupRequested = true;
        $this->pickupCloseTime = $closeTime;
        $this->pickupLocation = $location;

        return $this;
    }

    /**
     * Adds a value added service by its code (e.g. II insurance, DD duties paid, WY paperless trade).
     */
    public function service(string $code, ?Money $value = null): self
    {
        $this->services[] = Payload::clean(['serviceCode' => $code, 'value' => $value?->toFloat(), 'currency' => $value?->currency]);

        return $this;
    }

    /**
     * Shipment insurance (service II) for the given value.
     */
    public function insurance(Money $value): self
    {
        return $this->service('II', $value);
    }

    /**
     * Bills transportation to another DHL account (payer).
     */
    public function payer(string $accountNumber): self
    {
        return $this->account('payer', $accountNumber);
    }

    /**
     * Bills duties and taxes to the given DHL account.
     */
    public function dutiesAndTaxesAccount(string $accountNumber): self
    {
        return $this->account('duties-taxes', $accountNumber);
    }

    /**
     * Export declaration of a dutiable shipment; DHL generates the commercial invoice.
     */
    public function customs(Customs $customs): self
    {
        $this->customs = $customs;

        return $this;
    }

    /**
     * E-mail notification sent by DHL when the shipment is created.
     */
    public function notify(string $email, ?string $message = null, string $languageCode = 'eng'): self
    {
        $this->notifications[] = Payload::clean(['typeCode' => 'email', 'receiverId' => $email, 'languageCode' => $languageCode, 'bespokeMessage' => $message]);

        return $this;
    }

    /**
     * Returns the estimated charges with the created shipment.
     */
    public function withRateEstimates(bool $enabled = true): self
    {
        $this->rateEstimates = $enabled;

        return $this;
    }

    /**
     * Additional root elements merged recursively into the shipment request.
     *
     * @param array<string, mixed> $request
     */
    public function with(array $request): self
    {
        $this->extra = array_replace_recursive($this->extra, $request);

        return $this;
    }

    /**
     * Creates the shipment. The request is never retried automatically.
     */
    public function create(): ShipmentResult
    {
        return $this->client->createShipment($this);
    }

    /**
     * Validates the shipment without creating it (validateDataOnly) and returns the warnings.
     *
     * @return list<string>
     */
    public function validate(): array
    {
        return $this->client->validateShipment($this);
    }

    /**
     * Products and prices available for the shipment.
     *
     * @return list<Rate>
     */
    public function rates(): array
    {
        return $this->client->rates($this);
    }

    /**
     * Body of POST /shipments.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $config = $this->client->config();
        $recipient = $this->recipient ?? throw InvalidConfiguration::invalid('The DHL Express shipment has no recipient; call to().');
        $format = $this->labelFormat ?? $config->labelFormat;
        $imageOptions = [Payload::clean(['typeCode' => 'label', 'templateName' => $this->labelTemplate ?? $config->labelTemplate])];

        if ($this->requestWaybill) {
            $imageOptions[] = ['typeCode' => 'waybillDoc', 'isRequested' => true];
        }

        if ($this->customs?->generateInvoice === true) {
            $imageOptions[] = ['typeCode' => 'invoice', 'isRequested' => true, 'invoiceType' => 'commercial'];
        }

        $request = Payload::clean([
            'plannedShippingDateAndTime' => self::formatDate($this->plannedDate(), true),
            'pickup' => Payload::clean(['isRequested' => $this->pickupRequested, 'closeTime' => $this->pickupCloseTime, 'location' => $this->pickupLocation]),
            'productCode' => $this->productCode ?? throw InvalidConfiguration::invalid('The DHL Express shipment has no product code; call product().'),
            'getRateEstimates' => $this->rateEstimates ? true : null,
            'accounts' => $this->accounts(),
            'valueAddedServices' => $this->services,
            'outputImageProperties' => ['encodingFormat' => $format->value, 'imageOptions' => $imageOptions],
            'customerReferences' => array_map(static fn(string $value): array => ['value' => $value, 'typeCode' => 'CU'], $this->references),
            'customerDetails' => [
                'shipperDetails' => ($this->shipper ?? $config->requireShipper())->toDhl(),
                'receiverDetails' => $recipient->toDhl(),
            ],
            'content' => $this->content(),
            'shipmentNotification' => $this->notifications,
        ]);

        return array_replace_recursive($request, $this->extra);
    }

    /**
     * Body of POST /rates.
     *
     * @return array<string, mixed>
     */
    public function toRateArray(): array
    {
        $recipient = $this->recipient ?? throw InvalidConfiguration::invalid('The DHL Express shipment has no recipient; call to().');
        $declared = $this->customs?->total();

        return Payload::clean([
            'customerDetails' => [
                'shipperDetails' => ($this->shipper ?? $this->client->config()->requireShipper())->toRateAddress(),
                'receiverDetails' => $recipient->toRateAddress(),
            ],
            'accounts' => $this->accounts(),
            'productCode' => $this->productCode,
            'valueAddedServices' => $this->services,
            'plannedShippingDateAndTime' => self::formatDate($this->plannedDate(), false),
            'unitOfMeasurement' => $this->client->config()->units,
            'isCustomsDeclarable' => $this->customs !== null,
            'monetaryAmount' => $declared !== null ? [['typeCode' => 'declaredValue', 'value' => $declared->toFloat(), 'currency' => $declared->currency]] : null,
            'packages' => array_map(fn(Parcel $parcel): array => $this->package($parcel, true), $this->requireParcels()),
        ]);
    }

    /**
     * Formats a date as MyDHL expects it: "2026-11-05T10:00:00 GMT+01:00" (shipments, pickups) or without the space (rates).
     */
    public static function formatDate(DateTimeInterface $date, bool $withSpace = true): string
    {
        $date = CarbonImmutable::instance($date);

        return $date->format('Y-m-d\TH:i:s') . ($withSpace ? ' ' : '') . 'GMT' . $date->format('P');
    }

    private function plannedDate(): DateTimeInterface
    {
        return $this->plannedAt ?? CarbonImmutable::now($this->client->config()->timezone)->addMinutes(15)->startOfMinute();
    }

    private function account(string $type, string $number): self
    {
        $this->accounts = array_values(array_filter($this->accounts, static fn(array $account): bool => $account['typeCode'] !== $type));
        $this->accounts[] = ['typeCode' => $type, 'number' => $number];

        return $this;
    }

    /**
     * @return list<array{typeCode: string, number: string}>
     */
    private function accounts(): array
    {
        return [['typeCode' => 'shipper', 'number' => $this->client->config()->requireAccountNumber()], ...$this->accounts];
    }

    /**
     * @return list<Parcel>
     */
    private function requireParcels(): array
    {
        return $this->parcels !== [] ? $this->parcels : throw InvalidConfiguration::invalid('The DHL Express shipment has no parcels; call parcel().');
    }

    /**
     * @return array<string, mixed>
     */
    private function content(): array
    {
        $customs = $this->customs;
        $total = $customs?->total();

        return Payload::clean([
            'packages' => array_map(fn(Parcel $parcel): array => $this->package($parcel, false), $this->requireParcels()),
            'isCustomsDeclarable' => $customs !== null,
            'declaredValue' => $total?->toFloat(),
            'declaredValueCurrency' => $total?->currency,
            'exportDeclarations' => $customs !== null ? [$this->exportDeclaration($customs)] : null,
            'description' => $this->description ?? throw InvalidConfiguration::invalid('The DHL Express shipment has no description of contents; call description().'),
            'incoterm' => $this->incoterm,
            'unitOfMeasurement' => $this->client->config()->units,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function exportDeclaration(Customs $customs): array
    {
        $number = 0;

        return Payload::clean([
            'lineItems' => array_map(static function (CustomsItem $item) use (&$number): array {
                $number++;

                return Payload::clean([
                    'number' => $number,
                    'description' => $item->description,
                    'price' => (float) $item->unitPrice,
                    'quantity' => ['value' => $item->quantity, 'unitOfMeasurement' => $item->unit],
                    'commodityCodes' => $item->hsCode !== null ? [['typeCode' => 'outbound', 'value' => $item->hsCode]] : null,
                    'manufacturerCountry' => strtoupper($item->originCountry),
                    'weight' => Payload::clean(['netValue' => round($item->netWeight, 3), 'grossValue' => $item->grossWeight !== null ? round($item->grossWeight, 3) : null]),
                ]);
            }, $customs->items),
            'invoice' => Payload::clean([
                'number' => $customs->invoiceNumber,
                'date' => CarbonImmutable::instance($customs->invoiceDate ?? $this->plannedDate())->format('Y-m-d'),
                'termsOfPayment' => $customs->termsOfPayment,
            ]),
            'exportReason' => $customs->exportReason,
            'exportReasonType' => $customs->exportReasonType,
            'shipmentType' => $customs->shipmentType,
            'placeOfIncoterm' => $customs->placeOfIncoterm,
            'incoterm' => $this->incoterm,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function package(Parcel $parcel, bool $forRating): array
    {
        return Payload::clean([
            'typeCode' => $parcel->typeCode,
            'weight' => round($parcel->weight, 3),
            'dimensions' => $parcel->hasDimensions() ? ['length' => (float) $parcel->length, 'width' => (float) $parcel->width, 'height' => (float) $parcel->height] : null,
            'description' => $forRating ? null : $parcel->description,
            'customerReferences' => $parcel->reference !== null && ! $forRating ? [['value' => $parcel->reference, 'typeCode' => 'CU']] : null,
        ]);
    }
}
