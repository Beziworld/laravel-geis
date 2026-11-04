<?php

declare(strict_types=1);

namespace Beziworld\Geis\Data;

use Beziworld\Geis\Exceptions\InvalidShipment;
use Beziworld\Geis\Support\Values;
use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * Pickup of expedition shipments (POST /api/Pickup).
 *
 * A pickup for the current day can be created until 10:00; later the date
 * must be the next business day. Up to 99 items per pickup.
 */
final readonly class PickupRequest
{
    public CarbonImmutable $date;

    /**
     * @param list<PickupItem> $items
     */
    public function __construct(
        DateTimeInterface $date,
        public Contact $contact,
        public int $count,
        public ?float $totalWeight = null,
        public ?string $note = null,
        public array $items = [],
    ) {
        $this->date = CarbonImmutable::instance($date)->setTimezone(Values::TIMEZONE);
    }

    /**
     * @throws InvalidShipment When the pickup breaks a rule of the OpenAPI schema.
     */
    public function validate(): void
    {
        $problems = $this->contact->problems();

        if ($this->contact->isEmpty()) {
            $problems[] = 'a contact is required';
        }

        if ($this->count < 1 || $this->count > 99) {
            $problems[] = 'the item count must be between 1 and 99';
        }

        if ($this->note !== null && mb_strlen($this->note) > 50) {
            $problems[] = 'the note is longer than 50 characters';
        }

        if ($problems !== []) {
            throw InvalidShipment::because(implode('; ', $problems) . '.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'PickupDate' => Values::dateTime($this->date),
            'Contact' => $this->contact->toArray(),
            'TotalWeight' => $this->totalWeight !== null ? Values::number($this->totalWeight, 2) : null,
            'CountItems' => $this->count,
            'Note' => $this->note,
            'PickUpItems' => $this->items !== [] ? array_map(static fn(PickupItem $item): array => $item->toArray(), $this->items) : null,
        ];
    }
}
