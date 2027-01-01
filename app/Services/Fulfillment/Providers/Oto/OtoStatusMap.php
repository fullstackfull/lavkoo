<?php

namespace App\Services\Fulfillment\Providers\Oto;

use App\Enums\Fulfillment\FulfillmentStatus;

/**
 * OTO's words for where a parcel is (docs.tryoto.com/api-reference, Order Statuses, read 2027-01-01), in ours. `pickupAttemted` is spelled as OTO spells it.
 *
 * `shipmentCanceled` is not a cancelled order: the order still stands at OTO and may be booked again there, so it needs somebody to look, and only
 * `canceled` ends it. A parcel on its way back to the sender is not "returned" before OTO says it came back.
 */
final class OtoStatusMap
{
    /** Ours, for a carrier that refused or never answered what it was asked. OTO has no word for it. */
    public const SHIPMENT_NOT_MADE = 'lavkoo_shipment_not_made';

    private const MAP = [
        'submitted' => ['new', 'missingdata', 'assignedtowarehouse', 'approved', 'searchingdriver'],
        'processing' => ['picked', 'packed', 'shipmentcreated', 'goingtopickup', 'arrivedpickup', 'pickupattemted', 'pickupattempted'],
        'in_transit' => ['pickedup', 'arrivedterminal', 'departedterminal', 'arrivedoriginterminal', 'arriveddestinationterminal', 'intransit', 'shipmentinprogress'],
        'out_for_delivery' => ['outfordelivery', 'arriveddestination', 'heldforpickup'],
        'delivery_postponed' => ['shipmentonhold'],
        'delivery_failed' => ['undeliveredattempt'],
        'needs_attention' => ['shipmentcanceled', 'lostordamaged', 'destroyed', 'returnprocessing', 'returnshipmentprocessing', 'rejected', self::SHIPMENT_NOT_MADE],
        'delivered' => ['delivered'],
        'returned' => ['returned', 'reversereturned', 'reverseconfirmreturn', 'confirmedreturn'],
        'cancelled' => ['canceled', 'cancelled', 'deleted'],
    ];

    /** What an order at OTO says while no carrier has it. */
    private const WITHOUT_A_SHIPMENT = ['new', 'missingdata', 'assignedtowarehouse', 'approved'];

    public static function map(string $word): ?FulfillmentStatus
    {
        foreach (self::MAP as $status => $words) {
            if (in_array(strtolower(trim($word)), $words, true)) {
                return FulfillmentStatus::from($status);
            }
        }

        return null;
    }

    public static function isWithoutAShipment(string $word): bool
    {
        return in_array(strtolower(trim($word)), self::WITHOUT_A_SHIPMENT, true);
    }
}
