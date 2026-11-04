<?php

declare(strict_types=1);

namespace Beziworld\Geis\Data;

use Beziworld\Geis\Support\Values;

/**
 * Delivery depot and route for a recipient zip code (GET /api/Routing/Delivery), printed on self-made labels.
 */
final readonly class DeliveryRouting
{
    /**
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public ?string $route,
        public ?string $depot,
        public array $raw = [],
    ) {}

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            route: Values::string($data, 'DeliveryRoute'),
            depot: Values::string($data, 'DepCode'),
            raw: $data,
        );
    }
}
