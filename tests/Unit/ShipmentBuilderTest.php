<?php

declare(strict_types=1);

use Beziworld\DhlExpress\Data\Customs;
use Beziworld\DhlExpress\Data\CustomsItem;
use Beziworld\DhlExpress\Data\Money;
use Beziworld\DhlExpress\Data\Parcel;
use Beziworld\DhlExpress\Data\Party;
use Beziworld\DhlExpress\Enums\LabelFormat;
use Beziworld\DhlExpress\Enums\Product;
use Beziworld\DhlExpress\Exceptions\InvalidConfiguration;
use Beziworld\DhlExpress\Facades\DhlExpress;
use Carbon\CarbonImmutable;

function dhlRecipient(string $country = 'DE'): Party
{
    return new Party('Max Mustermann', 'Potsdamer Str. 1', 'Berlin', '10785', $country, '+49301234', email: 'max@example.com');
}

it('builds a shipment request with the configured shipper and account', function (): void {
    $body = DhlExpress::shipment()
        ->to(dhlRecipient())
        ->product(Product::ExpressWorldwideEu)
        ->parcel(new Parcel(1.5, 20, 15, 10, description: 'Books', reference: 'ORDER-1'))
        ->description('Books')
        ->reference('ORDER-1')
        ->plannedAt(CarbonImmutable::parse('2026-11-05 10:00', 'Europe/Warsaw'))
        ->labelFormat(LabelFormat::Zpl, 'ECOM26_84_001')
        ->toArray();

    expect($body['plannedShippingDateAndTime'])->toBe('2026-11-05T10:00:00 GMT+01:00')
        ->and($body['pickup'])->toBe(['isRequested' => false])
        ->and($body['productCode'])->toBe('U')
        ->and($body['accounts'])->toBe([['typeCode' => 'shipper', 'number' => '123456789']])
        ->and($body['outputImageProperties'])->toBe(['encodingFormat' => 'zpl', 'imageOptions' => [['typeCode' => 'label', 'templateName' => 'ECOM26_84_001']]])
        ->and($body['customerReferences'])->toBe([['value' => 'ORDER-1', 'typeCode' => 'CU']])
        ->and($body['customerDetails']['shipperDetails']['contactInformation'])->toBe(['email' => 'shop@example.com', 'phone' => '+48500600700', 'companyName' => 'ACME Sp. z o.o.', 'fullName' => 'Jan Nowak'])
        ->and($body['customerDetails']['shipperDetails']['registrationNumbers'][1])->toBe(['typeCode' => 'EOR', 'number' => 'PL525000000000000', 'issuerCountryCode' => 'PL'])
        ->and($body['customerDetails']['receiverDetails']['postalAddress']['cityName'])->toBe('Berlin')
        ->and($body['content'])->toBe([
            'packages' => [['weight' => 1.5, 'dimensions' => ['length' => 20.0, 'width' => 15.0, 'height' => 10.0], 'description' => 'Books', 'customerReferences' => [['value' => 'ORDER-1', 'typeCode' => 'CU']]]],
            'isCustomsDeclarable' => false,
            'description' => 'Books',
            'incoterm' => 'DAP',
            'unitOfMeasurement' => 'metric',
        ]);
});

