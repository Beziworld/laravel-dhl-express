<?php

declare(strict_types=1);

use Beziworld\DhlExpress\Data\Customs;
use Beziworld\DhlExpress\Data\CustomsItem;
use Beziworld\DhlExpress\Data\Document;
use Beziworld\DhlExpress\Data\Party;
use Beziworld\DhlExpress\Data\Rate;
use Beziworld\DhlExpress\Data\TrackingEvent;
use Beziworld\DhlExpress\DhlExpressConfig;
use Beziworld\DhlExpress\Enums\LabelFormat;
use Beziworld\DhlExpress\Enums\TrackingStatus;
use Beziworld\DhlExpress\Exceptions\ApiException;
use Beziworld\DhlExpress\Exceptions\InvalidConfiguration;
use Beziworld\DhlExpress\Shipments\ShipmentBuilder;
use Beziworld\DhlExpress\Tests\TestCase;
use Carbon\CarbonImmutable;

it('reads a minimal configuration with defaults', function (): void {
    $config = DhlExpressConfig::fromArray(['username' => 'key', 'password' => 'secret']);

    expect($config->baseUrl())->toBe('https://express.api.dhl.com/mydhlapi')
        ->and($config->apiVersion)->toBe('3.4.1')
        ->and($config->labelFormat)->toBe(LabelFormat::Pdf)
        ->and($config->units)->toBe('metric')
        ->and(DhlExpressConfig::fromArray(['username' => 'k', 'password' => 's', 'sandbox' => 'true', 'label_format' => 'ZPL'])->baseUrl())->toBe('https://express.api.dhl.com/mydhlapi/test')
        ->and(fn() => $config->requireAccountNumber())->toThrow(InvalidConfiguration::class, 'DHL_EXPRESS_ACCOUNT_NUMBER');
});

it('validates credentials and options', function (array $config, string $message): void {
    expect(fn() => DhlExpressConfig::fromArray($config))->toThrow(InvalidConfiguration::class, $message);
})->with([
    'username' => [['password' => 's'], 'DHL_EXPRESS_USERNAME'],
    'password' => [['username' => 'k'], 'DHL_EXPRESS_PASSWORD'],
    'units' => [['username' => 'k', 'password' => 's', 'units' => 'si'], 'units'],
    'label format' => [['username' => 'k', 'password' => 's', 'label_format' => 'png'], 'label format'],
]);

it('maps a party with registration numbers', function (): void {
    $party = new Party('Max Mustermann', ['Potsdamer Str. 1', 'Hof 2'], 'Berlin', '10785', 'de', '+49301234', vatNumber: 'DE123456789');

    expect($party->toDhl())->toBe([
        'postalAddress' => ['postalCode' => '10785', 'cityName' => 'Berlin', 'countryCode' => 'DE', 'addressLine1' => 'Potsdamer Str. 1', 'addressLine2' => 'Hof 2'],
        'contactInformation' => ['phone' => '+49301234', 'companyName' => 'Max Mustermann', 'fullName' => 'Max Mustermann'],
        'registrationNumbers' => [['typeCode' => 'VAT', 'number' => 'DE123456789', 'issuerCountryCode' => 'DE']],
    ])->and($party->toRateAddress())->toBe(['postalCode' => '10785', 'cityName' => 'Berlin', 'countryCode' => 'DE', 'addressLine1' => 'Potsdamer Str. 1'])
        ->and(fn() => Party::fromArray(['name' => 'x']))->toThrow(InvalidConfiguration::class);
});

it('formats planned dates in the MyDHL format', function (): void {
    $date = CarbonImmutable::parse('2026-11-05 10:00:00', 'Europe/Warsaw');

    expect(ShipmentBuilder::formatDate($date))->toBe('2026-11-05T10:00:00 GMT+01:00')
        ->and(ShipmentBuilder::formatDate($date, false))->toBe('2026-11-05T10:00:00GMT+01:00');
});

