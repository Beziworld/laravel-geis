<?php

declare(strict_types=1);

namespace Beziworld\Geis\Data;

use Beziworld\Geis\Support\Values;

/**
 * Additional service enabled for the customer (GET /api/Customer/Service), for example COD or POJ.
 */
final readonly class AdditionalServiceInfo
{
    /**
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public ?string $code,
        public string $abbreviation,
        public ?string $description,
        public array $raw = [],
    ) {}

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            code: Values::string($data, 'Code'),
            abbreviation: Values::string($data, 'Abbreviation') ?? '',
            description: Values::string($data, 'Description'),
            raw: $data,
        );
    }
}
