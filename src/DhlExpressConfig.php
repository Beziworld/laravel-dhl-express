<?php

declare(strict_types=1);

namespace Beziworld\DhlExpress;

use Beziworld\DhlExpress\Data\Party;
use Beziworld\DhlExpress\Enums\LabelFormat;
use Beziworld\DhlExpress\Exceptions\InvalidConfiguration;
use Beziworld\DhlExpress\Support\Payload;
use Beziworld\DhlExpress\Support\RetryPolicy;

/**
 * Validated, immutable configuration of one MyDHL API connection (credentials and account).
 */
final readonly class DhlExpressConfig
{
    public const string UNITS_METRIC = 'metric';

    public const string UNITS_IMPERIAL = 'imperial';

    /**
     * @param int $retries Additional attempts of requests that are safe to repeat (retry.attempts minus one).
     * @param int $retryDelayMs Delay before the first retry in milliseconds, doubled for every next one.
     */
    public function __construct(
        public string $username,
        #[\SensitiveParameter]
        public string $password,
        public ?string $accountNumber = null,
        public bool $sandbox = false,
        public ?Party $shipper = null,
        public string $units = self::UNITS_METRIC,
        public LabelFormat $labelFormat = LabelFormat::Pdf,
        public ?string $labelTemplate = null,
        public string $timezone = 'UTC',
        public string $language = 'eng',
        public string $apiVersion = '3.4.1',
        public int $timeout = 30,
        public int $retries = 2,
        public int $retryDelayMs = 200,
    ) {}

    /**
     * @param array<string, mixed> $config
     *
     * @throws InvalidConfiguration When credentials or options are invalid.
     */
    public static function fromArray(array $config): self
    {
        $units = Payload::string($config, 'units') ?? self::UNITS_METRIC;

        if (! in_array($units, [self::UNITS_METRIC, self::UNITS_IMPERIAL], true)) {
            throw InvalidConfiguration::invalid(sprintf('DHL Express units must be "metric" or "imperial", "%s" given.', $units));
        }

        $format = Payload::string($config, 'label_format') ?? LabelFormat::Pdf->value;
        $labelFormat = LabelFormat::tryFrom(strtolower($format)) ?? throw InvalidConfiguration::invalid(sprintf('DHL Express label format must be pdf, zpl, epl or lp2, "%s" given.', $format));
        $shipper = is_array($config['shipper'] ?? null) && Payload::string($config['shipper'], 'name') !== null ? Party::fromArray($config['shipper']) : null;
        $int = static fn(string $key, int $default, int $min): int => is_numeric($config[$key] ?? null) ? max($min, (int) $config[$key]) : $default;
        $retry = is_array($config['retry'] ?? null) ? $config['retry'] : [];

        // The flat "retries" and "retry_delay" keys only exist in configuration files published by earlier releases.
        $attempts = is_numeric($config['retries'] ?? null) ? (int) $config['retries'] + 1 : (is_numeric($retry['attempts'] ?? null) ? (int) $retry['attempts'] : 3);
        $sleep = is_numeric($config['retry_delay'] ?? null) ? (int) $config['retry_delay'] : (is_numeric($retry['sleep'] ?? null) ? (int) $retry['sleep'] : 200);

        return new self(
            username: Payload::string($config, 'username') ?? throw InvalidConfiguration::missing('username (API key)', 'DHL_EXPRESS_USERNAME'),
            password: Payload::string($config, 'password') ?? throw InvalidConfiguration::missing('password (API secret)', 'DHL_EXPRESS_PASSWORD'),
            accountNumber: Payload::string($config, 'account_number'),
            sandbox: filter_var($config['sandbox'] ?? false, FILTER_VALIDATE_BOOL),
            shipper: $shipper,
            units: $units,
            labelFormat: $labelFormat,
            labelTemplate: Payload::string($config, 'label_template'),
            timezone: Payload::string($config, 'timezone') ?? 'UTC',
            language: Payload::string($config, 'language') ?? 'eng',
            apiVersion: Payload::string($config, 'api_version') ?? '3.4.1',
            timeout: $int('timeout', 30, 1),
            retries: max(0, $attempts - 1),
            retryDelayMs: max(0, $sleep),
        );
    }

    /**
     * Retry rules for requests that are safe to repeat.
     */
    public function retryPolicy(): RetryPolicy
    {
        return new RetryPolicy($this->retries + 1, $this->retryDelayMs);
    }

    /**
     * Test (express.api.dhl.com/mydhlapi/test) or production base URL.
     */
    public function baseUrl(): string
    {
        return $this->sandbox ? 'https://express.api.dhl.com/mydhlapi/test' : 'https://express.api.dhl.com/mydhlapi';
    }

    public function requireAccountNumber(): string
    {
        return $this->accountNumber ?? throw InvalidConfiguration::missing('account_number', 'DHL_EXPRESS_ACCOUNT_NUMBER');
    }

    public function requireShipper(): Party
    {
        return $this->shipper ?? throw InvalidConfiguration::invalid('No DHL Express shipper is configured: set DHL_EXPRESS_SHIPPER_* in the environment or call shipper() on the builder.');
    }
}
