<?php

declare(strict_types=1);

namespace Beziworld\Geis\Data;

use Beziworld\Geis\Support\Values;

/**
 * Range of shipment numbers assigned to the customer (POST /api/Customer/Range); both bounds are usable numbers.
 */
final readonly class NumberRange
{
    /**
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public string $low,
        public string $high,
        public array $raw = [],
    ) {}

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            low: Values::string($data, 'RangeLow') ?? '',
            high: Values::string($data, 'RangeHigh') ?? '',
            raw: $data,
        );
    }
}
