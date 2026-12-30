<?php

namespace App\Services\Pos;

use App\Models\Order;
use App\Services\Storefront\StorefrontCurrency;

/**
 * The parts of a counter sale as its papers print them: whole coins that add up to what the sale cost.
 *
 * A till keeps every part to its last digit and cuts the sum. A paper that cuts each part by itself loses a coin here and there: 33.260 less 1.663, 0.394 and a coupon of
 * 1.57985 is sold for 29.623, and the column 31.203 − 1.579 comes to 29.624. So the coins that were lost are handed to the parts that lost the most, never to a part that was
 * whole: what the cashier typed and what is written on the shelf are printed as they are.
 *
 * Only the printing is worked out here. Nothing is stored and nothing is charged by it, however the shop's tills count ({@see HowATillCountsASale}).
 */
final class WholeCoinsOfATillSale
{
    private const ADDED = ['itemPrice', 'shippingTotal', 'taxTotal'];

    private const TAKEN_OFF = ['itemDiscount', 'extraDiscount', 'couponDiscount', 'referAndEarnDiscount'];

    /**
     * The summary of OrderManager with the parts of a counter sale in whole coins, and under `lines` what each line of the order comes to, by its place in `details`.
     *
     * An order that is no counter sale is answered as it came, and so is a sale whose parts miss its total by a whole coin or more: that is a difference to be seen, not to be
     * spread. A sale printed in another money than it is stored in is left alone too.
     *
     * @param array<string, mixed> $sums
     * @return array<string, mixed>
     */
    public static function in(Order $order, array $sums): array
    {
        $sums['lines'] = $order->details->values()->map(static fn ($line): array => self::line((float) $line['price'] * (float) $line['qty'], (float) $line['discount']))->all();
        if (strtolower((string) $order->order_type) !== 'pos' || $order['is_shipping_free'] == 1) {
            return $sums;
        }

        [$rate, $decimals] = app(StorefrontCurrency::class)->withinOrderCurrency(order: $order, callback: static fn (): array => [defaultCurrencyRate(), defaultCurrencyDecimalPoints()]);
        if (abs($rate - 1.0) > 0.0000001) {
            return $sums;
        }

        $coins = static fn (mixed $amount): float => round((float) $amount * 10 ** $decimals, 6);
        $parts = [];
        foreach (self::ADDED as $part) {
            $parts[$part] = -$coins($sums[$part]);
        }
        foreach (self::TAKEN_OFF as $part) {
            $parts[$part] = $coins($sums[$part]);
        }
        $total = floor($coins($order['order_amount']));
        if (abs($total + array_sum($parts)) >= 1.0) {
            return $sums;
        }

        $printed = self::shareOut($parts, -$total);
        $grosses = self::shareOut(array_map(static fn (array $line): float => $coins($line['price']), $sums['lines']), -$printed['itemPrice']);
        $discounts = self::shareOut(array_map(static fn (array $line): float => $coins($line['discount']), $sums['lines']), $printed['itemDiscount']);

        $money = static fn (float $coins): float => round($coins / 10 ** $decimals, $decimals);
        foreach (self::ADDED as $part) {
            $sums[$part] = $money(abs($printed[$part]));
        }
        foreach (self::TAKEN_OFF as $part) {
            $sums[$part] = $money($printed[$part]);
        }
        $sums['subTotal'] = round($sums['itemPrice'] - $sums['itemDiscount'] - $sums['extraDiscount'], $decimals);
        $sums['totalAmount'] = $money($total);
        $sums['lines'] = array_map(static fn (float $gross, float $discount): array => self::line($money($gross), $money($discount)), $grosses, $discounts);

        return $sums;
    }

    /** @return array{price: float, discount: float, net: float} */
    private static function line(float $price, float $discount): array
    {
        return ['price' => $price, 'discount' => $discount, 'net' => round($price - $discount, 6)];
    }

    /**
     * Every figure cut to a whole coin, and the coins that are missing to the sum given one by one to whoever lost the most.
     *
     * @param array<int|string, float> $figures
     * @return array<int|string, float>
     */
    private static function shareOut(array $figures, float $sum): array
    {
        $cut = array_map(static fn (float $figure): float => floor($figure), $figures);
        $lost = array_filter(array_map(static fn (float $figure, float $whole): float => $figure - $whole, $figures, $cut), static fn (float $part): bool => $part > 0.0);
        $places = array_keys($figures);
        arsort($lost);
        foreach (array_slice(array_keys($lost), 0, max(0, (int) round($sum - array_sum($cut)))) as $at) {
            $cut[$places[$at]] += 1.0;
        }

        return $cut;
    }
}
