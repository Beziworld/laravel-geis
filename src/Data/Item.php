<?php

declare(strict_types=1);

namespace Beziworld\Geis\Data;

use Beziworld\Geis\Support\Values;

/**
 * Shipment row (ExportItem): count of handling units of one packing type.
 *
 * type is a packing type code from packingTypes() (for example FP EUR
 * pallet, HP half pallet), weight is in kilograms, dimensions in metres and
 * volume in cubic metres. Sub-items are allowed for domestic shipments
 * only, up to 10 per row.
 */
final readonly class Item
{
    /**
     * @param list<SubItem> $subItems
     */
    public function __construct(
        public string $type,
        public float $weight,
        public int $count = 1,
        public ?string $description = null,
        public ?string $reference = null,
        public ?float $length = null,
        public ?float $width = null,
        public ?float $height = null,
        public ?float $volume = null,
        public ?string $partnerColliNumber = null,
        public array $subItems = [],
    ) {}

    /**
     * @return list<string>
     */
    public function problems(): array
    {
        $problems = [];

        if (preg_match('/^[A-Za-z0-9]{2,3}$/', $this->type) !== 1) {
            $problems[] = 'packing type must be a code of 2 or 3 characters';
        }

        if ($this->weight < 0.01) {
            $problems[] = 'weight must be greater than 0';
        }

        if ($this->count < 1) {
            $problems[] = 'count must be at least 1';
        }

        if ($this->description !== null && mb_strlen($this->description) > 50) {
            $problems[] = 'description is longer than 50 characters';
        }

        if ($this->reference !== null && mb_strlen($this->reference) > 50) {
            $problems[] = 'reference is longer than 50 characters';
        }

        if ($this->partnerColliNumber !== null && mb_strlen($this->partnerColliNumber) > 35) {
            $problems[] = 'partner colli number is longer than 35 characters';
        }

        if (count($this->subItems) > 10) {
            $problems[] = 'at most 10 sub-items are allowed';
        }

        return $problems;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'CountItems' => $this->count,
            'Description' => $this->description,
            'Type' => strtoupper($this->type),
            'Reference' => $this->reference,
            'Weight' => Values::number($this->weight, 2),
            'Volume' => $this->volume !== null ? Values::number($this->volume) : null,
            'Width' => $this->width !== null ? Values::number($this->width, 2) : null,
            'Length' => $this->length !== null ? Values::number($this->length, 2) : null,
            'Height' => $this->height !== null ? Values::number($this->height, 2) : null,
            'PartnerColliNumber' => $this->partnerColliNumber,
            'SubItems' => $this->subItems !== [] ? array_map(static fn(SubItem $item): array => $item->toArray(), $this->subItems) : null,
        ];
    }
}
