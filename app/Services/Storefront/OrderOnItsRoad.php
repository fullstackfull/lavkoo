<?php

namespace App\Services\Storefront;

use App\Models\Order;
use App\Utils\OrderManager;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * How far an order has come, said once for every page that draws its road: the stations with their times, how many are behind it, and whether it left the road.
 */
final class OrderOnItsRoad
{
    private const CARRIED = ['pending', 'confirmed', 'processing', 'out_for_delivery', 'delivered'];

    private const READ_ON_A_SCREEN = ['pending', 'confirmed', 'delivered'];

    /** The nearest to the door first. */
    private const UNDER_WAY = ['out_for_delivery', 'processing', 'confirmed', 'pending'];

    private const OFF_THE_ROAD = ['order_canceled', 'order_returned', 'order_failed'];

    /**
     * @param  list<array{name: string, when: Carbon|null}>  $stations
     * @param  int  $reached  how many of them are behind the order, itself on the last of these
     * @param  array{name: string, when: Carbon|null}|null  $left  what ended the way before the door, or took the order back from it
     */
    private function __construct(public readonly array $stations, public readonly int $reached, public readonly ?array $left = null)
    {
    }

    /** By the state alone, for a list that has no time to ask when each station was passed; null where the order is not on a road. */
    public static function byItsState(Order $order): ?self
    {
        $states = self::isOnlyDigital($order) ? self::READ_ON_A_SCREEN : self::CARRIED;
        $at = array_search(needle: $order['order_status'], haystack: $states, strict: true);
        if ($order['order_type'] !== 'default_type' || $at === false) {
            return null;
        }

        return new self(stations: array_map(static fn (string $state): array => ['name' => self::nameOf($state), 'when' => null], $states), reached: $at + 1);
    }

    /**
     * Of a customer's orders that are under way the one that has come farthest, and the newest of these; null where none is on the road. One that has stood still for
     * two months is forgotten business and leads no list.
     */
    public static function nearestToTheDoor(Builder $orders): ?Order
    {
        return $orders->where('order_type', 'default_type')
            ->whereIn('order_status', self::UNDER_WAY)
            ->where('created_at', '>=', now()->subMonths(2))
            ->reorder()
            ->orderByRaw('CASE order_status WHEN ? THEN 1 WHEN ? THEN 2 WHEN ? THEN 3 ELSE 4 END', array_slice(self::UNDER_WAY, 0, 3))
            ->orderByDesc('id')
            ->first();
    }

    /** With the time of every station, as the order's own book tells it. */
    public static function withItsTimes(Order $order, bool $isOnlyDigital): self
    {
        $history = OrderManager::getTrackOrderStatusHistory(orderId: $order['id'], isOrderOnlyDigital: $isOnlyDigital)['history'];
        $said = static fn (array $entry): array => ['name' => $entry['label'], 'when' => $entry['date_time'] ? Carbon::parse($entry['date_time']) : null];
        $left = null;
        foreach (self::OFF_THE_ROAD as $end) {
            $left ??= ($history[$end]['status'] ?? false) ? $said($history[$end]) : null;
        }
        $left ??= self::endedWithoutAnEntry($order);

        $stations = array_values(array_diff_key($history, array_flip(self::OFF_THE_ROAD)));
        // An order whose book misses an entry is still where its state says.
        $reached = 1 + (int) array_search(needle: $order['order_status'], haystack: $isOnlyDigital ? self::READ_ON_A_SCREEN : self::CARRIED, strict: true);
        foreach ($stations as $number => $station) {
            $reached = $station['status'] ? max($reached, $number + 1) : $reached;
        }

        $stations = array_map($said, $stations);
        if ($deliveredAt = $order['order_status'] === 'returned' ? $order->orderStatusHistory()->where('status', 'delivered')->oldest()->value('created_at') : null) {
            // The history forgets the door of an order that came back from it.
            $reached = count($stations);
            $stations[$reached - 1]['when'] = Carbon::parse($deliveredAt);
        }

        return new self(stations: $stations, reached: $reached, left: $left);
    }

    public function hasArrived(): bool
    {
        return $this->left === null && $this->reached === count($this->stations);
    }

    /** It had been at the door and was taken back from there. */
    public function cameBack(): bool
    {
        return $this->left !== null && $this->reached === count($this->stations);
    }

    public static function isOnlyDigital(Order $order): bool
    {
        return $order->details->isNotEmpty()
            && $order->details->every(static fn ($detail): bool => (json_decode((string) $detail->product_details)->product_type ?? 'physical') !== 'physical');
    }

    /** A digital order has no entry for what ended it, and an old one may lack it. @return array{name: string, when: null}|null */
    private static function endedWithoutAnEntry(Order $order): ?array
    {
        return match ($order['order_status']) {
            'canceled' => ['name' => translate('order_canceled'), 'when' => null],
            'returned' => ['name' => translate('order_returned'), 'when' => null],
            'failed' => ['name' => translate('order_failed'), 'when' => null],
            default => null,
        };
    }

    private static function nameOf(string $state): string
    {
        return match ($state) {
            'pending' => translate('order_placed'),
            'confirmed' => translate('confirmed'),
            'processing' => translate('packaging'),
            'out_for_delivery' => translate('out_for_delivery'),
            'delivered' => translate('delivered'),
        };
    }
}
