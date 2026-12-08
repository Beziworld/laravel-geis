<?php

declare(strict_types=1);

namespace Beziworld\Geis\Events;

use Beziworld\Geis\Data\ShipmentStatus;

/**
 * Dispatched by the tracking poller when the status of a shipment differs from the last one seen.
 *
 * Status values are GService status codes (see GeisClient::statusDefinitions()).
 * $previousStatus is null when the shipment is seen for the first time.
 */
final readonly class ShipmentStatusChanged
{
    public function __construct(
        public string $trackingNumber,
        public ShipmentStatus $event,
        public ?string $previousStatus,
        public string $status,
        public string $connection = 'default',
    ) {}
}
