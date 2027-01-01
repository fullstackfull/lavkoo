<?php

namespace App\Services\Fulfillment\Providers\Bosta;

use App\Enums\Fulfillment\FulfillmentStatus;
use App\Enums\Fulfillment\StepOfAParcel;
use App\Services\Fulfillment\Providers\Entrusted\CompanyAnswer;

/**
 * The states of Bosta. A state is a number whose meaning depends on the kind of delivery, so both are kept in the word of the shipment: "47 Exception [SEND]".
 * Shipping: docs.bosta.co, "Get delivery status via webhook" and "API status"; fulfilment: docs-fulfillment.bosta.co, "Order statuses". Read 2027-01-01.
 */
final class BostaStates
{
    private const ON_ITS_WAY_BACK = 'RTO';
    private const CAME_BACK = [46, 60];
    private const NEEDS_SOMEBODY = [100, 101, 103];

    /** @param array<string, mixed> $row */
    public static function wordOf(array $row): ?string
    {
        $state = $row['state'] ?? null;
        $code = CompanyAnswer::word(is_array($state) ? ($state['code'] ?? null) : $state);
        if ($code === null) {
            return null;
        }
        $type = $row['type'] ?? null;
        $kind = CompanyAnswer::word(is_array($type) ? ($type['value'] ?? $type['code'] ?? null) : $type);

        return trim($code . ' ' . (is_array($state) ? CompanyAnswer::word($state['value'] ?? null) : '')) . ($kind === null ? '' : ' [' . $kind . ']');
    }

    public static function ofADelivery(string $word): ?FulfillmentStatus
    {
        [$code, $kind] = self::read($word);

        return match (true) {
            in_array($code, self::CAME_BACK, true) => FulfillmentStatus::Returned,
            in_array($code, [48, 49], true) => FulfillmentStatus::Cancelled,
            in_array($code, self::NEEDS_SOMEBODY, true) => FulfillmentStatus::NeedsAttention,
            // On its way back to the shop: every number of the road home would read like the road out.
            $kind === self::ON_ITS_WAY_BACK && $code !== null => FulfillmentStatus::NeedsAttention,
            default => match ($code) {
                10 => FulfillmentStatus::Submitted,
                11, 20, 25, 40 => FulfillmentStatus::Processing,
                21, 24, 30 => FulfillmentStatus::InTransit,
                41 => FulfillmentStatus::OutForDelivery,
                45 => FulfillmentStatus::Delivered,
                47 => FulfillmentStatus::DeliveryFailed,
                105 => FulfillmentStatus::DeliveryPostponed,
                // 102 (under investigation) and 104 (archived) say nothing about where the parcel is.
                default => null,
            },
        };
    }

    /** An errand ends at the shop, and only its cash ends with the customer. */
    public static function ofAnErrand(StepOfAParcel $kind, string $word): ?FulfillmentStatus
    {
        [$code] = self::read($word);

        return match (true) {
            in_array($code, [48, 49], true) => FulfillmentStatus::Cancelled,
            in_array($code, self::NEEDS_SOMEBODY, true) => FulfillmentStatus::NeedsAttention,
            in_array($code, self::CAME_BACK, true) => $kind === StepOfAParcel::BringBack ? FulfillmentStatus::Returned : FulfillmentStatus::Delivered,
            $code === 45 => $kind === StepOfAParcel::CollectCash ? FulfillmentStatus::Delivered : FulfillmentStatus::InTransit,
            $code === 47 => FulfillmentStatus::DeliveryFailed,
            in_array($code, [10, 11, 20, 40], true) => FulfillmentStatus::Processing,
            in_array($code, [21, 22, 23, 24, 25, 30, 41], true) => FulfillmentStatus::InTransit,
            default => null,
        };
    }

    public static function ofAnOrder(string $word): ?FulfillmentStatus
    {
        return match (self::key($word)) {
            'pending', 'created', 'creating', 'new order', 'on hold' => FulfillmentStatus::Submitted,
            'processing' => FulfillmentStatus::Processing,
            'shipped' => FulfillmentStatus::InTransit,
            'awaiting action', 'unsuccessful' => FulfillmentStatus::NeedsAttention,
            'successful' => FulfillmentStatus::Delivered,
            'cancelled', 'canceled' => FulfillmentStatus::Cancelled,
            default => null,
        };
    }

    public static function key(string $word): string
    {
        return trim((string) preg_replace('/[\s_\-]+/', ' ', mb_strtolower($word)));
    }

    /** @return array{?int, ?string} */
    private static function read(string $word): array
    {
        return preg_match('/^(\d{1,3})\b(?:.*\[([^\]]+)])?/u', $word, $found) === 1 ? [(int) $found[1], isset($found[2]) ? strtoupper($found[2]) : null] : [null, null];
    }
}
