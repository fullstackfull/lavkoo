<?php

namespace App\Services\Payments\Bnpl;

use App\Services\Payments\GatewayCapabilityRegistry;
use Illuminate\Container\Attributes\Singleton;

/**
 * Whether a buy-now-pay-later method may be OFFERED for one order (D2-09, first criterion).
 *
 * The criterion in full: "a BNPL method is offered only where the storefront's account has it enabled for the order's
 * currency and amount range". That is three questions, and this asks all three in the order that makes a refusal
 * useful to whoever reads it:
 *
 *   1. is buy-now-pay-later switched on at all          {@see BnplMode}, `off` as it ships
 *   2. has the PROVIDER confirmed this market, in this
 *      currency, for this method                        {@see GatewayCapabilityRegistry}, every cell unconfirmed
 *   3. do the provider's own limits cover this amount    {@see BnplAmountRange}, empty as it ships
 *
 * **Each one refuses on its own, and all three must say yes.** There is no mode in which a missing answer counts as a
 * yes, which is the difference between this and the capability registry it sits on: that registry answers true for
 * everything while it is `off`, deliberately, because a default-deny register switched on with an empty table is a
 * platform that cannot take a card payment anywhere. There is no such risk here. **Nothing has ever taken a
 * buy-now-pay-later payment on this platform**, so a default of "not eligible" takes nothing away, and the registry's
 * `off` reading is therefore NOT inherited: {@see offers()} requires a positively confirmed cell whatever the
 * registry's mode. A reader who wants the registry's own answer asks the registry.
 *
 * So as this ships, `offers()` is false for every gateway, market, currency and amount, and {@see refusalFor()} says
 * which of the three is missing -- which is what makes a readiness report able to name the work rather than report an
 * absence.
 */
#[Singleton]
final class BnplEligibility
{
    public const NOT_SWITCHED_ON = 'buy_now_pay_later_is_switched_off_on_this_platform';

    public const NOT_A_BNPL_GATEWAY = 'this_gateway_is_not_a_buy_now_pay_later_gateway';

    public function __construct(
        private readonly GatewayCapabilityRegistry $capabilities,
        private readonly BnplAmountRange $range,
        private readonly BnplMode $mode,
    ) {
    }

    /**
     * May this gateway be offered for this order? False unless all three questions say yes.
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
     */
    public function refusalFor(string $gateway, string $country, string $currency, string $amount): ?string
    {
        if (!$this->mode->isOn()) {
            return self::NOT_SWITCHED_ON;
        }
        if (!in_array(strtolower($gateway), $this->mode->gateways(), true)) {
            return self::NOT_A_BNPL_GATEWAY;
        }

        // The registry's refusal, asked for WHATEVER its mode: see the class comment for why its `off` reading is
        // not inherited here.
        $unconfirmed = $this->capabilities->refusalFor(
            gateway: $gateway,
            country: $country,
            currency: $currency,
            method: BnplMode::METHOD,
        );

        return $unconfirmed ?? $this->range->refusalFor($gateway, $country, $currency, $amount);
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
     * @return list<array{gateway: string, country: string, currency: string, refusal: ?string}>
     */
    public function readiness(string $currency, string $amount): array
    {
        $rows = [];

        foreach ($this->mode->gateways() as $gateway) {
            foreach ($this->mode->markets() as $country) {
                $rows[] = [
                    'gateway' => $gateway,
                    'country' => $country,
                    'currency' => strtoupper($currency),
                    'refusal' => $this->refusalFor($gateway, $country, $currency, $amount),
                ];
            }
        }

        return $rows;
    }
}
