<?php

declare(strict_types=1);

namespace Beziworld\DhlExpress;

use Beziworld\DhlExpress\Data\AddressMatch;
use Beziworld\DhlExpress\Data\Document;
use Beziworld\DhlExpress\Data\Parcel;
use Beziworld\DhlExpress\Data\Party;
use Beziworld\DhlExpress\Data\PickupConfirmation;
use Beziworld\DhlExpress\Data\PickupRequest;
use Beziworld\DhlExpress\Data\Rate;
use Beziworld\DhlExpress\Data\ShipmentResult;
use Beziworld\DhlExpress\Data\TrackedShipment;
use Beziworld\DhlExpress\Events\PickupCancelled;
use Beziworld\DhlExpress\Events\PickupScheduled;
use Beziworld\DhlExpress\Events\ShipmentCreated;
use Beziworld\DhlExpress\Exceptions\ApiException;
use Beziworld\DhlExpress\Shipments\ShipmentBuilder;
use Beziworld\DhlExpress\Support\HttpLogger;
use Beziworld\DhlExpress\Support\Payload;
use Beziworld\DhlExpress\Support\RetryPolicy;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use Psr\Log\LoggerInterface;

/**
 * Client of the DHL Express MyDHL API for one set of credentials and account.
 *
 * Every request carries HTTP Basic credentials, the x-version header and a
 * Message-Reference. Read-only calls (rates, products, tracking, proof of
 * delivery, address validation, reference data) are retried on connection
 * errors, HTTP 429 and 5xx with an exponential delay; shipments and pickups
 * are sent exactly once.
 */
final class DhlExpressClient
{
    public function __construct(
        private readonly DhlExpressConfig $config,
        private readonly HttpFactory $http,
        private readonly ?Dispatcher $events = null,
        private readonly string $connection = 'default',
        private readonly ?LoggerInterface $logger = null,
    ) {}

    public function config(): DhlExpressConfig
    {
        return $this->config;
    }

    public function connectionName(): string
    {
        return $this->connection;
    }

    /**
     * Starts a shipment builder bound to this account.
     */
    public function shipment(): ShipmentBuilder
    {
        return new ShipmentBuilder($this);
    }

    /**
     * Creates a shipment and returns its waybill number and decoded documents.
     *
     * @param ShipmentBuilder|array<string, mixed> $shipment A builder or a complete request body.
     */
    public function createShipment(ShipmentBuilder|array $shipment): ShipmentResult
    {
        $result = ShipmentResult::fromArray($this->json('POST', '/shipments', $shipment instanceof ShipmentBuilder ? $shipment->toArray() : $shipment, write: true));

        $this->events?->dispatch(new ShipmentCreated($this->connection, $result));

        return $result;
    }

    /**
     * Validates a shipment without creating it (validateDataOnly=true) and returns the warnings.
     *
     * @param ShipmentBuilder|array<string, mixed> $shipment
     * @return list<string>
     */
    public function validateShipment(ShipmentBuilder|array $shipment): array
    {
        $data = $this->json('POST', '/shipments', $shipment instanceof ShipmentBuilder ? $shipment->toArray() : $shipment, ['validateDataOnly' => 'true']);

        return Payload::strings($data, 'warnings');
    }

    /**
     * Products and prices for a shipment, cheapest first.
     *
     * @param ShipmentBuilder|array<string, mixed> $shipment
     * @return list<Rate>
     */
    public function rates(ShipmentBuilder|array $shipment): array
    {
        $data = $this->json('POST', '/rates', $shipment instanceof ShipmentBuilder ? $shipment->toRateArray() : $shipment);
        $rates = array_values(array_filter(array_map(Rate::fromArray(...), Payload::items($data, 'products'))));
        usort($rates, static fn(Rate $a, Rate $b): int => ($a->total?->toFloat() ?? PHP_FLOAT_MAX) <=> ($b->total?->toFloat() ?? PHP_FLOAT_MAX));

        return $rates;
    }

    /**
     * Products available between two addresses for a single package, without prices.
     *
     * @return list<Rate>
     */
    public function products(Party $from, Party $to, Parcel $parcel, ?DateTimeInterface $date = null, bool $customsDeclarable = false): array
    {
        $data = $this->json('GET', '/products', query: array_filter([
            'accountNumber' => $this->config->requireAccountNumber(),
            'originCountryCode' => strtoupper($from->countryCode),
            'originPostalCode' => $from->postalCode,
            'originCityName' => $from->city,
            'destinationCountryCode' => strtoupper($to->countryCode),
            'destinationPostalCode' => $to->postalCode,
            'destinationCityName' => $to->city,
            'weight' => Payload::number($parcel->weight, 3),
            'length' => Payload::number($parcel->length ?? 1),
            'width' => Payload::number($parcel->width ?? 1),
            'height' => Payload::number($parcel->height ?? 1),
            'plannedShippingDate' => CarbonImmutable::instance($date ?? CarbonImmutable::now($this->config->timezone))->format('Y-m-d'),
            'isCustomsDeclarable' => $customsDeclarable ? 'true' : 'false',
            'unitOfMeasurement' => $this->config->units,
        ], static fn(string $value): bool => $value !== ''));

        return array_values(array_filter(array_map(Rate::fromArray(...), Payload::items($data, 'products'))));
    }

