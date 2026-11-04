<?php

declare(strict_types=1);

namespace Beziworld\Geis\Enums;

/**
 * Expedition (export): goods sent from the customer, created via POST /api/Shipment/Export; a pickup must exist for the day.
 * Order: goods collected from a third party, created via POST /api/Shipment/Order, at the earliest for the next business day.
 */
enum ShipmentKind: string
{
    case Expedition = 'Expedition';
    case Order = 'Order';
}
