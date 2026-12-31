<?php

namespace App\Services\Advertising;

use App\Models\Order;
use App\Services\Analytics\Reporting\TakingsByCurrency;

/** A sale as the browser and the server both tell it: one event of one order, with what it came to in the money it was placed in. */
final class SalesInFigures
{
    public function __construct(private readonly AdvertisedGoods $goods, private readonly TakingsByCurrency $takings)
    {
    }

    public static function eventOf(int $orderId): string
    {
        return 'order-' . $orderId;
    }

    /** @return array{name: string, id: string, order: string, value: float, currency: string, items: list<array{id: string, quantity: int}>}|null null where nothing of the order may be named */
    public function of(int $orderId): ?array
    {
        $order = Order::query()->withoutGlobalScopes()->with(['details' => static fn ($lines) => $lines->select(['id', 'order_id', 'product_id', 'qty'])])->find($orderId);
        if ($order === null) {
            return null;
        }

        $named = $this->goods->among(ids: $order->details->pluck('product_id')->map(intval(...))->unique()->values()->all());
        $items = $order->details->whereIn('product_id', $named)->groupBy('product_id')
            ->map(static fn ($lines, $id): array => ['id' => (string) $id, 'quantity' => (int) $lines->sum('qty')])->values()->all();

        return $items === [] ? null : [
            'name' => AdEvents::PURCHASE,
            'id' => self::eventOf(orderId: $orderId),
            'order' => (string) $orderId,
            'value' => (float) $order->order_amount,
            'currency' => $this->takings->codeOf(recorded: $order->currency_code),
            'items' => $items,
        ];
    }
}