    /**
     * Checkpoints of a shipment.
     *
     * @throws ApiException With httpStatus() 404 when DHL has no data for the number.
     */
    public function track(string $trackingNumber, string $view = 'all-checkpoints'): TrackedShipment
    {
        $data = $this->json('GET', '/shipments/' . rawurlencode($trackingNumber) . '/tracking', query: ['trackingView' => $view, 'levelOfDetail' => 'all'], headers: ['Accept-Language' => $this->config->language]);

        return $this->trackedShipments($data)[0] ?? throw new ApiException(sprintf('DHL Express returned no tracking data for %s.', $trackingNumber), 404);
    }

    /**
     * Checkpoints of several shipments (up to 200 numbers).
     *
     * @param list<string> $trackingNumbers
     * @return list<TrackedShipment>
     */
    public function trackMany(array $trackingNumbers, string $view = 'all-checkpoints'): array
    {
        $query = implode('&', array_map(static fn(string $number): string => 'shipmentTrackingNumber=' . rawurlencode($number), array_slice($trackingNumbers, 0, 200)));

        return $this->trackedShipments($this->json('GET', '/tracking?' . $query, query: ['trackingView' => $view, 'levelOfDetail' => 'shipment'], headers: ['Accept-Language' => $this->config->language]));
    }

    /**
     * Electronic proof of delivery as a decoded PDF.
     *
     * @param string $content epod-summary, epod-detail, epod-detail-esig, epod-summary-esig, epod-table, epod-table-detail or epod-table-esig.
     */
    public function proofOfDelivery(string $trackingNumber, string $content = 'epod-summary'): Document
    {
        $data = $this->json('GET', '/shipments/' . rawurlencode($trackingNumber) . '/proof-of-delivery', query: [
            'shipperAccountNumber' => $this->config->requireAccountNumber(),
            'content' => $content,
        ]);

        $document = Payload::items($data, 'documents')[0] ?? throw ApiException::malformed('no proof of delivery document returned');

        return Document::fromArray($document);
    }

    /**
     * Customs and waybill images of an existing shipment (not the transport label).
     *
     * @param string $typeCode commercial-invoice, waybill, customs-entry, dhl-issued-proforma-invoice, generic-entry-summary or transport-accompanying-document.
     * @return list<Document>
     */
    public function shipmentImages(string $trackingNumber, DateTimeInterface $shippedAt, string $typeCode = 'commercial-invoice'): array
    {
        $data = $this->json('GET', '/shipments/' . rawurlencode($trackingNumber) . '/get-image', query: [
            'shipperAccountNumber' => $this->config->requireAccountNumber(),
            'typeCode' => $typeCode,
            'pickupYearAndMonth' => CarbonImmutable::instance($shippedAt)->format('Y-m'),
            'encodingFormat' => 'pdf',
        ]);

        return array_map(Document::fromArray(...), Payload::items($data, 'documents'));
    }

    /**
     * Books a courier pickup. The request is never retried automatically.
     */
    public function schedulePickup(PickupRequest $pickup): PickupConfirmation
    {
        $address = $pickup->address ?? $this->config->requireShipper();

        $data = $this->json('POST', '/pickups', Payload::clean([
            'plannedPickupDateAndTime' => ShipmentBuilder::formatDate($pickup->readyAt),
            'closeTime' => $pickup->closeTime,
            'location' => $pickup->location,
            'locationType' => $pickup->locationType,
            'accounts' => [['typeCode' => 'shipper', 'number' => $this->config->requireAccountNumber()]],
            'specialInstructions' => $pickup->remark !== null ? [['value' => $pickup->remark]] : null,
            'customerDetails' => ['shipperDetails' => $address->toDhl()],
            'shipmentDetails' => [[
                'productCode' => $pickup->productCode,
                'isCustomsDeclarable' => $pickup->customsDeclarable,
                'unitOfMeasurement' => $this->config->units,
                'packages' => array_map(static fn(Parcel $parcel): array => Payload::clean([
                    'typeCode' => $parcel->typeCode,
                    'weight' => round($parcel->weight, 3),
                    'dimensions' => $parcel->hasDimensions() ? ['length' => (float) $parcel->length, 'width' => (float) $parcel->width, 'height' => (float) $parcel->height] : null,
                ]), $pickup->parcels),
            ]],
        ]), write: true);

        $confirmation = PickupConfirmation::fromArray($data);

        $this->events?->dispatch(new PickupScheduled($this->connection, $confirmation));

        return $confirmation;
    }

