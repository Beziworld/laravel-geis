<?php

declare(strict_types=1);

namespace Beziworld\Geis\Data;

use Beziworld\Geis\Support\Values;

/**
 * Packing type (handling unit) allowed for the customer (GET /api/PackingType), for example FP EUR pallet.
 */
final readonly class PackingType
{
    /**
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public string $code,
        public ?string $description,
        public bool $returnable,
        public array $raw = [],
    ) {}

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            code: Values::string($data, 'Code') ?? '',
            description: Values::string($data, 'Description'),
            returnable: Values::bool($data, 'Returnable'),
            raw: $data,
        );
    }
}
