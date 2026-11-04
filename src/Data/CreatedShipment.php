<?php

declare(strict_types=1);

namespace Beziworld\Geis\Data;

use Beziworld\Geis\Support\Values;

/**
 * Result of creating an expedition or an order: the shipment number (PackNumber) and the batch identifier.
 */
final readonly class CreatedShipment
{
    /**
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public string $packNumber,
        public ?string $burstId,
        public array $raw = [],
    ) {}

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            packNumber: Values::string($data, 'PackNumber') ?? '',
            burstId: Values::string($data, 'BurstId'),
            raw: $data,
        );
    }
}
