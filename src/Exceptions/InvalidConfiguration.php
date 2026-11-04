<?php

declare(strict_types=1);

namespace Beziworld\Geis\Exceptions;

/**
 * Raised when the package configuration is incomplete or refers to an unknown connection.
 */
final class InvalidConfiguration extends GeisException
{
    public static function missing(string $key, string $env): self
    {
        return new self(sprintf('Geis "%s" is not configured. Set %s in the environment.', $key, $env));
    }

    public static function invalid(string $key, string $reason): self
    {
        return new self(sprintf('Geis "%s" is invalid: %s', $key, $reason));
    }

    public static function unknownConnection(string $name): self
    {
        return new self(sprintf('Geis connection "%s" is not defined in config/geis.php.', $name));
    }
}
