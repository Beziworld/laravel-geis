<?php

declare(strict_types=1);

namespace Beziworld\Geis\Data;

use Beziworld\Geis\Support\Values;

/**
 * Latest status of a shipment (GET /api/Shipment/Status).
 */
final readonly class ShipmentStatus
{
    /**
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public ?string $shipmentNumber,
        public ?string $code,
        public ?string $name,
        public array $raw = [],
    ) {}

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            shipmentNumber: Values::string($data, 'ShipmentNumber'),
            code: Values::string($data, 'StatusCode'),
            name: Values::string($data, 'StatusName'),
            raw: $data,
        );
    }
}
