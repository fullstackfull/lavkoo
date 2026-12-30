<?php

namespace App\Services\Marketplace;

use App\Models\CommissionRule;
use App\Models\OrderDetail;
use App\Models\OrderItemCommission;
use App\Services\DiscountShares\OrderDiscountShares;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What the marketplace takes of a whole order where a commission rule charged one of its lines, in place of the percentage of its seller.
 *
 * It is taken of what the customer paid for the goods, as the percentage is: a coupon lowers it, and it is never more than the goods brought. The commission
 * recorded per line is counted before the coupon wherever nobody recorded who bears it, so the sum of the lines alone would leave a seller who gave a
 * large coupon with less than nothing.
 *
 * Null wherever the percentage stays right: no rule had a say, or the books do not hold every line of the order.
 */
final class WhatAnOrderIsCharged
{
    /** Below half of the last decimal the books keep. */
    private const NO_DIFFERENCE = 0.00005;

    public function __construct(
        private readonly CommissionEngine $engine,
        private readonly OrderDiscountShares $discountShares,
        private readonly SellerMoney $money,
    ) {
    }

    public function whenItIsPlaced(int|string $orderId): ?float
    {
        $recorded = $this->recordedOf($orderId);
        if ($recorded->whereNotNull('commission_rule_id')->isEmpty()) {
            return null;
        }

        $lines = DB::table('order_details')->where('order_id', $orderId)->get(['id', 'price', 'qty', 'discount']);
        if ($lines->count() !== $recorded->count()) {
            return null;
        }

        $goods = (float) $lines->sum(static fn (object $line): float => $line->price * $line->qty - $line->discount);
        $coupon = $this->discountShares->areRecordedOf(orderId: $orderId) ? 0.0 : (float) DB::table('orders')->where('id', $orderId)->value('discount_amount');
        $paidPart = $goods > 0 ? max(0.0, $goods - $coupon) / $goods : 1.0;

        return $this->money->kept(
            amount: $recorded->sum(fn (OrderItemCommission $line): float => $this->chargeOf(line: $line, sale: $line->commissionable_amount * $paidPart)),
            currency: $recorded->first()->currency,
        );
    }

    /**
     * A line that was sold with the order keeps the rate it was sold under, so an edit that changes nothing charges nothing else. A line the edit adds is charged by
     * the rule of today. Where the ledger follows an edit it asks the rule of today for every line, and the two have to say one figure.
     *
     * @param iterable<int, array<string, mixed>|\ArrayAccess<string, mixed>> $editedLines the lines the order is left with
     * @param float $paidForTheGoods what the commission of the edited order is taken of
     */
    public function whenItIsEdited(object $order, iterable $editedLines, float $paidForTheGoods): ?float
    {
        $recorded = $this->recordedOf($order->id);
        if ($recorded->isEmpty() || ($recorded->whereNotNull('commission_rule_id')->isEmpty() && !$this->aRuleIsInForce())) {
            return null;
        }

        $lines = collect($editedLines)->filter(static fn (mixed $line): bool => !empty($line['product_id']));
        $goods = (float) $lines->sum($this->saleOf(...));
        $paidPart = $goods > 0 ? max(0.0, $paidForTheGoods) / $goods : 0.0;
        $keepsItsRates = config(TheLedgerFollowsAnEdit::SETTING) !== true;
        $currency = $recorded->first()->currency;
        $soldLines = OrderDetail::query()->where('order_id', $order->id)->get(['id', 'product_id', 'variant']);
        $isChargedByARule = false;
        $charged = 0.0;

        foreach ($lines as $line) {
            $sale = $this->saleOf($line) * $paidPart;
            $soldAs = $soldLines->first(static fn (OrderDetail $sold): bool => (int) $sold->product_id === (int) $line['product_id']
                && (string) $sold->variant === (string) ($line['variant'] ?? ''));
            $asItWasSold = $keepsItsRates && $soldAs !== null ? $recorded->firstWhere('order_details_id', $soldAs->id) : null;

            if ($asItWasSold !== null) {
                $isChargedByARule = $isChargedByARule || $asItWasSold->commission_rule_id !== null;
                $charged += $this->chargeOf(line: $asItWasSold, sale: $sale);
                continue;
            }

            $today = $this->engine->calculate(
                line: [
                    'product_id' => $line['product_id'],
                    'category_id' => $this->categoryOf($line),
                    'seller_id' => $order->seller_id,
                    'seller_is' => $order->seller_is,
                    'currency' => $currency,
                ],
                commissionableAmount: $sale,
            );
            $isChargedByARule = $isChargedByARule || $today['rule_id'] !== null;
            $charged += $today['commission_amount'];
        }

        return $isChargedByARule ? $this->money->kept(amount: $charged, currency: $currency) : null;
    }

    private function aRuleIsInForce(): bool
    {
        return Schema::hasTable('commission_rules') && CommissionRule::query()->active()->exists();
    }

    /** @return Collection<int, OrderItemCommission> */
    private function recordedOf(int|string $orderId): Collection
    {
        return Schema::hasTable('order_item_commissions') ? OrderItemCommission::query()->where('order_id', $orderId)->get() : collect();
    }

    /**
     * What a recorded line is charged when its goods brought `$sale`. The percentage follows the sale; a fixed amount, and what a least amount added, stay; a
     * most amount stays the most. Never more than the sale.
     */
    private function chargeOf(OrderItemCommission $line, float $sale): float
    {
        $commission = (float) $line->commission_amount;
        if (abs($sale - $line->commissionable_amount) < self::NO_DIFFERENCE) {
            return $commission;
        }

        $percentage = $line->rate_type === CommissionEngine::RATE_FIXED ? 0.0 : (float) $line->percentage;
        $besideThePercentage = $commission - $line->commissionable_amount * $percentage / 100;
        $charge = $besideThePercentage < 0 ? min($sale * $percentage / 100, $commission) : $sale * $percentage / 100 + $besideThePercentage;

        return max(0.0, min($charge, $sale));
    }

    private function saleOf(mixed $line): float
    {
        return ((float) $line['price'] - (float) ($line['discount'] ?? 0)) * (float) $line['qty'];
    }

    private function categoryOf(mixed $line): int|string|null
    {
        $copy = $line['product_details'] ?? null;
        $copy = is_string($copy) ? json_decode($copy, true) : $copy;

        return $copy['category_id'] ?? DB::table('products')->where('id', $line['product_id'])->value('category_id');
    }
}
