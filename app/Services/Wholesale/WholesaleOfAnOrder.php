<?php

namespace App\Services\Wholesale;

use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\WholesaleOrderLine;
use App\Services\Settings\TablesOfTheShop;
use Illuminate\Support\Collection;

/**
 * The rule each line of an order was sold by. It is written down when the order is, so a rule that is changed or deleted later changes no order, and it is read where an
 * order is edited: what was sold keeps its price, for the units an edit adds as well, and goods that are new to the order are sold at the price the group has now.
 */
final readonly class WholesaleOfAnOrder
{
    /** What an edited line carries: the rule, and what the line was before it. */
    public const RULE = 'wholesale_rule';

    private const PRICES_OF_A_LINE = ['price' => true, 'discount' => true, 'discounted_price' => true];

    public function __construct(private WholesalePrices $prices, private WholesaleBuyer $buyer, private TablesOfTheShop $tables)
    {
    }

    /** @param float $paidPrice of one unit, as the line says it */
    public function record(int $orderId, int $orderDetailsId, ?PriceOfAGroup $rule, float $paidPrice): void
    {
        if ($rule === null) {
            return;
        }

        WholesaleOrderLine::updateOrCreate(['order_details_id' => $orderDetailsId], [
            'order_id' => $orderId,
            'group_id' => $rule->groupId,
            'group_name' => $rule->groupName,
            'rule' => $rule->rule,
            'price_id' => $rule->priceId,
            'from_quantity' => $rule->fromQuantity,
            'percent' => $rule->percent,
            'list_price' => $rule->listPrice,
            'public_price' => $rule->publicPrice,
            'paid_price' => $paidPrice,
            'takes_coupons' => $rule->takesCoupons,
        ]);
    }

    /** @return Collection<int, WholesaleOrderLine> by the line of the order */
    public function linesOf(int $orderId): Collection
    {
        return $this->tables->has('wholesale_order_lines')
            ? WholesaleOrderLine::query()->where('order_id', $orderId)->get()->keyBy('order_details_id')->toBase()
            : collect();
    }

    /**
     * @param array<string, mixed> $editedLine a line at the price of everybody
     * @return array<string, mixed>
     */
    public function keptThroughAnEdit(Order $order, array $editedLine): array
    {
        if (empty($editedLine['product_id'])) {
            return $editedLine;
        }

        $sold = $order->details->first(static fn (OrderDetail $detail): bool => (int) $detail->product_id === (int) $editedLine['product_id']
            && (string) $detail->variant === (string) ($editedLine['variant'] ?? ''));

        return $sold === null
            ? $this->atThePriceOfNow(order: $order, editedLine: $editedLine)
            : $this->atThePriceItWasSoldFor(sold: $sold, rule: $this->linesOf(orderId: (int) $order->id)->get($sold->id), editedLine: $editedLine);
    }

    /**
     * The same line before {@see keptThroughAnEdit}, so that it can be asked again for another number of units.
     *
     * @param array<string, mixed> $editedLine
     * @return array<string, mixed>
     */
    public static function withoutIt(array $editedLine): array
    {
        $before = $editedLine[self::RULE]['before'] ?? [];
        unset($editedLine[self::RULE]);

        return $before + $editedLine;
    }

    /** Writes what an edit made of a line. @param array<string, mixed> $editedLine */
    public function recordAnEdit(int $orderId, int $orderDetailsId, array $editedLine): void
    {
        $this->record(
            orderId: $orderId,
            orderDetailsId: $orderDetailsId,
            rule: self::ruleOf(editedLine: $editedLine),
            paidPrice: (float) $editedLine['price'] - (float) ($editedLine['discount'] ?? 0),
        );
    }

    /** @param list<int> $keptLines the lines the order still has */
    public function forgetTheLinesThatWent(int $orderId, array $keptLines): void
    {
        if ($this->tables->has('wholesale_order_lines')) {
            WholesaleOrderLine::query()->where('order_id', $orderId)->whereNotIn('order_details_id', $keptLines)->delete();
        }
    }

    /** Whether a coupon passes an edited line by. @param array<string, mixed> $editedLine */
    public static function isPassedByOfCoupons(array $editedLine): bool
    {
        return self::ruleOf(editedLine: $editedLine)?->takesCoupons === false;
    }

    /** @param array<string, mixed> $editedLine */
    private static function ruleOf(array $editedLine): ?PriceOfAGroup
    {
        return PriceOfAGroup::readBack(kept: $editedLine[self::RULE]['rule'] ?? null);
    }

    /** @param array<string, mixed> $editedLine @return array<string, mixed> */
    private function atThePriceItWasSoldFor(OrderDetail $sold, ?WholesaleOrderLine $rule, array $editedLine): array
    {
        if ($rule === null || $sold->qty < 1) {
            return $editedLine;
        }

        $discount = (float) $sold->discount / $sold->qty;

        return $this->withARule(editedLine: $editedLine, listPrice: (float) $sold->price, discount: $discount, rule: new PriceOfAGroup(
            groupId: $rule->group_id,
            groupName: $rule->group_name,
            rule: $rule->rule,
            priceId: $rule->price_id,
            fromQuantity: $rule->from_quantity,
            percent: $rule->percent,
            listPrice: $rule->list_price,
            publicPrice: $rule->public_price,
            price: $rule->paid_price,
            takesCoupons: $rule->takes_coupons,
        ));
    }

    /** @param array<string, mixed> $editedLine @return array<string, mixed> */
    private function atThePriceOfNow(Order $order, array $editedLine): array
    {
        $rule = $order->is_guest || !$order->customer_id ? null : $this->buyer->inTheNameOf(
            customerId: (int) $order->customer_id,
            work: fn (): ?PriceOfAGroup => $this->prices->of(
                product: $editedLine['active_product'], listPrice: (float) $editedLine['price'], variant: $editedLine['variant'] ?? null, quantity: (int) $editedLine['qty'],
            ),
        );

        return $rule === null ? $editedLine : $this->withARule(editedLine: $editedLine, listPrice: $rule->listPrice, discount: $rule->discount(), rule: $rule);
    }

    /** @param array<string, mixed> $editedLine @return array<string, mixed> */
    private function withARule(array $editedLine, float $listPrice, float $discount, PriceOfAGroup $rule): array
    {
        return [
            'price' => $listPrice,
            'discount' => $discount,
            'discounted_price' => $listPrice - $discount,
            self::RULE => ['rule' => $rule->toArray(), 'before' => array_intersect_key($editedLine, self::PRICES_OF_A_LINE)],
        ] + $editedLine;
    }
}
