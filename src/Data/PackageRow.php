<?php

declare(strict_types=1);

namespace Beziworld\Geis\Data;

use Beziworld\Geis\Support\Values;

/**
 * Row of a shipment as registered by Geis (ShipmentDetail Rows); weight as a decimal string in kilograms.
 */
final readonly class PackageRow
{
    /**
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public int $count,
        public ?string $packingType,
        public ?string $description,
        public ?string $weight,
        public ?string $reference,
        public ?string $volume,
        public ?string $partnerColliNumber,
        public array $raw = [],
    ) {}

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            count: Values::int($data, 'CountItems') ?? 0,
            packingType: Values::string($data, 'PackingType'),
            description: Values::string($data, 'Description'),
            weight: Values::decimal($data, 'Weight'),
            reference: Values::string($data, 'Reference'),
            volume: Values::decimal($data, 'Volume', 3),
            partnerColliNumber: Values::string($data, 'PartnerColliNumber'),
            raw: $data,
        );
    }
}
