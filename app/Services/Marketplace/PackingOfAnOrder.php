<?php

namespace App\Services\Marketplace;

use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\OrderFulfillment;
use App\Services\Platform\Policy;
use App\Services\Staff\StaffModuleAccess;
use App\Services\Storefront\StorefrontCountry;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/** What the page of an order says of the packing table: its parcels, and the units that lie in none while the order may still be packed. */
final class PackingOfAnOrder
{
    public const TABLE_IS_USED = 'the_packing_table_is_used';

    public const STATES = [
        'pending' => 'waits_on_the_table', 'picking' => 'being_gathered', 'packed' => 'packed_up', 'ready' => 'waits_for_the_driver', 'shipped' => 'it_left', 'canceled' => 'it_was_stopped',
    ];

    private const MAY_BE_PACKED = ['confirmed', 'processing', 'out_for_delivery'];

    public function __construct(private readonly Policy $policy, private readonly StaffModuleAccess $access)
    {
    }

    /** @return array{parcels: Collection<int, OrderFulfillment>, contents: array<int, array<string, mixed>>, left: Collection<int, array{id: int, name: string, variant: string, units: int}>}|null */
    public function of(Order $order): ?array
    {
        if ($order->order_type === 'POS' || !$this->policy->get(self::TABLE_IS_USED) || !Schema::hasTable('order_fulfillments') || !PartsOfAnOrder::areWritten()
            || !$this->access->inCountry(admin: auth('admin')->user(), country: $order->storefront_country === null ? null : StorefrontCountry::of($order->storefront_country), permissions: ['marketplace'])) {
            return null;
        }

        $parcels = OrderFulfillment::where('order_id', $order->id)->orderBy('id')->get();
        $left = in_array($order->order_status, self::MAY_BE_PACKED, true) ? array_filter(PartsOfAnOrder::left(orderId: $order->id)) : [];
        if ($parcels->isEmpty() && $left === []) {
            return null;
        }

        return [
            'parcels' => $parcels,
            'contents' => ParcelsBeingPacked::of(parcels: $parcels),
            'left' => PartsOfAnOrder::goodsOf(orderId: $order->id)->whereIn('id', array_keys($left))->map(static fn (OrderDetail $line): array => [
                'id' => $line->id, 'name' => PartsOfAnOrder::nameOf(line: $line), 'variant' => (string) $line->variant, 'units' => $left[$line->id],
            ])->values(),
        ];
    }
}