it('adds an export declaration, invoice, services, pickup and accounts', function (): void {
    $body = DhlExpress::shipment()
        ->to(dhlRecipient('US'))
        ->product('P')
        ->parcel(new Parcel(1, typeCode: '2BP'))
        ->description('Cotton T-shirts')
        ->incoterm('ddp')
        ->customs(new Customs(
            items: [new CustomsItem('Cotton T-shirt', 3, '12.00', 0.6, 'pl', '610910')],
            currency: 'usd',
            invoiceNumber: 'FV/1/2026',
            invoiceDate: CarbonImmutable::parse('2026-11-04'),
            exportReasonType: 'commercial_purpose_or_sale',
        ))
        ->insurance(Money::of(36, 'USD'))
        ->service('DD')
        ->payer('987654321')
        ->dutiesAndTaxesAccount('555555555')
        ->requestPickup('17:00', 'reception')
        ->withWaybill()
        ->withRateEstimates()
        ->notify('max@example.com', 'Your order is on its way')
        ->with(['getAdditionalInformation' => [['typeCode' => 'pickupDetails', 'isRequested' => true]]])
        ->toArray();

    $declaration = $body['content']['exportDeclarations'][0];

    expect($body['accounts'])->toBe([
        ['typeCode' => 'shipper', 'number' => '123456789'],
        ['typeCode' => 'payer', 'number' => '987654321'],
        ['typeCode' => 'duties-taxes', 'number' => '555555555'],
    ])
        ->and($body['pickup'])->toBe(['isRequested' => true, 'closeTime' => '17:00', 'location' => 'reception'])
        ->and($body['getRateEstimates'])->toBeTrue()
        ->and($body['valueAddedServices'])->toBe([['serviceCode' => 'II', 'value' => 36.0, 'currency' => 'USD'], ['serviceCode' => 'DD']])
        ->and($body['outputImageProperties']['imageOptions'])->toBe([
            ['typeCode' => 'label'],
            ['typeCode' => 'waybillDoc', 'isRequested' => true],
            ['typeCode' => 'invoice', 'isRequested' => true, 'invoiceType' => 'commercial'],
        ])
        ->and($body['shipmentNotification'])->toBe([['typeCode' => 'email', 'receiverId' => 'max@example.com', 'languageCode' => 'eng', 'bespokeMessage' => 'Your order is on its way']])
        ->and($body['content']['isCustomsDeclarable'])->toBeTrue()
        ->and($body['content']['declaredValue'])->toBe(36.0)
        ->and($body['content']['declaredValueCurrency'])->toBe('USD')
        ->and($body['content']['incoterm'])->toBe('DDP')
        ->and($body['content']['packages'][0])->toBe(['typeCode' => '2BP', 'weight' => 1.0])
        ->and($declaration['lineItems'][0])->toBe([
            'number' => 1,
            'description' => 'Cotton T-shirt',
            'price' => 12.0,
            'quantity' => ['value' => 3, 'unitOfMeasurement' => 'PCS'],
            'commodityCodes' => [['typeCode' => 'outbound', 'value' => '610910']],
            'manufacturerCountry' => 'PL',
            'weight' => ['netValue' => 0.6],
        ])
        ->and($declaration['invoice'])->toBe(['number' => 'FV/1/2026', 'date' => '2026-11-04'])
        ->and($declaration['exportReasonType'])->toBe('commercial_purpose_or_sale')
        ->and($declaration['incoterm'])->toBe('DDP')
        ->and($body['getAdditionalInformation'])->toBe([['typeCode' => 'pickupDetails', 'isRequested' => true]]);
});

it('builds the rate request with flat addresses and a declared value', function (): void {
    $body = DhlExpress::shipment()
        ->to(dhlRecipient('US'))
        ->parcel(new Parcel(2, 30, 20, 10, reference: 'not rated'))
        ->customs(new Customs([new CustomsItem('Shirt', 2, '10', 0.4, 'PL')], 'EUR', 'FV/2'))
        ->plannedAt(CarbonImmutable::parse('2026-11-05 13:00', 'Europe/Warsaw'))
        ->toRateArray();

    expect($body['customerDetails']['shipperDetails'])->toBe(['postalCode' => '00-001', 'cityName' => 'Warszawa', 'countryCode' => 'PL', 'addressLine1' => 'ul. Prosta 1'])
        ->and($body['plannedShippingDateAndTime'])->toBe('2026-11-05T13:00:00GMT+01:00')
        ->and($body['isCustomsDeclarable'])->toBeTrue()
        ->and($body['monetaryAmount'])->toBe([['typeCode' => 'declaredValue', 'value' => 20.0, 'currency' => 'EUR']])
        ->and($body['packages'])->toBe([['weight' => 2.0, 'dimensions' => ['length' => 30.0, 'width' => 20.0, 'height' => 10.0]]])
        ->and($body)->not->toHaveKey('productCode');
});

it('defaults the planned time to the near future in the configured time zone', function (): void {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-04 12:00:00', 'UTC'));

    $body = DhlExpress::shipment()->to(dhlRecipient())->product('U')->parcel(new Parcel(1))->description('Books')->toArray();

    expect($body['plannedShippingDateAndTime'])->toBe('2026-11-04T13:15:00 GMT+01:00');

    CarbonImmutable::setTestNow();
});

it('rejects incomplete shipments', function (): void {
    expect(fn() => DhlExpress::shipment()->product('U')->parcel(new Parcel(1))->description('x')->toArray())->toThrow(InvalidConfiguration::class, 'recipient')
        ->and(fn() => DhlExpress::shipment()->to(dhlRecipient())->parcel(new Parcel(1))->description('x')->toArray())->toThrow(InvalidConfiguration::class, 'product')
        ->and(fn() => DhlExpress::shipment()->to(dhlRecipient())->product('U')->description('x')->toArray())->toThrow(InvalidConfiguration::class, 'parcels')
        ->and(fn() => DhlExpress::shipment()->to(dhlRecipient())->product('U')->parcel(new Parcel(1))->toArray())->toThrow(InvalidConfiguration::class, 'description');
});
