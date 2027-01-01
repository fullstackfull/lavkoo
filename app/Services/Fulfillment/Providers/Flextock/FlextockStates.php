<?php

namespace App\Services\Fulfillment\Providers\Flextock;

use App\Enums\Fulfillment\FulfillmentStatus;

/** The states of Flextock (help.flextock.com, "Order statuses", read 2027-01-01), kept in the shipment as "state / state below it". */
final class FlextockStates
{
    public static function wordOf(?string $status, ?string $below): ?string
    {
        return $status === null ? null : $status . ($below === null ? '' : ' / ' . $below);
    }

    public static function of(string $word): ?FulfillmentStatus
    {
        [$status, $below] = array_pad(array_map(trim(...), explode(' / ', mb_strtolower($word), 2)), 2, '');

        return match ($status) {
            'on hold', 'pending', 'ready' => FulfillmentStatus::Submitted,
            'processing', 'fulfilled', 'pick up' => FulfillmentStatus::Processing,
            'picked by driver', 'received at fc' => FulfillmentStatus::InTransit,
            'in transit' => match ($below) {
                'out for delivery' => FulfillmentStatus::OutForDelivery,
                'failed attempt' => FulfillmentStatus::DeliveryFailed,
                'lost', 'damaged' => FulfillmentStatus::NeedsAttention,
                default => FulfillmentStatus::InTransit,
            },
            'returning', 'lost' => FulfillmentStatus::NeedsAttention,
            'delivered' => FulfillmentStatus::Delivered,
            'partially delivered' => FulfillmentStatus::PartiallyDelivered,
            'returned to origin' => FulfillmentStatus::Returned,
            'canceled', 'cancelled' => FulfillmentStatus::Cancelled,
            default => null,
        };
    }
}
