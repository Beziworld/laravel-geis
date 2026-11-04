<?php

declare(strict_types=1);

namespace Beziworld\Geis\Data;

use Beziworld\Geis\Support\Values;
use Carbon\CarbonImmutable;

/**
 * Pickup planned for a date (GET /api/Pickup).
 */
final readonly class PickupInfo
{
    /**
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public bool $isOrder,
        public ?CarbonImmutable $date,
        public ?string $name,
        public ?string $street,
        public ?string $city,
        public ?string $zipCode,
        public ?string $country,
        public ?string $state,
        public array $raw = [],
    ) {}

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            isOrder: Values::bool($data, 'IsOrder'),
            date: Values::parseDate($data['Date'] ?? null),
            name: Values::string($data, 'Name'),
            street: Values::string($data, 'Street'),
            city: Values::string($data, 'City'),
            zipCode: Values::string($data, 'ZipCode'),
            country: Values::string($data, 'CountryCode'),
            state: Values::string($data, 'State'),
            raw: $data,
        );
    }
}
