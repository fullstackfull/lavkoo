<?php

namespace App\Services\Payments\Panel;

use App\Models\Coupon;
use App\Models\Product;
use App\Services\Checkout\WholeCoins;
use App\Services\Coupon\CouponDiscount;
use App\Services\Coupon\CouponEligibleItems;
use App\Services\Markets\DayOfTheMarket;
use App\Services\Payments\CurrencyMinorUnit;
use App\Services\Payments\Panel\Data\PreviewedBasket;
use App\Services\Payments\WhatWasPaidMatchesTheOrder;
use App\Services\Storefront\StorefrontCurrency;
use App\Services\Storefront\StorefrontResolver;
use Closure;

/**
 * What a product, taken so many times and with a coupon, would leave to pay in a market. Nothing is put into a basket and no use of the coupon is counted:
 * the limits of a coupon for one customer are asked at the checkout, where there is a customer.
 */
final class BasketOfAPreview
{
    public function __construct(private readonly StorefrontCurrency $money, private readonly WhatWasPaidMatchesTheOrder $charged)
    {
    }

    /** @param string $product its number or its code; null is answered where this market sells no such product */
    public function of(string $market, string $currency, string $product, int $quantity, ?string $coupon): ?PreviewedBasket
    {
        return $this->in(market: $market, do: function () use ($currency, $product, $quantity, $coupon): ?PreviewedBasket {
            $found = Product::query()->active()->with(['clearanceSale' => static fn ($sale) => $sale->active()])->where(static fn ($one) => $one->where('code', $product)->when(ctype_digit($product), static fn ($one) => $one->orWhere('id', $product)))
                ->orderByRaw('code = ? desc', [$product])->first();

            return $found === null ? null : $this->priced(product: $found, currency: $currency, quantity: $quantity, coupon: $coupon);
        });
    }

    private function priced(Product $product, string $currency, int $quantity, ?string $coupon): PreviewedBasket
    {
        $unit = (float) $product->unit_price;
        $discount = (float) getProductPriceByType(product: $product, type: 'discounted_amount', result: 'value', price: $unit);
        $price = $unit * $quantity - WholeCoins::of(amount: $discount * $quantity);
        $answer = blank($coupon) ? ['takes' => null, 'said' => null] : $this->couponOn(product: $product, price: $price, code: trim($coupon));
        $shown = fn (float $stored): string => number_format($this->charged->inTheMoneyOfThePayment(stored: $stored, currencyCode: $currency), CurrencyMinorUnit::places(currencyCode: $currency), '.', '');

        return new PreviewedBasket(
            productId: $product->id,
            name: $product->nameForItsReader(),
            quantity: $quantity,
            price: $shown($price),
            amount: $shown(max(0, $price - (float) $answer['takes'])),
            coupon: blank($coupon) ? null : trim($coupon),
            couponTakes: $answer['takes'] === null ? null : $shown($answer['takes']),
            couponSaid: $answer['said'],
        );
    }

    /** As {@see \App\Utils\OrderManager::getTotalCouponAmount()} judges a basket of this one line. @return array{takes: ?float, said: ?string} */
    private function couponOn(Product $product, float $price, string $code): array
    {
        $no = static fn (string $words): array => ['takes' => null, 'said' => translate($words)];
        $coupon = Coupon::query()->where(['code' => $code, 'status' => 1])->forStorefront()
            ->whereDate('start_date', '<=', DayOfTheMarket::today())->whereDate('expire_date', '>=', DayOfTheMarket::today())->first();
        if ($coupon === null) {
            return $no('invalid_coupon');
        }
        if ($coupon->coupon_type === 'free_delivery') {
            return $no('this_coupon_pays_for_the_delivery_and_not_for_the_goods');
        }

        $line = ['product_id' => $product->id];
        if ($coupon->coupon_type !== 'first_order' && !$coupon->isForTheGoodsOf(sellerIs: $product->added_by === 'admin' ? 'admin' : 'seller', sellerId: $product->user_id)) {
            return $no('coupon_not_applicable_to_selected_vendors');
        }
        $eligible = CouponEligibleItems::covers(CouponEligibleItems::coveredProductIds(coupon: $coupon, productIds: [$product->id]), $line) ? $price : 0;
        if ($eligible <= 0 || $coupon->min_purchase > $eligible) {
            return $no('minimum_purchase_amount_not_reached_for_this_coupon.');
        }
        $takes = CouponDiscount::of(eligibleTotal: $eligible, discountType: $coupon->discount_type, figure: $coupon->discount, maximumDiscount: $coupon->max_discount);

        return (CouponDiscount::isJudgedByItsShare() ? $takes : $coupon->discount) > $eligible
            ? $no($coupon->discount_type === 'percentage' ? 'minimum_purchase_amount_not_reached_for_this_coupon.' : 'this_coupons_discount_is_more_than_the_items_it_applies_to')
            : ['takes' => WholeCoins::of(amount: $takes), 'said' => null];
    }

    /** As a customer of that market is served, whoever reads the page. */
    private function in(string $market, Closure $do): mixed
    {
        $served = StorefrontResolver::fromConfig()->contextOfRecordedCountry($market);
        $priced = fn (): mixed => $this->money->within(country: $market, callback: $do);

        return $served === null ? $priced() : $served->serve(callback: $priced);
    }
}
