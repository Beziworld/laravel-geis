<?php

declare(strict_types=1);

namespace Beziworld\Geis\Exceptions;

/**
 * Raised before any request is sent when a shipment or pickup breaks a rule of the OpenAPI schema or the manual.
 */
final class InvalidShipment extends GeisException
{
    public static function because(string $reason): self
    {
        return new self('Invalid Geis shipment: ' . $reason);
    }
}
