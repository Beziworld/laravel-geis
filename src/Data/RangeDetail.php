<?php

declare(strict_types=1);

namespace Beziworld\Geis\Data;

use Beziworld\Geis\Support\Values;

/**
 * Usage of an assigned number range (GET /api/Customer/Range).
 */
final readonly class RangeDetail
{
    /**
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public ?string $low,
        public ?string $high,
        public ?int $remaining,
        public ?string $lastUsed,
        public array $raw = [],
    ) {}

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            low: Values::string($data, 'RangeLow'),
            high: Values::string($data, 'RangeHigh'),
            remaining: Values::int($data, 'RemainingNumbers'),
            lastUsed: Values::string($data, 'LastUsedNumber'),
            raw: $data,
        );
    }
}
