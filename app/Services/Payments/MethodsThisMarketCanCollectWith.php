<?php

namespace App\Services\Payments;

use App\Services\Storefront\GatewayCurrencyPolicy;
use App\Services\Storefront\StorefrontCatalog;
use App\Services\Storefront\StorefrontContext;
use App\Services\Storefront\StorefrontCurrency;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Support\Collection;

/**
 * Of the payment methods a screen is about to offer, the ones the shop can ACTUALLY collect this market's money with (GCC-05, J-09.4, D2-05).
 *
 * Two questions, asked of every list rather than of one payment:
 *
 *   - can the GATEWAY take this market's currency at all ({@see GatewayCurrencyPolicy::accepts})? That is the boolean form of the question
 *     `Payment::generate_link()` asks the instant a payment starts, so a method a list offers is a method that would be let through, and a
 *     method a list hides is one the customer would have met a refusal on AFTER choosing it;
 *   - has the MERCHANT's own account with that provider been confirmed live in this market, in this currency
 *     ({@see GatewayCapabilityRegistry::confirms})? A gateway's currency list says what the gateway can do in general and nothing about
 *     whether this shop can collect in Kuwait. The market's readiness check already asks exactly this
 *     ({@see \App\Services\Payments\StorefrontPaymentReadiness::anEligibleGateway}), so a screen offering an unconfirmed method was
 *     offering one the platform already knew it could not take a payment through.
 *
 * It exists as one service because two screens ask it: the customer app's `storefront_payment_methods` and the website's payment page. The
 * same rule written twice drifts, and the one that drifts is whichever screen nobody is looking at -- this programme has already paid for
 * that shape twice (a cross-border refusal in one of three checkouts; a capability register only a report consulted).
 *
 * Deliberately NOT asked here: the routing RULES, which are `PaymentRoutingService`'s and need the amount and the destination each screen
 * knows for itself; and the market's LEGAL ENTITY, because a market whose gateway account is filed under another company is read as having
 * no account of its own and the payment goes through the platform's settings, which is the owner's open decision rather than a rule.
 *
 * Dormant on every installation today, on both counts: the currency policy refuses nothing while no storefront trades in its own money, and
 * the capability register refuses nothing while its mode ships `off`.
 */
#[Singleton]
final class MethodsThisMarketCanCollectWith
{
    public function __construct(
        private readonly GatewayCurrencyPolicy $policy,
        private readonly GatewayCapabilityRegistry $capabilities,
        private readonly StorefrontCurrency $currency,
    ) {
    }

    /**
     * @param Collection<int, object> $methods the gateway rows a screen is about to show, in the order it would show them
     * @return Collection<int, object> the same rows, re-keyed, without the ones this market cannot collect with
     */
    public function keep(Collection $methods): Collection
    {
        $currencyCode = (string) ($this->currency->currencyCodeInForce() ?? '');
        $country = $this->marketCollectingTheMoney();

        return $methods
            ->filter(fn (object $method): bool => $this->policy->accepts(gateway: $this->codeOf($method), currencyCode: $currencyCode))
            // The currency is passed only when this request knows one: a market whose own currency is not in force has nothing for the
            // register to compare, and asking against an empty string would refuse every confirmed cell there is.
            ->filter(fn (object $method): bool => $this->capabilities->confirms(
                gateway: $this->codeOf($method),
                country: $country,
                currency: $currencyCode === '' ? null : $currencyCode,
            ))
            ->values();
    }

    /**
     * The market the money is collected IN, which is the storefront being shopped and not the order's destination: a Kuwaiti customer
     * having goods delivered to Riyadh still pays Kuwait's company in dinars. The destination is the routing rules' business.
     *
     * `StorefrontCatalog::country()` first, because it is the reader that falls back to resolving the REQUEST -- which is where a customer
     * app's `X-Storefront` header is, on a route that binds no storefront context. Asking the bound context alone would answer the default
     * market for every market, which is the trap this platform has paid for before.
     */
    private function marketCollectingTheMoney(): string
    {
        return (string) (StorefrontCatalog::country() ?? StorefrontContext::current()->country);
    }

    private function codeOf(object $method): string
    {
        return (string) ($method->key_name ?? '');
    }
}
