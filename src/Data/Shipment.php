<?php

declare(strict_types=1);

namespace Beziworld\Geis\Data;

use Beziworld\Geis\Enums\ProductCategory;
use Beziworld\Geis\Enums\ShipmentKind;
use Beziworld\Geis\Exceptions\InvalidShipment;
use Beziworld\Geis\Support\Values;
use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * Expedition (ExportRequest) or order (OrderRequest), usually produced by ShipmentBuilder.
 *
 * For an expedition the sender is the customer account; senderAddress is
 * then sent as CoverAddress (the sender shown to the recipient). For an
 * order senderAddress is the place of collection and is required.
 */
final readonly class Shipment
{
    public CarbonImmutable $pickupDate;

    /**
     * @param list<Item> $items
     * @param list<ServiceOption> $services
     */
    public function __construct(
        public ShipmentKind $kind,
        public Address $deliveryAddress,
        DateTimeInterface $pickupDate,
        public array $items,
        public ?Contact $deliveryContact = null,
        public ?Address $senderAddress = null,
        public ?Contact $senderContact = null,
        public array $services = [],
        public ?ProductCategory $category = null,
        public ?string $reference = null,
        public ?string $partnerNumber = null,
        public ?string $burstId = null,
        public ?string $note = null,
        public ?string $driverNote = null,
        public bool $exWorks = false,
        public bool $personalPickup = false,
        public ?string $shipmentNumber = null,
        public ?float $weight = null,
        public ?float $volume = null,
    ) {
        $this->pickupDate = CarbonImmutable::instance($pickupDate)->setTimezone(Values::TIMEZONE)->startOfDay();
    }

    /**
     * @throws InvalidShipment When the shipment breaks a rule of the OpenAPI schema.
     */
    public function validate(): void
    {
        $problems = array_map(static fn(string $problem): string => 'delivery ' . $problem, $this->deliveryAddress->problems());

        if ($this->kind === ShipmentKind::Order && $this->senderAddress === null) {
            $problems[] = 'an order requires the sender (collection) address';
        }

        foreach ($this->senderAddress?->problems() ?? [] as $problem) {
            $problems[] = 'sender ' . $problem;
        }

        foreach ([$this->deliveryContact, $this->senderContact] as $contact) {
            foreach ($contact?->problems() ?? [] as $problem) {
                $problems[] = $problem;
            }
        }

        if ($this->items === []) {
            $problems[] = 'at least one item is required';
        }

        foreach ($this->items as $index => $item) {
            foreach ($item->problems() as $problem) {
                $problems[] = sprintf('item #%d: %s', $index + 1, $problem);
            }
        }

        $codes = array_map(static fn(ServiceOption $service): string => strtoupper($service->code), $this->services);

        if (count($codes) !== count(array_unique($codes))) {
            $problems[] = 'an additional service is listed more than once';
        }

        foreach (['reference' => [$this->reference, 30], 'note' => [$this->note, 50], 'driver note' => [$this->driverNote, 50], 'partner number' => [$this->partnerNumber, 100], 'burst id' => [$this->burstId, 50]] as $field => [$value, $limit]) {
            if ($value !== null && mb_strlen($value) > $limit) {
                $problems[] = sprintf('%s is longer than %d characters', $field, $limit);
            }
        }

        if ($this->shipmentNumber !== null && preg_match('/^[A-Za-z0-9]{13}$/', $this->shipmentNumber) !== 1) {
            $problems[] = 'the shipment number must have exactly 13 letters or digits';
        }

        if ($problems !== []) {
            throw InvalidShipment::because(implode('; ', $problems) . '.');
        }
    }

    /**
     * JSON body of POST /api/Shipment/Export or POST /api/Shipment/Order.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $common = [
            'PickUpDate' => Values::day($this->pickupDate),
            'PartnerNumber' => $this->partnerNumber,
            'BurstId' => $this->burstId,
            'ExportServices' => $this->services !== [] ? array_map(static fn(ServiceOption $service): array => $service->toArray(), $this->services) : null,
            'DeliveryAddress' => $this->deliveryAddress->toArray(),
            'DeliveryContact' => $this->deliveryContact?->toArray(),
            'ExportItems' => array_map(static fn(Item $item): array => $item->toArray(), $this->items),
            'Reference' => $this->reference,
            'Note' => $this->note,
            'NoteDriver' => $this->driverNote,
            'SenderContact' => $this->senderContact?->toArray(),
            'ProductCategory' => $this->category?->value,
            'ExWorks' => $this->exWorks,
        ];

        if ($this->kind === ShipmentKind::Expedition) {
            return [
                'ShipmentNumber' => $this->shipmentNumber,
                'CoverAddress' => $this->senderAddress?->toArray(),
            ] + $common + ['PersonalPickUp' => $this->personalPickup];
        }

        return [
            'Volume' => $this->volume !== null ? Values::number($this->volume) : null,
            'SenderAddress' => $this->senderAddress?->toArray(),
            'Weight' => $this->weight !== null ? Values::number($this->weight, 2) : null,
        ] + $common;
    }
}
