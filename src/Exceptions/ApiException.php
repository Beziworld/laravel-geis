<?php

declare(strict_types=1);

namespace Beziworld\Geis\Exceptions;

/**
 * Raised when GService answers with an error status.
 *
 * The body of an error is {ErrorCode, Message}; errorCode() returns the
 * code (for example 2000 missing parameter, 2003 no data, 2015 pickup
 * cut-off passed, 2096 duplicate shipment number, 9999 unexpected error)
 * and httpStatus() the HTTP status (400, 404, 409, 415 or 5xx).
 */
class ApiException extends GeisException
{
    /**
     * @param array<array-key, mixed> $body
     */
    final public function __construct(
        string $message,
        private readonly string $operation,
        ?int $errorCode = null,
        private readonly ?string $apiMessage = null,
        private readonly ?int $httpStatus = null,
        private readonly array $body = [],
    ) {
        parent::__construct($message, $errorCode);
    }

    /**
     * @param array<array-key, mixed> $body
     */
    public static function fromResponse(string $operation, int $status, array $body): static
    {
        $code = is_numeric($body['ErrorCode'] ?? null) ? (int) $body['ErrorCode'] : null;
        $message = is_string($body['Message'] ?? null) && $body['Message'] !== '' ? $body['Message'] : null;

        return new static(
            sprintf('Geis %s failed (HTTP %d%s): %s', $operation, $status, $code !== null ? ', code ' . $code : '', $message ?? 'no error message'),
            $operation,
            $code,
            $message,
            $status,
            $body,
        );
    }

    public function operation(): string
    {
        return $this->operation;
    }

    public function apiMessage(): ?string
    {
        return $this->apiMessage;
    }

    public function httpStatus(): ?int
    {
        return $this->httpStatus;
    }

    /**
     * @return array<array-key, mixed>
     */
    public function body(): array
    {
        return $this->body;
    }
}
