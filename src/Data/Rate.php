<?php

declare(strict_types=1);

namespace Beziworld\DhlExpress\Data;

use Beziworld\DhlExpress\Support\Payload;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * Price and delivery capability of one DHL Express product.
 *
 * total is the price in the billing currency (BILLC) when present; prices
 * holds every currency type returned (BILLC, PULCL, BASEC).
 */
final readonly class Rate
{
    /**
     * @param array<string, Money> $prices
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public string $productCode,
        public ?string $productName,
        public ?string $localProductCode,
        public ?Money $total,
        public array $prices,
        public ?CarbonImmutable $estimatedDelivery,
        public ?int $transitDays,
        public bool $customerAgreement,
        public array $raw,
    ) {}

    /**
     * @param array<array-key, mixed> $data A products item of the Rating or Products API.
     */
    public static function fromArray(array $data): ?self
    {
        $code = Payload::string($data, 'productCode');

        if ($code === null) {
            return null;
        }

        $prices = [];

        foreach (Payload::items($data, 'totalPrice') as $price) {
            $money = self::money($price);

            if ($money !== null) {
                $prices[Payload::string($price, 'currencyType') ?? (string) count($prices)] = $money;
            }
        }

        $delivery = Payload::string($data, 'deliveryCapabilities.estimatedDeliveryDateAndTime');
        $days = Payload::string($data, 'deliveryCapabilities.totalTransitDays');

        try {
            $estimated = $delivery !== null ? CarbonImmutable::parse($delivery) : null;
        } catch (Throwable) {
            $estimated = null;
        }

        return new self(
            productCode: $code,
            productName: Payload::string($data, 'productName'),
            localProductCode: Payload::string($data, 'localProductCode'),
            total: $prices['BILLC'] ?? ($prices === [] ? null : reset($prices)),
            prices: $prices,
            estimatedDelivery: $estimated,
            transitDays: is_numeric($days) ? (int) $days : null,
            customerAgreement: ($data['isCustomerAgreement'] ?? false) === true,
            raw: $data,
        );
    }

    /**
     * Billing currency price from a list of {currencyType, priceCurrency, price} entries.
     *
     * @param list<array<array-key, mixed>> $prices
     */
    public static function price(array $prices): ?Money
    {
        $first = null;

        foreach ($prices as $price) {
            $money = self::money($price);

            if ($money !== null && Payload::string($price, 'currencyType') === 'BILLC') {
                return $money;
            }

            $first ??= $money;
        }

        return $first;
    }

    /**
     * @param array<array-key, mixed> $price
     */
    private static function money(array $price): ?Money
    {
        $amount = $price['price'] ?? null;
        $currency = Payload::string($price, 'priceCurrency');

        return is_numeric($amount) && $currency !== null ? Money::of($amount, $currency) : null;
    }
}
