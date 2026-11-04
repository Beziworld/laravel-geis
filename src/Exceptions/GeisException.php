<?php

declare(strict_types=1);

namespace Beziworld\Geis\Exceptions;

use RuntimeException;
use Throwable;

/**
 * Base exception for every error raised by the Geis integration.
 *
 * errorCode() returns the ErrorCode reported by GService when there is one
 * (for example 2017 when a phone number is not in international format).
 */
class GeisException extends RuntimeException
{
    public function __construct(string $message = '', private readonly ?int $errorCode = null, ?Throwable $previous = null)
    {
        parent::__construct($message, $errorCode ?? 0, $previous);
    }

    public function errorCode(): ?int
    {
        return $this->errorCode;
    }
}
