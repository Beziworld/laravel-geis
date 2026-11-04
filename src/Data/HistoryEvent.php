<?php

declare(strict_types=1);

namespace Beziworld\Geis\Data;

use Beziworld\Geis\Support\Values;
use Carbon\CarbonImmutable;

/**
 * Track and Trace event of a shipment or of a single colli (handling unit).
 */
final readonly class HistoryEvent
{
    /**
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public ?CarbonImmutable $occurredAt,
        public ?string $code,
        public ?string $name,
        public ?string $depot,
        public ?string $description,
        public ?string $colliNumber,
        public array $raw = [],
    ) {}

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            occurredAt: Values::parseDate($data['StatusDate'] ?? null),
            code: Values::string($data, 'StatusCode'),
            name: Values::string($data, 'StatusName'),
            depot: Values::string($data, 'DepName'),
            description: Values::string($data, 'Description'),
            colliNumber: Values::string($data, 'ColliNumber'),
            raw: $data,
        );
    }
}
