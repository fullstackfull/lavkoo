<?php

namespace App\Services\Payments;

use App\Services\Storefront\StorefrontCurrency;

/**
 * May a gateway be handed an amount in a currency that has more than two decimal places? (D2-V1)
 *
 * A gateway is told an integer number of a currency's smallest coin, and the SENDER has to know how many of those make one unit. Nearly
 * every outbound amount on this platform multiplies by a hardcoded hundred, which is right for the riyal, the dirham, the Qatari riyal and
 * the dollar and wrong by a factor of ten for the dinar of Kuwait, the dinar of Bahrain and the rial of Oman: 10.234 KWD sent as
 * `round(10.234 * 100)` is 1,023 fils, so the customer is charged 1.023 dinars for a basket of 10.234 and the shop collects a tenth of what
 * it sold. {@see CurrencyMinorUnit} is the arithmetic that gets it right, and the gateways it has been wired into are the only ones that do.
 *
 * So a three-decimal currency goes only to a gateway somebody has VERIFIED for one -- `gcc.storefronts.currency.verified_three_decimal_gateways`,
 * empty as it ships -- and that list is a claim about a PROVIDER: that this provider's API takes the dinar in fils, which is a fact about
 * their API and not something a repository may infer. Stripe is the measured reason the list is a list and not a guess: its three-decimal
 * currencies must be sent in the smallest unit ROUNDED TO A MULTIPLE OF TEN, so even ×1000 would be wrong there.
 *
 * **WHY THIS IS A CLASS AND NOT THE EXPRESSION IT REPLACES.** Two places asked this question --
 * {@see \App\Services\Storefront\GatewayCurrencyPolicy::hasUsableDecimals} at the start of a payment and
 * {@see StorefrontPaymentReadiness::canTake} when a market is judged ready -- and each held its own copy of
 * `decimalsOf($currency) === 2 || in_array($gateway, config(...))`. One rule in two copies is how the two halves of the minor-unit fix
 * came to disagree in the first place.
 *
 * **AND IT ADDS THE CONJUNCT THE TWO COPIES WERE MISSING, which is the point of gathering them.** Being verified was enough on its own,
 * and it is not: `CurrencyMinorUnit` ships behind its own switch (`gcc.payments.amount_in_the_currencys_minor_unit`), and while that switch
 * is off `CurrencyMinorUnit::of()` is `round($amount * 100)` for every currency there is -- the gateway it was wired into included. Verify a
 * gateway for the dinar while the arithmetic switch is off and the dinar payment is allowed through and charged at a tenth: two independent
 * config rows, nothing requiring them to agree, and the money gone. So the question is asked of the arithmetic as well as of the list, by
 * comparing the places the arithmetic is actually counting in against the places the currency has. Today the list is empty, so this changes
 * no answer anywhere; what it changes is what happens on the day somebody fills it in.
 *
 * **IT DOES NOT ANSWER WHETHER THE GATEWAY'S OWN CODE WAS MOVED**, because no runtime check can: four gateway controllers still hold a
 * hardcoded hundred (Bkash, Paystack, RazorPay and Stripe, seven sites), and a gateway of that set put into the verified list would pass
 * everything here and still send a tenth. That half is held by
 * {@see \Tests\Unit\Architecture\NoVerifiedThreeDecimalGatewayStillCountsInHundredthsTest}, which censuses those sites and fails on a
 * verified gateway that has one.
 *
 * The gateway key is taken AS GIVEN and no alias is resolved here, because the two callers differ today -- the payment start canonicalises
 * before asking and the readiness check does not -- and making them agree is a change of behaviour on the readiness path that belongs in its
 * own step with its own evidence.
 */
final class ThreeDecimalGateways
{
    /** The providers somebody has verified take a three-decimal currency in its own smallest coin. Empty as it ships. */
    public const SETTING = 'gcc.storefronts.currency.verified_three_decimal_gateways';

    /** What an ordinary currency has, and what a hardcoded hundred expresses. Not configuration: the definition this class is about. */
    private const TWO_PLACES = 2;

    public function __construct(private readonly StorefrontCurrency $currencies)
    {
    }

    /**
     * Whether an amount in [currencyCode] may be handed to [gateway], as far as the SCALE of that amount goes.
     *
     * True for every currency with two places, whatever the list says, because a hundred is their own answer and nothing about them turns
     * on this. For a currency with more places: only a verified gateway, and only while the arithmetic is counting that currency in its own
     * places rather than in hundredths.
     */
    public function mayBeHandedAnAmountIn(string $gateway, string $currencyCode): bool
    {
        $code = strtoupper(trim($currencyCode));
        $places = $this->currencies->decimalsOf($code);

        if ($places === self::TWO_PLACES) {
            return true;
        }

        return in_array($gateway, (array) config(self::SETTING), true)
            && CurrencyMinorUnit::places($code) === $places;
    }
}
