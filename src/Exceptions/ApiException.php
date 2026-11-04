<?php

declare(strict_types=1);

namespace Beziworld\DhlExpress\Exceptions;

use Throwable;

/**
 * Raised when the MyDHL API rejects a request, returns an unexpected document or cannot be reached.
 *
 * MyDHL answers with a problem document ({instance, title, detail,
 * status, additionalDetails}); detail usually starts with a numeric DHL
 * code ("998: ShipTimeStamp is not well formatted"), exposed by
 * errorCode(). The API gateway answers authentication failures with
 * {reasons: [{msg}], details: {msgId}} instead.
 */
final class ApiException extends DhlExpressException
{
    /**
     * @param list<string> $details
     */
    public function __construct(
        string $message,
        private readonly ?int $httpStatus = null,
        private readonly ?string $errorCode = null,
        private readonly ?string $detail = null,
        private readonly array $details = [],
        private readonly ?int $retryAfter = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $httpStatus ?? 0, $previous);
    }

    /**
     * @param array<array-key, mixed> $payload
     */
    public static function fromResponse(array $payload, int $httpStatus, ?int $retryAfter = null): self
    {
        $string = static fn(string $key): ?string => is_scalar($payload[$key] ?? null) && trim((string) $payload[$key]) !== '' ? trim((string) $payload[$key]) : null;
        $detail = $string('detail');
        $details = [];

        foreach (is_array($payload['additionalDetails'] ?? null) ? $payload['additionalDetails'] : [] as $item) {
            if (is_scalar($item)) {
                $details[] = (string) $item;
            }
        }

        foreach (is_array($payload['reasons'] ?? null) ? $payload['reasons'] : [] as $reason) {
            if (is_array($reason) && is_scalar($reason['msg'] ?? null)) {
                $details[] = (string) $reason['msg'];
            }
        }

        $code = $detail !== null && preg_match('/^(\d+)\s*:/', $detail, $match) === 1 ? $match[1] : null;
        $summary = $detail ?? $string('message') ?? $string('title') ?? ($details[0] ?? null);
        $extra = $detail !== null && $details !== [] ? ' (' . implode('; ', $details) . ')' : '';

        return new self(
            sprintf('DHL Express request failed (HTTP %d)%s%s', $httpStatus, $summary !== null ? ': ' . $summary : '.', $extra),
            $httpStatus,
            $code,
            $detail,
            $details,
            $retryAfter,
        );
    }

    public static function transport(Throwable $previous): self
    {
        return new self('Could not connect to DHL Express: ' . $previous->getMessage(), previous: $previous);
    }

    public static function malformed(string $what): self
    {
        return new self(sprintf('DHL Express returned an unexpected response: %s.', $what));
    }

    public function httpStatus(): ?int
    {
        return $this->httpStatus;
    }

    /**
     * Numeric DHL code from the beginning of the detail text, e.g. "998".
     */
    public function errorCode(): ?string
    {
        return $this->errorCode;
    }

    public function detail(): ?string
    {
        return $this->detail;
    }

    /**
     * additionalDetails of a problem document or reasons of a gateway error.
     *
     * @return list<string>
     */
    public function details(): array
    {
        return $this->details;
    }

    public function retryAfter(): ?int
    {
        return $this->retryAfter;
    }

    public function isAuthenticationError(): bool
    {
        return $this->httpStatus === 401 || $this->httpStatus === 403;
    }

    public function isRateLimited(): bool
    {
        return $this->httpStatus === 429;
    }

    public function isNotFound(): bool
    {
        return $this->httpStatus === 404;
    }

    public function isValidationError(): bool
    {
        return $this->httpStatus === 400 || $this->httpStatus === 422;
    }
}
