<?php

declare(strict_types=1);

namespace Beziworld\Geis\Data;

use Beziworld\Geis\Support\Values;

/**
 * Row of a pickup: count and weight of handling units of one packing type.
 */
final readonly class PickupItem
{
    public function __construct(
        public string $type,
        public int $count,
        public float $weight,
        public ?string $reference = null,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'CountItems' => $this->count,
            'Weight' => Values::number($this->weight, 2),
            'Type' => strtoupper($this->type),
            'Reference' => $this->reference,
        ];
    }
}
