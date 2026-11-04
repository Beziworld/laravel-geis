<?php

declare(strict_types=1);

namespace Beziworld\Geis;

use Beziworld\Geis\Data\Address;
use Beziworld\Geis\Data\Contact;
use Beziworld\Geis\Data\CreatedShipment;
use Beziworld\Geis\Data\Item;
use Beziworld\Geis\Data\ServiceOption;
use Beziworld\Geis\Data\Shipment;
use Beziworld\Geis\Data\SubItem;
use Beziworld\Geis\Enums\ProductCategory;
use Beziworld\Geis\Enums\ShipmentKind;
use Beziworld\Geis\Exceptions\InvalidShipment;
use DateTimeInterface;

/**
 * Fluent builder of an expedition or an order.
 *
 * Obtained from GeisClient::expedition() or GeisClient::order(). For an
 * order the configured sender is the default collection address; for an
 * expedition the sender is the customer account, and from() only sets the
 * cover address shown to the recipient.
 */
final class ShipmentBuilder
{
    private ?Address $to = null;

    private ?Contact $toContact = null;

    private ?DateTimeInterface $pickupDate = null;

    /** @var list<Item> */
    private array $items = [];

    /** @var array<string, ServiceOption> */
    private array $services = [];

    private ?ProductCategory $category = null;

    private ?string $reference = null;

    private ?string $partnerNumber = null;

    private ?string $burstId = null;

    private ?string $note = null;

    private ?string $driverNote = null;

    private bool $exWorks = false;

    private bool $personalPickup = false;

    private ?string $shipmentNumber = null;

    private ?float $weight = null;

    private ?float $volume = null;

    public function __construct(
        private readonly ShipmentKind $kind,
        private readonly ?GeisClient $client = null,
        private ?Address $from = null,
        private ?Contact $fromContact = null,
    ) {}

    public function to(Address $address, ?Contact $contact = null): self
    {
        $this->to = $address;
        $this->toContact = $contact ?? $this->toContact;

        return $this;
    }

    /**
     * Collection address of an order, or the cover address of an expedition.
     */
    public function from(Address $address, ?Contact $contact = null): self
    {
        $this->from = $address;
        $this->fromContact = $contact ?? $this->fromContact;

        return $this;
    }

    public function recipientContact(Contact $contact): self
    {
        $this->toContact = $contact;

        return $this;
    }

    public function senderContact(Contact $contact): self
    {
        $this->fromContact = $contact;

        return $this;
    }

    public function pickupDate(DateTimeInterface $date): self
    {
        $this->pickupDate = $date;

        return $this;
    }

    public function item(Item ...$items): self
    {
        foreach ($items as $item) {
            $this->items[] = $item;
        }

        return $this;
    }

    /**
     * Adds a row of handling units; type is a packing type code such as FP (EUR pallet) or HP (half pallet).
     *
     * @param list<SubItem> $subItems
     */
    public function units(string $type, float $weight, int $count = 1, ?string $description = null, ?string $reference = null, ?float $length = null, ?float $width = null, ?float $height = null, array $subItems = []): self
    {
        return $this->item(new Item($type, $weight, $count, $description, $reference, $length, $width, $height, subItems: $subItems));
    }

    public function service(ServiceOption ...$services): self
    {
        foreach ($services as $service) {
            $this->services[strtoupper($service->code)] = $service;
        }

        return $this;
    }

    public function cashOnDelivery(string|int|float $amount, string $currency, ?string $variableSymbol = null, ?string $iban = null): self
    {
        return $this->service(ServiceOption::cashOnDelivery($amount, $currency, $variableSymbol, $iban));
    }

    public function insurance(string|int|float $value, string $currency): self
    {
        return $this->service(ServiceOption::insurance($value, $currency));
    }

    public function sms(string $phone): self
    {
        return $this->service(ServiceOption::sms($phone));
    }

    public function phoneNotification(string $phone): self
    {
        return $this->service(ServiceOption::phoneNotification($phone));
    }

    public function category(ProductCategory $category): self
    {
        $this->category = $category;

        return $this;
    }

    /**
     * Home delivery (product category HDS).
     */
    public function homeDelivery(): self
    {
        return $this->category(ProductCategory::HDS);
    }

    public function reference(string $reference): self
    {
        $this->reference = $reference;

        return $this;
    }

    /**
     * External shipment number from the customer system.
     */
    public function partnerNumber(string $number): self
    {
        $this->partnerNumber = $number;

        return $this;
    }

    public function burstId(string $burstId): self
    {
        $this->burstId = $burstId;

        return $this;
    }

    public function note(string $note): self
    {
        $this->note = $note;

        return $this;
    }

    public function driverNote(string $note): self
    {
        $this->driverNote = $note;

        return $this;
    }

    public function exWorks(bool $exWorks = true): self
    {
        $this->exWorks = $exWorks;

        return $this;
    }

    /**
     * Collection by the recipient at the depot (expedition only).
     */
    public function personalPickup(bool $personalPickup = true): self
    {
        $this->personalPickup = $personalPickup;

        return $this;
    }

    /**
     * Own 13-character shipment number from an assigned range (expedition only); assigned by Geis when omitted.
     */
    public function shipmentNumber(string $number): self
    {
        $this->shipmentNumber = $number;

        return $this;
    }

    /**
     * Total weight in kilograms and volume in cubic metres (order only).
     */
    public function totals(?float $weight, ?float $volume = null): self
    {
        $this->weight = $weight;
        $this->volume = $volume;

        return $this;
    }

    /**
     * @throws InvalidShipment When the recipient or the pickup date is missing or a schema rule is broken.
     */
    public function build(): Shipment
    {
        if ($this->kind === ShipmentKind::Order && ($this->shipmentNumber !== null || $this->personalPickup)) {
            throw InvalidShipment::because('own shipment numbers and personal pickup apply to expeditions only.');
        }

        if ($this->kind === ShipmentKind::Expedition && ($this->weight !== null || $this->volume !== null)) {
            throw InvalidShipment::because('totals apply to orders only; set the weight on each item.');
        }

        $shipment = new Shipment(
            kind: $this->kind,
            deliveryAddress: $this->to ?? throw InvalidShipment::because('the recipient is not set; call to().'),
            pickupDate: $this->pickupDate ?? throw InvalidShipment::because('the pickup date is not set; call pickupDate().'),
            items: $this->items,
            deliveryContact: $this->toContact,
            senderAddress: $this->from,
            senderContact: $this->fromContact,
            services: array_values($this->services),
            category: $this->category,
            reference: $this->reference,
            partnerNumber: $this->partnerNumber,
            burstId: $this->burstId,
            note: $this->note,
            driverNote: $this->driverNote,
            exWorks: $this->exWorks,
            personalPickup: $this->personalPickup,
            shipmentNumber: $this->shipmentNumber,
            weight: $this->weight,
            volume: $this->volume,
        );

        $shipment->validate();

        return $shipment;
    }

    /**
     * Builds and creates the shipment.
     *
     * @throws \LogicException When the builder was created without a client.
     */
    public function send(): CreatedShipment
    {
        if ($this->client === null) {
            throw new \LogicException('This builder has no client; pass the built shipment to GeisClient::create().');
        }

        return $this->client->create($this->build());
    }
}
