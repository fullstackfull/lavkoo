<?php

namespace App\Services\Catalogue;

use App\Services\Storefront\StorefrontCatalog;
use App\Services\Storefront\StorefrontCurrency;
use Closure;

/**
 * The unit one product's amounts are in: the currency of the market it is sold in (b:363).
 *
 * `productMoney()` prints an amount with its unit. A box an amount is typed in, the head of a column of amounts and an answer to the seller app
 * need the unit alone, and one page serves the products of several markets: a unit read once for the page says one market's currency beside
 * another's figure. A product of the default storefront, and every product while the storefronts have no money of their own, answers the platform's.
 */
final class ProductMoneyUnit
{
    public function __construct(private readonly StorefrontCurrency $currency)
    {
    }

    /** The symbol of this product's amounts. */
    public function symbolOf(object|array|null $product): string
    {
        return $this->inTheMarketOf(product: $product, callback: fn (): string => (string) getCurrencySymbol(currencyCode: getCurrencyCode()));
    }

    /** A stored amount of this product as a box shows it, which is as its form takes it back. */
    public function amountInABox(object|array|null $product, float|int|null $stored): float|int
    {
        return $this->inTheMarketOf(product: $product, callback: fn (): float|int => usdToDefaultCurrency(amount: $stored));
    }

    /**
     * The unit in the head of a column over these products, or nothing where they have several: each row names its own, and a head can only be
     * right about one of them.
     *
     * @param iterable<object|array<string, mixed>|null> $products
     */
    public function inTheHeadOver(iterable $products): string
    {
        $symbols = collect($products)->map($this->symbolOf(...))->unique();

        return $symbols->count() > 1 ? '' : '(' . ($symbols->first() ?? $this->symbolOf(product: null)) . ')';
    }

    /**
     * The unit as the seller app is told it, under the names the market list has (`SellerMarketListing`). Null says the platform's own settings
     * price this product: the figure is the platform's base amount, and the app shows it at the rate and with the symbol of its configuration.
     *
     * @return array{currency: ?string, currency_decimals: ?int}
     */
    public function forTheApp(object|array|null $product): array
    {
        $currencyCode = $this->inTheMarketOf(product: $product, callback: $this->currency->currencyCodeInForce(...));

        return ['currency' => $currencyCode, 'currency_decimals' => $currencyCode === null ? null : $this->currency->decimalsOf($currencyCode)];
    }

    /**
     * Why the amounts a seller app sent may not be stored as this product's, or null when they may.
     *
     * The app writes the amounts of a form at the rate it was told and names the currency they are in, so the name decides what the figure means.
     * An amount of a product with a money of its own is stored as it was typed, and that is right only for an app that names that money: a build
     * that has not learnt to name one shows the platform's rate over the stored figure, and what it sends is another number. A product the platform
     * prices is read at the platform's rate, as it always was, from an app that names no currency or the platform's.
     *
     * With no product the money in force for the request answers, which on the two routes that save one is the product's.
     */
    public function refusalOfAmountsSentIn(mixed $currency, object|array|null $product = null): ?string
    {
        $sent = is_string($currency) ? strtoupper(trim($currency)) : ($currency === null ? '' : null);
        $own = $this->forTheApp(product: $product)['currency'];
        $isTheProducts = $own === null
            ? $sent === '' || $sent === $this->inTheMarketOf(product: $product, callback: static fn (): string => strtoupper(getCurrencyCode()))
            : $sent === $own;

        return $isTheProducts ? null : translate('the_amounts_of_this_product_were_sent_in_another_currency');
    }

    private function inTheMarketOf(object|array|null $product, Closure $callback): mixed
    {
        return withinTheMarketOf(market: data_get($product, StorefrontCatalog::COLUMN), callback: $callback);
    }
}