    /**
     * Cancels a booked pickup (the whole consolidated pickup); returns the DHL message.
     */
    public function cancelPickup(string $dispatchConfirmationNumber, string $requestorName, string $reason = 'not needed'): ?string
    {
        $data = $this->json('DELETE', '/pickups/' . rawurlencode($dispatchConfirmationNumber), query: ['requestorName' => $requestorName, 'reason' => $reason], write: true);

        $this->events?->dispatch(new PickupCancelled($this->connection, $dispatchConfirmationNumber));

        return Payload::string($data, 'message');
    }

    /**
     * Checks that DHL Express serves a pickup or delivery locality.
     *
     * @param 'pickup'|'delivery' $type
     * @return list<AddressMatch>
     */
    public function validateAddress(string $countryCode, ?string $postalCode = null, ?string $cityName = null, string $type = 'delivery'): array
    {
        $data = $this->json('GET', '/address-validate', query: array_filter([
            'type' => $type,
            'countryCode' => strtoupper($countryCode),
            'postalCode' => $postalCode,
            'cityName' => $cityName,
        ], static fn(?string $value): bool => $value !== null && $value !== ''));

        return array_map(AddressMatch::fromArray(...), Payload::items($data, 'address'));
    }

    /**
     * Reference data set, e.g. trackingEventCode, productCode, serviceCode, packageTypeCode.
     *
     * @return array<array-key, mixed>
     */
    public function referenceData(string $datasetName, ?string $filterByAttribute = null, ?string $filterByValue = null): array
    {
        return $this->json('GET', '/reference-data', query: array_filter([
            'datasetName' => $datasetName,
            'filterByAttribute' => $filterByAttribute,
            'filterByValue' => $filterByValue,
        ], static fn(?string $value): bool => $value !== null));
    }

    /**
     * Sends any request to the MyDHL API and returns the decoded body.
     *
     * @param array<string, mixed> $body
     * @param array<string, string> $query
     * @param bool $write true for calls with side effects: they are never retried.
     * @return array<array-key, mixed>
     */
    public function request(string $method, string $path, array $body = [], array $query = [], bool $write = true): array
    {
        return $this->json(strtoupper($method), '/' . ltrim($path, '/'), $body, $query, write: $write);
    }

    /**
     * @param array<array-key, mixed> $data
     * @return list<TrackedShipment>
     */
    private function trackedShipments(array $data): array
    {
        return array_map(fn(array $shipment): TrackedShipment => TrackedShipment::fromArray($shipment, $this->config->timezone), Payload::items($data, 'shipments'));
    }

    /**
     * @param array<string, mixed> $body
     * @param array<string, string> $query
     * @param array<string, string> $headers
     * @return array<array-key, mixed>
     */
    private function json(string $method, string $path, array $body = [], array $query = [], array $headers = [], bool $write = false): array
    {
        $data = $this->send($method, $path, $body, $query, $headers, $write)->json();

        return is_array($data) ? $data : [];
    }

    /**
     * Executes a request and converts failures into exceptions.
     *
     * @param array<string, mixed> $body
     * @param array<string, string> $query
     * @param array<string, string> $headers
     */
    private function send(string $method, string $path, array $body, array $query, array $headers, bool $write): Response
    {
        // Calls that create or cancel something are sent once; only reads are repeated after a transient failure.
        $policy = $this->config->retryPolicy();
        $attempts = $write ? 1 : $policy->attempts;
        $url = $path . ($query !== [] ? (str_contains($path, '?') ? '&' : '?') . http_build_query($query) : '');

        for ($attempt = 1; ; $attempt++) {
            try {
                $response = $this->api()->withHeaders($headers)->send($method, $url, $body === [] ? [] : ['json' => $body]);
            } catch (ConnectionException $exception) {
                if ($attempt < $attempts) {
                    Sleep::usleep($policy->delay($attempt) * 1000);

                    continue;
                }

                throw ApiException::transport($exception);
            }

            if ($response->successful()) {
                return $response;
            }

            if (RetryPolicy::isTransientResponse($response) && $attempt < $attempts) {
                Sleep::usleep($policy->delay($attempt) * 1000);

                continue;
            }

            $payload = $response->json();
            $retryAfter = $response->header('Retry-After');

            throw ApiException::fromResponse(is_array($payload) ? $payload : [], $response->status(), is_numeric($retryAfter) ? (int) $retryAfter : null);
        }
    }

    private function api(): PendingRequest
    {
        $request = $this->http->createPendingRequest();

        if ($this->logger !== null) {
            $request->withMiddleware(HttpLogger::middleware($this->logger, 'DHL Express'));
        }

        return $request
            ->baseUrl($this->config->baseUrl())
            ->timeout($this->config->timeout)
            ->withBasicAuth($this->config->username, $this->config->password)
            ->acceptJson()
            ->withHeaders([
                'x-version' => $this->config->apiVersion,
                'Message-Reference' => (string) Str::uuid(),
                'Message-Reference-Date' => CarbonImmutable::now('UTC')->format('D, d M Y H:i:s') . ' GMT',
            ]);
    }
}
