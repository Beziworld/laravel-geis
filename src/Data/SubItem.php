<?php

declare(strict_types=1);

namespace Beziworld\Geis\Data;

/**
 * Sub-item of a row, for example a returnable pallet; number is required for returnable non-exchangeable sub-items and must be unique in the shipment.
 */
final readonly class SubItem
{
    public function __construct(
        public string $type,
        public ?string $number = null,
    ) {}

    /**
     * @return array<string, string|null>
     */
    public function toArray(): array
    {
        return ['Type' => strtoupper($this->type), 'Number' => $this->number];
    }
}
