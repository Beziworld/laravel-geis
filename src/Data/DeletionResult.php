<?php

declare(strict_types=1);

namespace Beziworld\Geis\Data;

use Beziworld\Geis\Support\Values;

/**
 * Outcome of deleting one shipment (DELETE /api/Shipment).
 */
final readonly class DeletionResult
{
    /**
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public ?string $shipmentNumber,
        public bool $deleted,
        public ?string $errorMessage,
        public array $raw = [],
    ) {}

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            shipmentNumber: Values::string($data, 'ShipmentNumber'),
            deleted: Values::bool($data, 'IsStorno'),
            errorMessage: Values::string($data, 'ErrorMessage'),
            raw: $data,
        );
    }
}
