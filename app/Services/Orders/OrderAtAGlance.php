<?php

namespace App\Services\Orders;

use App\Models\Order;
use App\Models\OrderDetail;
use App\Services\OrderService;
use App\Utils\OrderManager;

/** What is read of an order beside its list. Nothing here writes: whatever is done to an order is done on its own page. */
final class OrderAtAGlance
{
    /** What {@see self::of()} reads of the order, loaded with it. */
    public const RELATIONS = ['details.productAllStatus', 'customer', 'seller.shop', 'deliveryMan'];

    /** The status an order had at each place of the way the order manager tells. */
    private const STATUS_AT = [
        'order_placed' => 'pending',
        'order_confirmed' => 'confirmed',
        'preparing_for_shipment' => 'processing',
        'order_is_on_the_way' => 'out_for_delivery',
        'order_delivered' => 'delivered',
        'order_returned' => 'returned',
        'order_failed' => 'failed',
        'order_canceled' => 'canceled',
    ];

    public function __construct(private readonly OrderService $orders)
    {
    }

    /** @return array{order: Order, lines: list<array<string, mixed>>, summary: array<string, mixed>, moments: array<string, mixed>, address: ?object} */
    public function of(Order $order): array
    {
        return [
            'order' => $order,
            'lines' => $order->details->map(self::lineOf(...))->values()->all(),
            'summary' => OrderManager::getOrderTotalPriceSummary(order: $order),
            'moments' => $this->momentsOf(order: $order),
            'address' => is_object($order['shipping_address_data']) ? $order['shipping_address_data'] : null,
        ];
    }

    /**
     * The product as it stands, or as it stood when it was bought once it is gone.
     *
     * @return array{name: string, image: mixed, variant: ?string, quantity: int, total: float}
     */
    public static function lineOf(OrderDetail $line): array
    {
        $bought = json_decode((string) $line->product_details, true) ?: [];

        return [
            'name' => $line->productAllStatus?->nameForItsReader() ?? $bought['name'] ?? translate('product_not_found'),
            'image' => $line->productAllStatus?->thumbnail_full_url,
            'variant' => $line->variant ?: null,
            'quantity' => (int) $line->qty,
            'total' => $line->price * $line->qty - $line->discount,
        ];
    }

    /** @return array<string, mixed> when the order came to each status it has reached, by the status */
    private function momentsOf(Order $order): array
    {
        $way = OrderManager::getTrackOrderStatusHistory(orderId: $order['id'], isOrderOnlyDigital: $this->orders->getCheckIsOrderOnlyDigital(order: $order))['history'];
        $moments = [];

        foreach ($way as $place) {
            if ($place['status'] && $place['date_time'] !== null) {
                $moments[self::STATUS_AT[$place['key']]] = $place['date_time'];
            }
        }

        return $moments;
    }
}
