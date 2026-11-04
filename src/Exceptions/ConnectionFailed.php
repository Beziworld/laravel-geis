<?php

declare(strict_types=1);

namespace Beziworld\Geis\Exceptions;

use Throwable;

/**
 * Raised when GService cannot be reached (DNS, TLS, timeout).
 *
 * Shipments, orders, pickups, number ranges and deletions are never retried
 * automatically: after a timeout list the shipments of the day with
 * shipments() before sending the data again.
 */
final class ConnectionFailed extends GeisException
{
    public function __construct(string $message, private readonly string $operation, ?Throwable $previous = null)
    {
        parent::__construct($message, null, $previous);
    }

    public static function during(string $operation, Throwable $previous): self
    {
        return new self(sprintf('Could not connect to Geis GService (%s): %s', $operation, $previous->getMessage()), $operation, $previous);
    }

    public function operation(): string
    {
        return $this->operation;
    }
}
