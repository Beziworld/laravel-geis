<?php

declare(strict_types=1);

namespace Beziworld\Geis\Enums;

/**
 * Product category of a shipment: B2B delivery, HDS (home delivery service) or HDP.
 *
 * In the REST API the home delivery service is selected with this category
 * instead of the HDS additional service used by SOAP.
 */
enum ProductCategory: string
{
    case B2B = 'B2B';
    case HDS = 'HDS';
    case HDP = 'HDP';
}
