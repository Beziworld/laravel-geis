<?php

declare(strict_types=1);

namespace Beziworld\Geis\Data;

use Beziworld\Geis\Support\Values;

/**
 * Service charged on a shipment with its price as a decimal string (ShipmentDetail Services).
 */
final readonly class ServicePrice
{
    /**
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public ?string $name,
        public ?string $price,
        public ?string $currency,
        public array $raw = [],
    ) {}

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            name: Values::string($data, 'Name'),
            price: Values::decimal($data, 'Price'),
            currency: Values::string($data, 'Currency'),
            raw: $data,
        );
    }
}
