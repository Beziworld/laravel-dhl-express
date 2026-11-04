<?php

declare(strict_types=1);

namespace Beziworld\DhlExpress\Exceptions;

/**
 * Raised when the package configuration or a request built by the application is incomplete.
 */
final class InvalidConfiguration extends DhlExpressException
{
    public static function missing(string $key, string $env): self
    {
        return new self(sprintf('DHL Express %s is not configured. Set %s in the environment.', $key, $env));
    }

    public static function unknownConnection(string $name): self
    {
        return new self(sprintf('DHL Express connection "%s" is not defined in config/dhl-express.php.', $name));
    }

    public static function invalid(string $message): self
    {
        return new self($message);
    }
}
