<?php

declare(strict_types=1);

namespace Beziworld\Geis\Data;

use Beziworld\Geis\Support\Values;

/**
 * Shipment status visible in Track and Trace (GET /api/Status).
 */
final readonly class StatusDefinition
{
    /**
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public ?string $code,
        public ?string $description,
        public array $raw = [],
    ) {}

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            code: Values::string($data, 'Code'),
            description: Values::string($data, 'Description'),
            raw: $data,
        );
    }
}
