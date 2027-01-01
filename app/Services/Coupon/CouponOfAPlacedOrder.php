<?php

namespace App\Services\Coupon;

use App\Models\Coupon;
use App\Models\Order;
use App\Models\OrderDiscountShare;
use App\Services\DiscountShares\DiscountTerms;
use App\Services\DiscountShares\OrderDiscountShares;
use App\Services\Storefront\OrderStorefrontSnapshot;
use App\Services\Storefront\SmallestUnit;
use App\Services\Wholesale\WholesaleOfAnOrder;

/**
 * What the coupon an order was sold with takes off it once its lines have changed.
 *
 * The sale decided whether the coupon applies: its dates, its switch, the shop it is for and who may use it are not asked again. A percentage is taken
 * of what the order holds now, and an amount stays what this order got of it. Where the coupon no longer gives what the order got, because its figure
 * was changed since or because its amount was shared by the orders of one basket, the order's own part of its goods is the percentage. Of a coupon that
 * was deleted nothing says which of the two it was, so the discount goes down with the goods and never up with them.
 */
final readonly class CouponOfAPlacedOrder
{
    public function __construct(private OrderDiscountShares $shares, private OrderStorefrontSnapshot $snapshot, private SmallestUnit $units, private WholesaleOfAnOrder $wholesale)
    {
    }

    /**
     * @param list<array<string, mixed>> $editedLines with the price and the discount of one unit, and how many
     * @return array{discount: float, type: string|null, code: string|null, bearer: string|null}
     */
    public function on(Order $order, array $editedLines, float $deliveryCharge): array
    {
        $given = (float) $order->discount_amount;
        if (empty($order->coupon_code) || $given <= 0) {
            return $this->none();
        }

        $coupon = Coupon::withoutGlobalScopes()->where('code', $order->coupon_code)->first();
        $isOffTheDelivery = $coupon === null ? $this->wasTakenOffTheDelivery($order) : $coupon->coupon_type === 'free_delivery';
        $discount = $isOffTheDelivery
            ? $deliveryCharge
            : $this->offTheGoods(coupon: $coupon, given: $given, order: $order, editedLines: $editedLines);

        return $discount <= 0 ? $this->none() : [
            'discount' => $discount,
            'type' => $isOffTheDelivery ? 'free_delivery' : $coupon?->coupon_type,
            'code' => $order->coupon_code,
            'bearer' => $order->coupon_discount_bearer,
        ];
    }

    /** @param list<array<string, mixed>> $editedLines */
    private function offTheGoods(?Coupon $coupon, float $given, Order $order, array $editedLines): float
    {
        $byAGroup = $this->wholesale->linesOf(orderId: (int) $order->id);
        $sold = $order->details->map(static fn (object $line): array => [
            'product_id' => $line->product_id, 'amount' => $line->price * $line->qty - $line->discount,
            'passed_by_of_coupons' => $byAGroup->get($line->id)?->takes_coupons === false,
        ])->all();
        $held = array_map(static fn (mixed $line): array => [
            'product_id' => $line['product_id'] ?? null, 'amount' => ($line['price'] - $line['discount']) * $line['qty'],
            'passed_by_of_coupons' => is_array($line) && WholesaleOfAnOrder::isPassedByOfCoupons(editedLine: $line),
        ], $editedLines);
        [$goodsSold, $goodsHeld] = $this->goodsTheCouponIsFor(coupon: $coupon, sold: $sold, held: $held);

        if ($goodsHeld <= 0 || $goodsSold <= 0) {
            return 0.0;
        }

        if ($coupon === null) {
            return $given * min(1.0, $goodsHeld / $goodsSold);
        }

        $theBasketHeldTheRest = (float) $coupon->min_purchase > $goodsSold;
        if (!$theBasketHeldTheRest && (float) $coupon->min_purchase > $goodsHeld) {
            return 0.0;
        }

        if ($coupon->discount_type !== 'percentage') {
            return $given > $goodsHeld ? 0.0 : $given;
        }

        $givesWhatItGave = $this->units->areTheSame(
            amount: $this->percentageOf(coupon: $coupon, goods: $goodsSold), against: $given, currencyCode: (string) $this->snapshot->currencyOfRecord(orderId: $order->id),
        );

        return $givesWhatItGave ? $this->percentageOf(coupon: $coupon, goods: $goodsHeld) : $given * $goodsHeld / $goodsSold;
    }

    private function percentageOf(Coupon $coupon, float $goods): float
    {
        return (float) CouponDiscount::of(eligibleTotal: $goods, discountType: 'percentage', figure: $coupon->discount, maximumDiscount: $coupon->max_discount);
    }

    /**
     * @param list<array{product_id: int|null, amount: float, passed_by_of_coupons: bool}> $sold
     * @param list<array{product_id: int|null, amount: float, passed_by_of_coupons: bool}> $held
     * @return array{float, float} the goods of the order before and after, that the coupon is for
     */
    private function goodsTheCouponIsFor(?Coupon $coupon, array $sold, array $held): array
    {
        $productIds = array_values(array_unique(array_map(intval(...), array_filter(array_column([...$sold, ...$held], 'product_id')))));
        $covered = CouponEligibleItems::coveredProductIds(coupon: $coupon, productIds: $productIds);
        $sumOf = static fn (array $lines): float => (float) array_sum(array_column(
            array_filter($lines, static fn (array $line): bool => CouponEligibleItems::covers($covered, $line)), 'amount',
        ));

        return [$sumOf($sold), $sumOf($held)];
    }

    private function wasTakenOffTheDelivery(Order $order): bool
    {
        return $this->shares->inForceOf(orderId: $order->id)->firstWhere('source', DiscountTerms::COUPON)?->taken_off === OrderDiscountShare::OFF_THE_DELIVERY;
    }

    /** @return array{discount: float, type: null, code: null, bearer: null} */
    private function none(): array
    {
        return ['discount' => 0.0, 'type' => null, 'code' => null, 'bearer' => null];
    }
}
