<?php

namespace App\Enums\Fulfillment;

/**
 * What a company may be chosen to do. One company may hold several of them and each is chosen by itself: that a company delivers parcels does not make it a
 * source of goods, and that it tells where a parcel is does not make it the one that carries it.
 */
enum CarrierRole: string
{
    /** Sells us the goods and sends them from where they lie at the supplier. */
    case Supply = 'supply';
    case Storage = 'storage';
    case Receiving = 'receiving';
    case Counting = 'counting';
    case Reserving = 'reserving';
    case Packing = 'packing';
    case DeliveryInside = 'delivery_inside';
    case DeliveryAbroad = 'delivery_abroad';
    /** Fetches parcels from the shop. */
    case Pickup = 'pickup';
    case Tracking = 'tracking';
    case Printing = 'printing';
    case Returning = 'returning';
    case Exchanging = 'exchanging';
    case CashAtTheDoor = 'cash_at_the_door';
    case ReadingStatements = 'reading_statements';

    /** The role a parcel needs on its way from one country to another. */
    public static function ofDelivery(string $from, string $to): self
    {
        return $from === $to ? self::DeliveryInside : self::DeliveryAbroad;
    }

    public function labelKey(): string
    {
        return 'carrier_role_' . $this->value;
    }
}
