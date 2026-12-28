<?php

namespace App\Services\Fulfillment;

use App\Enums\Fulfillment\FulfillmentStatus;
use App\Models\ProviderFulfillment;
use App\Models\ProviderFulfillmentEvent;
use Illuminate\Support\Carbon;

/** Where one parcel of a carrier stands between this shop and the door, for the pages that draw its road. It reads the parcel and decides nothing. */
final class RoadOfAParcel
{
    /** The words of the stops, in the order a parcel comes to them. */
    public const STOPS = ['waits_here', 'the_carrier_has_it', 'being_prepared', 'on_its_way', 'near_the_door', 'delivered'];

    /** The day a parcel came to a stop, where one is written down. */
    public const DAYS = [0 => 'created_at', 1 => 'submitted_at', 3 => 'shipped_at', 5 => 'delivered_at'];

    private const MILESTONES = ['created_at', 'submitted_at', 'shipped_at', 'delivered_at', 'cancelled_at', 'returned_at', 'failed_at'];

    /** @return array{at: int, tone: string} the last stop it came to, and whether it goes on (`on`), waits for somebody (`waits`), is there (`there`) or has left the road (`gone`) */
    public static function of(ProviderFulfillment $parcel): array
    {
        $before = match (true) {
            $parcel->shipped_at !== null => 3,
            $parcel->submitted_at !== null => 1,
            default => 0,
        };

        return match ($parcel->status) {
            FulfillmentStatus::Pending, FulfillmentStatus::Dispatching, FulfillmentStatus::DryRun => ['at' => 0, 'tone' => 'on'],
            FulfillmentStatus::Held, FulfillmentStatus::RetryWait, FulfillmentStatus::ReconcilePending, FulfillmentStatus::Failed => ['at' => 0, 'tone' => 'waits'],
            FulfillmentStatus::Submitted => ['at' => 1, 'tone' => 'on'],
            FulfillmentStatus::Processing => ['at' => 2, 'tone' => 'on'],
            FulfillmentStatus::InTransit => ['at' => 3, 'tone' => 'on'],
            FulfillmentStatus::OutForDelivery, FulfillmentStatus::PartiallyDelivered => ['at' => 4, 'tone' => 'on'],
            FulfillmentStatus::DeliveryPostponed, FulfillmentStatus::DeliveryFailed => ['at' => 4, 'tone' => 'waits'],
            FulfillmentStatus::NeedsAttention => ['at' => $before, 'tone' => 'waits'],
            FulfillmentStatus::Delivered => ['at' => 5, 'tone' => 'there'],
            FulfillmentStatus::Cancelled, FulfillmentStatus::Returned => ['at' => $before, 'tone' => 'gone'],
        };
    }

    /** @return list<array{when: ?Carbon, milestone: ?string, event: ?ProviderFulfillmentEvent}> what happened to it, the newest first: its own milestones and what the carrier told */
    public static function story(ProviderFulfillment $parcel): array
    {
        $milestones = collect(self::MILESTONES)->filter(static fn (string $milestone): bool => $parcel->{$milestone} !== null)
            ->map(static fn (string $milestone): array => ['when' => $parcel->{$milestone}, 'milestone' => $milestone, 'event' => null]);
        $told = $parcel->events->map(static fn (ProviderFulfillmentEvent $event): array => ['when' => $event->received_at ?? $event->created_at, 'milestone' => null, 'event' => $event]);

        return $told->toBase()->concat($milestones->reverse())->sortByDesc(static fn (array $moment): int => $moment['when']?->getTimestamp() ?? 0)->values()->all();
    }
}
