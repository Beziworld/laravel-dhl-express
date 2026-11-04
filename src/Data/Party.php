<?php

declare(strict_types=1);

namespace Beziworld\DhlExpress\Data;

use Beziworld\DhlExpress\Exceptions\InvalidConfiguration;
use Beziworld\DhlExpress\Support\Payload;

/**
 * Shipper, receiver or pickup location: contact details with a postal address.
 *
 * MyDHL requires a company name for every party; the person name is used
 * when no company is given. Address lines are limited to 45 characters.
 */
final readonly class Party
{
    /** @var list<string> */
    public array $addressLines;

    /**
     * @param string|list<string> $address Street address; an array for up to three lines.
     * @param string|null $vatNumber VAT number sent as a registration number of type VAT.
     * @param string|null $eori EORI number sent as a registration number of type EOR.
     */
    public function __construct(
        public string $name,
        string|array $address,
        public string $city,
        public string $postalCode,
        public string $countryCode,
        public string $phone,
        public ?string $company = null,
        public ?string $email = null,
        public ?string $provinceCode = null,
        public ?string $vatNumber = null,
        public ?string $eori = null,
        public ?string $typeCode = null,
    ) {
        $this->addressLines = array_values(array_filter(array_map(trim(...), is_array($address) ? $address : [$address]), static fn(string $line): bool => $line !== ''));
    }

    /**
     * Builds a party from a configuration array (snake_case keys).
     *
     * @param array<array-key, mixed> $config
     */
    public static function fromArray(array $config): self
    {
        $required = static fn(string $key): string => Payload::string($config, $key) ?? throw InvalidConfiguration::invalid(sprintf('DHL Express party is missing "%s".', $key));
        $address = $config['address'] ?? null;

        return new self(
            name: $required('name'),
            address: is_array($address) ? array_values(array_map(strval(...), array_filter($address, is_scalar(...)))) : (is_scalar($address) ? (string) $address : throw InvalidConfiguration::invalid('DHL Express party is missing "address".')),
            city: $required('city'),
            postalCode: $required('postal_code'),
            countryCode: strtoupper($required('country_code')),
            phone: $required('phone'),
            company: Payload::string($config, 'company'),
            email: Payload::string($config, 'email'),
            provinceCode: Payload::string($config, 'province_code'),
            vatNumber: Payload::string($config, 'vat_number'),
            eori: Payload::string($config, 'eori'),
        );
    }

    /**
     * Flat address used by the Rating API.
     *
     * @return array<string, string>
     */
    public function toRateAddress(): array
    {
        /** @var array<string, string> */
        return Payload::clean([
            'postalCode' => $this->postalCode,
            'cityName' => $this->city,
            'countryCode' => strtoupper($this->countryCode),
            'provinceCode' => $this->provinceCode,
            'addressLine1' => $this->addressLines[0] ?? null,
        ]);
    }

    /**
     * MyDHL party: {postalAddress, contactInformation, registrationNumbers, typeCode}.
     *
     * @return array<string, mixed>
     */
    public function toDhl(): array
    {
        $registrations = [];

        if ($this->vatNumber !== null) {
            $registrations[] = ['typeCode' => 'VAT', 'number' => $this->vatNumber, 'issuerCountryCode' => strtoupper($this->countryCode)];
        }

        if ($this->eori !== null) {
            $registrations[] = ['typeCode' => 'EOR', 'number' => $this->eori, 'issuerCountryCode' => strtoupper($this->countryCode)];
        }

        return Payload::clean([
            'postalAddress' => [
                'postalCode' => $this->postalCode,
                'cityName' => $this->city,
                'countryCode' => strtoupper($this->countryCode),
                'provinceCode' => $this->provinceCode,
                'addressLine1' => $this->addressLines[0] ?? '',
                'addressLine2' => $this->addressLines[1] ?? null,
                'addressLine3' => $this->addressLines[2] ?? null,
            ],
            'contactInformation' => [
                'email' => $this->email,
                'phone' => $this->phone,
                'companyName' => $this->company ?? $this->name,
                'fullName' => $this->name,
            ],
            'registrationNumbers' => $registrations,
            'typeCode' => $this->typeCode,
        ]);
    }
}
