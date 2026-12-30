<?php

namespace App\Services\Orders;

use App\Models\Admin;
use App\Models\Order;
use App\Models\OrderEditHistory;
use App\Models\OrderStatusHistory;
use App\Services\Storefront\WhereAMapOpens;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** The page of one order read as a file: the way it went with its own moments, what happened to it, and who could carry it. Nothing here writes. */
final class FileOfAnOrder
{
    private const WAY = ['pending', 'confirmed', 'processing', 'out_for_delivery', 'delivered'];

    /** An order of files only is neither packed nor handed to anybody. */
    private const WAY_OF_FILES = ['pending', 'confirmed', 'delivered'];

    /** Where an order leaves the way, by the status it had when that usually happens. */
    private const EXITS = ['canceled' => 'pending', 'failed' => 'out_for_delivery', 'returned' => 'delivered'];

    private const IN_THE_HANDS_OF_A_RIDER = ['confirmed', 'processing', 'out_for_delivery'];

    /** @return array{stops: list<array{key: string, when: ?Carbon, by: ?string, state: string}>, exits: list<array{key: string, after: int, when: ?Carbon, isAt: bool}>, at: int, next: ?string, isOffTheRoad: bool} */
    public function road(Order $order, bool $isOnlyFiles): array
    {
        $status = $order['order_status'];
        $lastOf = $this->history(order: $order)->keyBy('status');
        $way = $isOnlyFiles && !in_array($status, array_diff(self::WAY, self::WAY_OF_FILES), true) ? self::WAY_OF_FILES : self::WAY;
        $isOffTheRoad = !in_array($status, $way, true);
        $reached = array_keys(array_filter($way, static fn (string $stop): bool => $lastOf->has($stop)));
        $at = $isOffTheRoad ? (int) max([0, ...$reached]) : (int) array_search($status, $way, true);
        $names = $this->namesOf(moments: $lastOf);

        return [
            'stops' => array_map(static fn (string $stop, int $place): array => [
                'key' => $stop,
                'when' => $place <= $at ? $lastOf->get($stop)?->created_at ?? ($place === 0 ? $order['created_at'] : null) : null,
                'by' => $place <= $at && $lastOf->has($stop) ? $names($lastOf->get($stop)) : null,
                'state' => match (true) {
                    $place < $at, $isOffTheRoad && $place === $at => 'behind',
                    $place === $at => 'here',
                    default => 'ahead',
                },
            ], $way, array_keys($way)),
            'exits' => $this->exits(way: $way, status: $status, at: $at, leftWhen: $lastOf->get($status)?->created_at),
            'at' => $at,
            'next' => $isOffTheRoad ? null : $way[$at + 1] ?? null,
            'isOffTheRoad' => $isOffTheRoad,
        ];
    }

    /**
     * The ways out. One that would begin where the order has already left is not offered beside it.
     *
     * @param list<string> $way
     * @return list<array{key: string, after: int, when: ?Carbon, isAt: bool}>
     */
    private function exits(array $way, string $status, int $at, ?Carbon $leftWhen): array
    {
        $exits = [];
        foreach (self::EXITS as $exit => $after) {
            $isAt = $status === $exit;
            $place = $isAt ? $at : array_search($after, $way, true);
            $place = $place === false ? count($way) - 2 : $place;
            if ($isAt || !isset(self::EXITS[$status]) || $place !== $at) {
                $exits[] = ['key' => $exit, 'after' => $place, 'when' => $isAt ? $leftWhen : null, 'isAt' => $isAt];
            }
        }

        return $exits;
    }

    /** @return Collection<int, array{status: ?string, when: Carbon, by: ?string, why: ?string}> what happened, the latest first; an entry without a status is a change of the products */
    public function story(Order $order): Collection
    {
        $history = $this->history(order: $order);
        $names = $this->namesOf(moments: $history);

        $moves = $history->map(static fn (OrderStatusHistory $moment): array => [
            'status' => $moment->status, 'when' => $moment->created_at, 'by' => $names($moment), 'why' => $moment->cause,
        ]);
        $edits = collect($order->orderEditHistory)->map(static fn (OrderEditHistory $edit): array => [
            'status' => null, 'when' => $edit->created_at, 'by' => $edit['edited_user_name'], 'why' => null,
        ]);
        $isWritten = $moves->contains(static fn (array $move): bool => $move['status'] === 'pending');

        $placed = ['status' => 'pending', 'when' => $order['created_at'], 'by' => null, 'why' => null];

        return collect($isWritten ? [] : [$placed])->concat($moves)->concat($edits)
            ->sortBy(static fn (array $moment): string => (string) $moment['when'])->reverse()->values();
    }

    /**
     * How many orders each of these riders has in hand, in the markets whoever is asking may see.
     *
     * @param Collection<int, \App\Models\DeliveryMan> $riders
     * @return Collection<int, int> the number by the rider's id
     */
    public function ordersInHand(Collection $riders): Collection
    {
        return $riders->isEmpty() ? collect() : Order::query()
            ->whereIn('delivery_man_id', $riders->pluck('id'))
            ->whereIn('order_status', self::IN_THE_HANDS_OF_A_RIDER)
            ->groupBy('delivery_man_id')
            ->selectRaw('delivery_man_id, count(*) as orders_in_hand')
            ->pluck('orders_in_hand', 'delivery_man_id');
    }

    /** Whether a person who reads both addresses reads the same one twice. */
    public static function isTheSameAddress(mixed $one, mixed $other): bool
    {
        $read = static fn (mixed $address): array => array_map(
            static fn (string $line): string => trim((string) data_get($address, $line)),
            ['contact_person_name', 'phone', 'country', 'city', 'zip', 'address', 'region_id', 'city_id', 'district_id', 'national_address'],
        );

        return !empty((array) $one) && $read($one) === $read($other);
    }

    /** Whether an address says where it is on the map. A new address writes nothing, an old one 0 or the place the map used to open at. */
    public static function hasAPlace(mixed $address): bool
    {
        return WhereAMapOpens::isChosen(data_get($address, 'latitude'), data_get($address, 'longitude'));
    }

    /** @return Collection<int, OrderStatusHistory> the first moment first */
    private function history(Order $order): Collection
    {
        return collect($order->orderStatusHistory)->sortBy([['created_at', 'asc'], ['id', 'asc']])->values();
    }

    /** @param Collection<array-key, OrderStatusHistory> $moments */
    private function namesOf(Collection $moments): \Closure
    {
        $admins = $moments->where('user_type', 'admin')->pluck('user_id')->filter()->unique();
        $names = $admins->isEmpty() ? collect() : Admin::query()->whereIn('id', $admins)->pluck('name', 'id');

        return static fn (OrderStatusHistory $moment): ?string => match ($moment->user_type) {
            'admin' => $names->get($moment->user_id) ?? translate('admin'),
            'seller' => translate('vendor'),
            'delivery_man' => translate('delivery_man'),
            'customer' => translate('customer'),
            default => null,
        };
    }
}
