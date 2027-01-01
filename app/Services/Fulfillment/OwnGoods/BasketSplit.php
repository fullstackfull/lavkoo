<?php

namespace App\Services\Fulfillment\OwnGoods;

use App\Models\Order;
use App\Models\ProviderFulfillmentItem;
use Illuminate\Support\Collection;

/**
 * Divides the goods of an order by whose they are, where they stand and who brings them: what differs in one of the three cannot share a box. The goods of a
 * supplier never lie in one parcel with the shop's own, whatever they have in common, until somebody has written down what proves that the supplier does so.
 */
class BasketSplit
{
    public function __construct(private readonly UnitsOfAnOrder $units)
    {
    }

    /**
     * @param array<int, array<string, int>> $places units of each order line by the place they stand at; a line not named stands at the one place nobody named
     * @param (callable(string $source, string $place, list<int> $lineIds): string)|null $executor who brings such a part; asked once for each
     * @return Collection<int, array{source: string, place: string, executor: string, units: array<int, int>}>
     */
    public function of(Order $order, array $places = [], ?callable $executor = null): Collection
    {
        $own = $order->seller_is === 'seller' ? 'seller:' . $order->seller_id : 'shop';
        $parts = [];
        foreach ($this->units->linesOf($order) as $line) {
            $left = $line->left;
            foreach ($places[$line->id] ?? ['' => $left] as $place => $units) {
                $take = min($left, $units);
                if ($take > 0) {
                    $parts[$own . '|' . $place][$line->id] = $take;
                    $left -= $take;
                }
            }
        }
        $supplied = ProviderFulfillmentItem::where('order_id', $order->id)->whereNotIn('provider', [ProviderFulfillmentItem::SOURCE_IN_HOUSE])
            ->where('status', '!=', ProviderFulfillmentItem::STATUS_CANCELLED)->orderBy('id')->get(['provider', 'order_detail_id', 'quantity']);
        foreach ($supplied as $item) {
            $parts['supplier:' . $item->provider . '|'][(int) $item->order_detail_id] = (int) $item->quantity;
        }

        return collect($parts)->map(static function (array $units, string $key) use ($executor): array {
            [$source, $place] = explode('|', $key, 2);
            $isSupplied = str_starts_with($source, 'supplier:');

            return [
                'source' => $source, 'place' => $place, 'units' => $units,
                'executor' => $isSupplied ? substr($source, strlen('supplier:')) : ($executor === null ? '' : $executor($source, $place, array_keys($units))),
            ];
        })->values();
    }
}
