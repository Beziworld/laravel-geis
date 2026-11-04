<?php

declare(strict_types=1);

namespace Beziworld\Geis\Exceptions;

/**
 * Raised when the call limit of a method is exceeded (HTTP 429, error 2064).
 *
 * GService counts calls per customer and method; according to the manual
 * the limit is restored within one hour. retryAfter() returns the number of
 * seconds from the Retry-After header when the service sends one.
 */
final class RateLimited extends ApiException
{
    private ?int $retryAfter = null;

    public function withRetryAfter(?int $seconds): self
    {
        $this->retryAfter = $seconds;

        return $this;
    }

    public function retryAfter(): ?int
    {
        return $this->retryAfter;
    }
}