it('sums export declaration lines', function (): void {
    $customs = new Customs([new CustomsItem('Shirt', 3, '9.99', 0.6, 'PL'), new CustomsItem('Cap', 2, '5', 0.2, 'CN')], 'eur', 'FV/1');

    expect($customs->total())->amount->toBe('39.97')->currency->toBe('EUR');
});

it('reads billing currency prices and delivery capabilities', function (): void {
    $rate = Rate::fromArray(TestCase::fixture('rates')['products'][0]);

    expect($rate?->total?->amount)->toBe('118.25')
        ->and($rate?->total?->currency)->toBe('EUR')
        ->and(array_keys($rate->prices ?? []))->toBe(['BILLC', 'PULCL'])
        ->and($rate?->transitDays)->toBe(1)
        ->and($rate?->estimatedDelivery?->format('Y-m-d H:i'))->toBe('2026-11-06 23:59')
        ->and(Rate::fromArray(['productName' => 'x']))->toBeNull()
        ->and(Rate::price([['currencyType' => 'PULCL', 'priceCurrency' => 'PLN', 'price' => 10]])?->currency)->toBe('PLN');
});

it('decodes documents and rejects invalid content', function (): void {
    $document = Document::fromArray(['imageFormat' => 'PDF', 'content' => base64_encode('%PDF'), 'typeCode' => 'label']);

    expect($document->isLabel())->toBeTrue()
        ->and($document->content)->toBe('%PDF')
        ->and($document->extension())->toBe('pdf')
        ->and($document->base64())->toBe(base64_encode('%PDF'))
        ->and(fn() => Document::fromArray(['content' => '%%%']))->toThrow(ApiException::class)
        ->and(fn() => Document::fromArray([]))->toThrow(ApiException::class);
});

it('maps checkpoint codes and parses local times', function (?string $code, TrackingStatus $status): void {
    expect(TrackingStatus::fromCode($code))->toBe($status);
})->with([
    ['OK', TrackingStatus::Delivered],
    ['wc', TrackingStatus::OutForDelivery],
    ['PU', TrackingStatus::PickedUp],
    ['OH', TrackingStatus::Exception],
    ['RT', TrackingStatus::Returned],
    ['AF', TrackingStatus::InTransit],
    [null, TrackingStatus::Unknown],
]);

it('reads checkpoint times with the GMT offset', function (): void {
    $event = TrackingEvent::fromArray(['date' => '2026-11-05', 'time' => '16:30:00', 'GMTOffset' => '+09:00', 'typeCode' => 'PU', 'serviceArea' => [['code' => 'TYO', 'description' => 'Tokyo-JP']]]);

    expect($event->occurredAt?->format('Y-m-d H:i P'))->toBe('2026-11-05 16:30 +09:00')
        ->and($event->serviceAreaCode)->toBe('TYO')
        ->and($event->location)->toBe('Tokyo-JP')
        ->and(TrackingEvent::parseTime('05/11/2026', null, 'UTC'))->toBeNull();
});

it('parses both MyDHL error shapes', function (): void {
    $problem = ApiException::fromResponse(['instance' => '/expressapi/shipments', 'detail' => "998: ShipTimeStamp is not well formatted.(Expected Sample Format : '2010-02-11T17:10:09 GMT+01:00')", 'title' => 'Bad request', 'message' => 'Bad request', 'status' => '400', 'additionalDetails' => ['plannedShippingDateAndTime']], 400);
    $gateway = ApiException::fromResponse(['reasons' => [['msg' => 'Invalid Credentials']], 'details' => ['msgId' => 'Id-0181']], 401);

    expect($problem->errorCode())->toBe('998')
        ->and($problem->details())->toBe(['plannedShippingDateAndTime'])
        ->and($problem->isValidationError())->toBeTrue()
        ->and($problem->getMessage())->toContain('ShipTimeStamp')
        ->and($gateway->isAuthenticationError())->toBeTrue()
        ->and($gateway->getMessage())->toBe('DHL Express request failed (HTTP 401): Invalid Credentials')
        ->and($gateway->errorCode())->toBeNull();
});
