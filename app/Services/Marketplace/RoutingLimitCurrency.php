<?php

namespace App\Services\Marketplace;

use App\Models\PaymentRoutingRule;
use App\Services\Storefront\StorefrontCurrency;
use App\Services\Storefront\StorefrontResolver;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Which currency the two limits of a routing rule are in, and what an order comes to beside them (d:614).
 *
 * A limit is typed on a screen that sees every country and judges the orders of one. So it says its currency: the one the shop it names trades in,
 * and the platform's own for a rule that names no shop. An order is measured in that currency, at the decimals that currency has. An order counted
 * in another one is not measured at all, because the storefronts convert nothing between them, and such a rule does not act on it: an operator who
 * wants a limit in dinars writes a rule that names the Kuwaiti shop.
 */
final class RoutingLimitCurrency
{
    /** More than a sum of money carries and fewer than a binary float gets wrong: 10.004999999999999 is an order of 10.005. */
    private const DIGITS_OF_A_FLOAT = 10;

    public function __construct(private readonly StorefrontCurrency $currencies)
    {
    }

    /** The currency a limit is typed in, for a rule that governs this shop, or for one that names none. */
    public function typedFor(?string $storefront): string
    {
        $tradesInItsOwn = $this->currencies->isEnabled() && $storefront !== null && $storefront !== StorefrontResolver::fromConfig()->defaultCountry();
        $own = $tradesInItsOwn ? $this->currencies->currencyOfSales(country: $storefront)?->code : null;

        return (string) ($own ?? $this->currencies->platformCurrencyCode());
    }

    /** What a rule's limits are in: what was recorded when they were typed, and for a rule written before that what they would be typed in. */
    public function of(PaymentRoutingRule $rule): string
    {
        return $rule->currency_code ?: $this->typedFor(storefront: $rule->storefront);
    }

    /**
     * The order's total as its customer pays it, in the currency of the rule's limits, or null when it is counted in another.
     *
     * @param float|string $amount in the currency the shop serving the request prices in, or in the one named; text is taken digit by digit
     */
    public function orderTotalFor(PaymentRoutingRule $rule, float|string $amount, ?string $currency = null): ?BigDecimal
    {
        $currency ??= (string) ($this->currencies->currencyCodeInForce() ?? $this->currencies->platformCurrencyCode());

        return strcasecmp($currency, $this->of(rule: $rule)) === 0
            ? BigDecimal::of(is_string($amount) ? $amount : number_format($amount, self::DIGITS_OF_A_FLOAT, '.', ''))->toScale($this->currencies->decimalsOf($currency), RoundingMode::HALF_UP)
            : null;
    }
}
