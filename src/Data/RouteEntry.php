<?php

declare(strict_types=1);

namespace Beziworld\Geis\Data;

use Beziworld\Geis\Support\Values;
use Carbon\CarbonImmutable;

/**
 * Row of the routing table (GET /api/Routing/Table): depot and route for a zip code range.
 */
final readonly class RouteEntry
{
    /**
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public ?string $country,
        public ?string $depot,
        public ?string $route,
        public ?string $zipCodeFrom,
        public ?string $zipCodeTo,
        public ?CarbonImmutable $validDate,
        public array $raw = [],
    ) {}

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            country: Values::string($data, 'Country'),
            depot: Values::string($data, 'Depot'),
            route: Values::string($data, 'Route'),
            zipCodeFrom: Values::string((is_array($data['ZipCodes'] ?? null) ? $data['ZipCodes'] : []), 'ZipCodeFrom'),
            zipCodeTo: Values::string((is_array($data['ZipCodes'] ?? null) ? $data['ZipCodes'] : []), 'ZipCodeTo'),
            validDate: Values::parseDate($data['ValidDate'] ?? null),
            raw: $data,
        );
    }
}
