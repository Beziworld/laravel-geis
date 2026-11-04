<?php

declare(strict_types=1);

namespace Beziworld\Geis\Data;

use Beziworld\Geis\Support\Values;
use Carbon\CarbonImmutable;

/**
 * Complete Track and Trace record of a shipment (GET /api/Shipment/Detail).
 *
 * history lists the shipment level events, colliHistory the events of
 * individual handling units; both are sorted chronologically. deliveryDate
 * and deliveryPerson come from DelivDate and DelivPerson; the manual does not
 * state whether DelivDate is the planned or the actual delivery date.
 */
final readonly class ShipmentDetail
{
    /**
     * @param list<HistoryEvent> $history
     * @param list<HistoryEvent> $colliHistory
     * @param list<ServicePrice> $services
     * @param list<PackageRow> $rows
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public ?string $shipmentNumber,
        public ?string $customerNumber,
        public ?string $weight,
        public ?string $volume,
        public ?string $codValue,
        public ?string $codVariableSymbol,
        public ?CarbonImmutable $deliveryDate,
        public ?string $deliveryPerson,
        public ?CarbonImmutable $borderDate,
        public ?Address $recipient,
        public ?Address $sender,
        public array $history,
        public array $colliHistory,
        public array $services,
        public array $rows,
        public array $raw = [],
    ) {}

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $events = static function (string $key) use ($data): array {
            $list = array_map(HistoryEvent::fromArray(...), Values::list($data, $key));
            usort($list, static fn(HistoryEvent $a, HistoryEvent $b): int => ($a->occurredAt?->getTimestamp() ?? 0) <=> ($b->occurredAt?->getTimestamp() ?? 0));

            return $list;
        };

        return new self(
            shipmentNumber: Values::string($data, 'ShipmentNumber'),
            customerNumber: Values::string($data, 'ShipmentNumberCust'),
            weight: Values::decimal($data, 'Weight'),
            volume: Values::string($data, 'Volume'),
            codValue: Values::string($data, 'CodValue'),
            codVariableSymbol: Values::string($data, 'CodVarCode'),
            deliveryDate: Values::parseDate($data['DelivDate'] ?? null),
            deliveryPerson: Values::string($data, 'DelivPerson'),
            borderDate: Values::parseDate($data['BorderDate'] ?? null),
            recipient: is_array($data['RecAddress'] ?? null) ? Address::fromArray($data['RecAddress']) : null,
            sender: is_array($data['SendAddress'] ?? null) ? Address::fromArray($data['SendAddress']) : null,
            history: $events('History'),
            colliHistory: $events('ColliHistory'),
            services: array_map(ServicePrice::fromArray(...), Values::list($data, 'Services')),
            rows: array_map(PackageRow::fromArray(...), Values::list($data, 'Rows')),
            raw: $data,
        );
    }

    /**
     * Most recent shipment level event.
     */
    public function latest(): ?HistoryEvent
    {
        return $this->history !== [] ? $this->history[count($this->history) - 1] : null;
    }

    /**
     * Events of one handling unit.
     *
     * @return list<HistoryEvent>
     */
    public function colli(string $colliNumber): array
    {
        return array_values(array_filter($this->colliHistory, static fn(HistoryEvent $event): bool => $event->colliNumber === $colliNumber));
    }
}
