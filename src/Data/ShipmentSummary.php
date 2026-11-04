<?php

declare(strict_types=1);

namespace Beziworld\Geis\Data;

use Beziworld\Geis\Support\Values;

/**
 * Shipment created by the customer (GET /api/Shipment): number and whether it is an order or an expedition.
 */
final readonly class ShipmentSummary
{
    /**
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public ?string $shipmentNumber,
        public bool $isOrder,
        public array $raw = [],
    ) {}

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            shipmentNumber: Values::string($data, 'ShipmentNumber'),
            isOrder: Values::bool($data, 'IsOrder'),
            raw: $data,
        );
    }
}
