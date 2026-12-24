<?php

namespace App\Services\Payments\Bnpl;

use App\Models\PaymentGatewayAccount;
use App\Services\Payments\AccountOfTheSellingCompany;
use App\Services\Payments\GatewayCapabilityRegistry;
use App\Services\Payments\ThreeDecimalGateways;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Container\Attributes\Singleton;

/**
 * Whether a buy-now-pay-later method may be OFFERED for one order (D2-09, first criterion).
 *
 * The criterion in full: "a BNPL method is offered only where the storefront's account has it enabled for the order's
 * currency and amount range". That is six questions, and this asks them all in the order that makes a refusal
 * useful to whoever reads it:
 *
 *   1. is buy-now-pay-later switched on at all          {@see BnplMode}, `off` as it ships
 *   2. has the storefront an ACTIVE account of its own
 *      with that provider                               {@see AccountOfTheSellingCompany}, none as it ships
 *   3. has the PROVIDER confirmed this market, in this
 *      currency, for this method                        {@see GatewayCapabilityRegistry}, every cell unconfirmed
 *   4. do the provider's own limits cover this amount    {@see BnplAmountRange}, empty as it ships
 *   5. is there an adapter that speaks to the provider   {@see BnplAdapters}, one for each of the two listed
 *   6. has somebody verified it for a currency of three
 *      decimals, where the currency is one               {@see ThreeDecimalGateways}, empty as it ships
 *
 * **Where "enabled" is written down.** The account is the company's row in `payment_gateway_accounts`, and it is enabled by being active: a
 * pay-later provider sells one thing, so an account with it is an account for this method and a second flag beside `status` could only ever
 * disagree with it. What the account is enabled FOR, the currencies and the amounts, is what the provider confirmed in writing, and that is kept on
 * the same row ({@see \App\Services\Payments\GatewayAgreements}), where the register and the range read it. So the account is asked for before
 * either of them: an operator who recorded it all and left the account off is told of the account. The platform's own gateway settings are never read
 * in the account's place: a market whose company has no account with the provider has nobody the provider would pay.
 *
 * **Each one refuses on its own, and all of them must say yes.** There is no mode in which a missing answer counts as a
 * yes, which is the difference between this and the capability registry it sits on: that registry answers true for
 * everything while it is `off`, deliberately, because a default-deny register switched on with an empty table is a
 * platform that cannot take a card payment anywhere. There is no such risk here. **Nothing has ever taken a
 * buy-now-pay-later payment on this platform**, so a default of "not eligible" takes nothing away, and the registry's
 * `off` reading is therefore NOT inherited: {@see offers()} requires a positively confirmed cell whatever the
 * registry's mode. A reader who wants the registry's own answer asks the registry.
 *
 * So as this ships, `offers()` is false for every gateway, market, currency and amount, and {@see refusalFor()} says
 * which of them is missing -- which is what makes a readiness report able to name the work rather than report an
 * absence.
 */
#[Singleton]
final class BnplEligibility
{
    public const NOT_SWITCHED_ON = 'buy_now_pay_later_is_switched_off_on_this_platform';

    public const NOT_A_BNPL_GATEWAY = 'this_gateway_is_not_a_buy_now_pay_later_gateway';

    public const NO_ACCOUNT = 'this_storefront_has_no_active_account_of_its_own_with_this_gateway';

    public const NO_ADAPTER = 'no_adapter_is_registered_for_this_gateway';

    public const DECIMALS_NOT_VERIFIED = 'nobody_has_verified_this_gateway_for_a_currency_of_three_decimals';

    public function __construct(
        private readonly GatewayCapabilityRegistry $capabilities,
        private readonly BnplAmountRange $range,
        private readonly BnplMode $mode,
        private readonly AccountOfTheSellingCompany $accounts,
        private readonly BnplAdapters $adapters,
        private readonly ThreeDecimalGateways $threeDecimals,
    ) {
    }

    /**
     * May this gateway be offered for this order? False unless every question says yes.
     *
     * @param string $amount the order's amount as a decimal string, in $currency
     */
    public function offers(string $gateway, string $country, string $currency, string $amount): bool
    {
        return $this->refusalFor($gateway, $country, $currency, $amount) === null;
    }

    /**
     * Why this gateway may not be offered, or null when it may. Answered whatever the mode, so a readiness report can
     * name what is still to be obtained before anything is switched on.
     *
     * @param string|null $amount the order's amount, or null to ask about what has been set up and not about an order
     */
    public function refusalFor(string $gateway, string $country, string $currency, ?string $amount): ?string
    {
        if (!$this->mode->isOn()) {
            return self::NOT_SWITCHED_ON;
        }
        if (!in_array(strtolower($gateway), $this->mode->gateways(), true)) {
            return self::NOT_A_BNPL_GATEWAY;
        }

        if ($this->accountOf($gateway, $country) === null) {
            return self::NO_ACCOUNT;
        }

        // The registry's refusal, asked for WHATEVER its mode: see the class comment for why its `off` reading is
        // not inherited here.
        $unconfirmed = $this->capabilities->refusalFor(
            gateway: $gateway,
            country: $country,
            currency: $currency,
            method: BnplMode::METHOD,
        );

        return $unconfirmed
            ?? $this->range->refusalFor($gateway, $country, $currency, $amount)
            ?? ($this->adapters->for($gateway) === null ? self::NO_ADAPTER : null)
            // Every payment is refused on this one when it starts, whatever gateway it is with, so it is said before a customer is shown the method.
            ?? ($this->threeDecimals->mayBeHandedAnAmountIn(gateway: strtolower($gateway), currencyCode: $currency) ? null : self::DECIMALS_NOT_VERIFIED);
    }

    /**
     * The storefront's own account with this provider, in the environment paying later runs in; null where it has none that may be used. The one a
     * payment is stamped with when it starts, because the reader that stamps it is asked ({@see \App\Services\Payments\PaymentAccountBinding}).
     */
    public function accountOf(string $gateway, string $country): ?PaymentGatewayAccount
    {
        return $this->accounts->of(country: $country, gateway: $gateway, environment: $this->mode->environment());
    }

    /**
     * The gateways that may be offered for this order, in the order they were asked about.
     *
     * @param list<string> $gateways
     * @return list<string>
     */
    public function offeredOf(array $gateways, string $country, string $currency, string $amount): array
    {
        return array_values(array_filter(
            $gateways,
            fn (string $gateway): bool => $this->offers($gateway, $country, $currency, $amount),
        ));
    }

    /**
     * Every cell a readiness report has to name: one row per configured buy-now-pay-later gateway per market, with
     * the FIRST thing missing from it.
     *
     * Deliberately the first and not all of them: an operator obtains the provider's written confirmation and its
     * limits together, and a row listing both as separate work would read as twice the work it is.
     *
     * Asked with nothing, as {@see \App\Console\Commands\PaymentGatewayCheck} asks it, each market is judged in the money it trades in and for
     * no order in particular.
     *
     * @return list<array{gateway: string, country: string, currency: string, refusal: ?string}>
     */
    public function readiness(?string $currency = null, ?string $amount = null): array
    {
        $rows = [];

        foreach ($this->mode->gateways() as $gateway) {
            foreach ($this->mode->markets() as $country) {
                $asked = strtoupper($currency ?? StorefrontResolver::fromConfig()->currencyOf($country));
                $rows[] = [
                    'gateway' => $gateway,
                    'country' => $country,
                    'currency' => $asked,
                    'refusal' => $this->refusalFor($gateway, $country, $asked, $amount),
                ];
            }
        }

        return $rows;
    }
}
