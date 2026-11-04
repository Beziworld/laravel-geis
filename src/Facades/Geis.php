<?php

declare(strict_types=1);

namespace Beziworld\Geis\Facades;

use Beziworld\Geis\GeisManager;
use Illuminate\Support\Facades\Facade;

/**
 * @method static \Beziworld\Geis\GeisClient connection(?string $name = null)
 * @method static \Beziworld\Geis\GeisClient using(\Beziworld\Geis\GeisConfig|array<string, mixed> $config)
 * @method static string getDefaultConnection()
 * @method static list<string> connectionNames()
 * @method static void purge(?string $name = null)
 * @method static \Beziworld\Geis\GeisConfig config()
 * @method static \Beziworld\Geis\ShipmentBuilder expedition()
 * @method static \Beziworld\Geis\ShipmentBuilder order()
 * @method static \Beziworld\Geis\Data\CreatedShipment create(\Beziworld\Geis\Data\Shipment|\Beziworld\Geis\ShipmentBuilder $shipment)
 * @method static list<\Beziworld\Geis\Data\Document> labels(string|list<string> $shipmentNumbers, ?\Beziworld\Geis\Enums\LabelFormat $format = null, ?int $position = null, ?int $resolution = null)
 * @method static \Beziworld\Geis\Data\Document pickupList(?\DateTimeInterface $date = null, list<string> $shipmentNumbers = [])
 * @method static list<\Beziworld\Geis\Data\DeletionResult> delete(string|list<string> $shipmentNumbers)
 * @method static list<\Beziworld\Geis\Data\ShipmentStatus> statuses(string|list<string> $shipmentNumbers)
 * @method static \Beziworld\Geis\Data\ShipmentStatus|null status(string $shipmentNumber)
 * @method static \Beziworld\Geis\Data\ShipmentDetail track(string $shipmentNumber)
 * @method static \Beziworld\Geis\Data\ShipmentDetail trackBy(?string $partnerNumber = null, ?string $reference = null)
 * @method static list<\Beziworld\Geis\Data\ShipmentSummary> shipments(?string $burstId = null, ?\DateTimeInterface $created = null, ?\DateTimeInterface $pickupDate = null)
 * @method static void createPickup(\Beziworld\Geis\Data\PickupRequest $pickup)
 * @method static list<\Beziworld\Geis\Data\PickupInfo> pickups(\DateTimeInterface $date, ?bool $isOrder = null)
 * @method static list<\Beziworld\Geis\Data\AdditionalServiceInfo> services(string $deliveryCountry = 'PL', \Beziworld\Geis\Enums\ShipmentKind $kind = \Beziworld\Geis\Enums\ShipmentKind::Expedition)
 * @method static list<\Beziworld\Geis\Data\PackingType> packingTypes()
 * @method static list<\Beziworld\Geis\Data\StatusDefinition> statusDefinitions()
 * @method static list<string> currencies()
 * @method static \Beziworld\Geis\Data\DeliveryRouting deliveryRouting(string $zipCodeIn, string $countryIn = 'PL', ?string $zipCodeOut = null, ?string $countryOut = null)
 * @method static list<\Beziworld\Geis\Data\RouteEntry> routeTable(\DateTimeInterface $date)
 * @method static \Beziworld\Geis\Data\NumberRange assignRange()
 * @method static list<\Beziworld\Geis\Data\RangeDetail> ranges()
 * @method static bool isHealthy()
 * @method static array<array-key, mixed> request(string $method, string $path, array<string, scalar|list<scalar>|null> $query = [], array<array-key, mixed>|null $body = null, bool $read = false)
 *
 * @see GeisManager
 * @see \Beziworld\Geis\GeisClient
 */
final class Geis extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return GeisManager::class;
    }
}
