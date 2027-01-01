<?php

namespace App\Services\Payments\PayPlans;

use App\Enums\Payments\PaymentChannel;
use App\Models\Product;
use App\Services\Checkout\WhatTheCustomerPays;
use App\Services\Payments\Bnpl\Plans\PriceShown;
use App\Services\Payments\CheckoutCurrency;
use App\Services\Payments\Engine\Data\PaymentContext;
use App\Services\Payments\Engine\Sellers\WhoSells;
use App\Services\Payments\PayPlans\Data\GoodsPriced;
use App\Services\Payments\PayPlans\Data\PriceAsked;
use App\Services\Storefront\AppLanguageCode;
use App\Services\Storefront\StorefrontCurrency;
use App\Services\Storefront\StorefrontResolver;
use App\Utils\CartManager;
use App\Utils\OrderManager;
use Illuminate\Http\Request;

/** Turns what somebody is looking at into the question the engine is asked. Price, market, currency and company are the server's; a client only says what it chose. */
final readonly class PriceBeingShown
{
    public function __construct(private PriceOfAChoice $prices, private WhoSells $sellers, private StorefrontCurrency $currencies)
    {
    }

    /** @param array<string, mixed> $chosen see {@see PriceOfAChoice::of()} */
    public function ofAProduct(int $productId, array $chosen, PaymentChannel $channel, ?string $shoppingIn): ?PriceAsked
    {
        $product = Product::active()->with(['clearanceSale' => static fn ($sale) => $sale->active()])->find($productId);
        $price = $product === null ? null : $this->prices->of(product: $product, chosen: $chosen);

        return $price === null ? null : $this->asked(
            price: $price,
            place: PriceShown::PRODUCT,
            goods: [self::goodsOf(product: $product)],
            channel: $channel,
            shoppingIn: $shoppingIn,
        );
    }

    /** What the chosen lines of the basket would be paid with now: with their discounts, coupon, delivery and tax as far as they are known here. */
    public function ofTheBasket(Request $request, PaymentChannel $channel, ?string $shoppingIn, ?string $coupon): ?PriceAsked
    {
        $isAnApp = $channel !== PaymentChannel::WEB;
        $lines = $isAnApp ? CartManager::getCartListQueryAPI(request: $request, type: 'checked') : CartManager::getCartListQuery(type: 'checked');
        $products = collect($lines)->map(static fn ($line): ?Product => $line->product)->filter();
        if ($products->isEmpty()) {
            return null;
        }

        $price = WhatTheCustomerPays::ofTheOrders(OrderManager::processOrderGenerateData(data: [
            'coupon_code' => (string) $coupon,
            'requestObj' => $isAnApp ? $request : null,
        ]));

        return $price <= 0 ? null : $this->asked(
            price: $price,
            place: PriceShown::CART,
            goods: $products->map(self::goodsOf(...))->values()->all(),
            channel: $channel,
            shoppingIn: $shoppingIn,
        );
    }

    public static function goodsOf(Product $product): GoodsPriced
    {
        return new GoodsPriced(
            product: (int) $product->id,
            categories: array_values(array_filter(array_map(intval(...), [$product->category_id, $product->sub_category_id, $product->sub_sub_category_id]))),
            seller: $product->added_by === 'seller' ? (int) $product->user_id : 0,
            isOnOffer: (float) getProductPriceByType(product: $product, type: 'discount', result: 'value') > 0,
        );
    }

    /** @param list<GoodsPriced> $goods */
    private function asked(float $price, string $place, array $goods, PaymentChannel $channel, ?string $shoppingIn): PriceAsked
    {
        $market = $this->sellers->marketServed();
        $currency = CheckoutCurrency::forOrder(shoppingIn: $shoppingIn);
        $charged = getWebConfig(name: 'currency_model') === 'multi_currency' ? (float) usdToAnotherCurrencyConverter(currencyCode: $currency, amount: $price) : $price;

        return new PriceAsked(
            context: new PaymentContext(
                market: $market,
                company: $this->sellers->in(market: $market),
                currency: $currency,
                amount: number_format(num: $charged, decimals: $this->currencies->decimalsWrittenIn($currency), decimal_separator: '.', thousands_separator: ''),
                channel: $channel,
            ),
            orderCountry: StorefrontResolver::fromConfig()->countryOf(storefront: $market),
            language: AppLanguageCode::of(getDefaultLanguage()),
            place: $place,
            goods: $goods,
        );
    }
}
