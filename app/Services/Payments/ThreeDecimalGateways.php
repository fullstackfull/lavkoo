<?php

namespace App\Services\Payments;

use App\Services\MyFatoorah\Money;
use App\Services\Payments\Bnpl\BnplMode;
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
 * **IT DOES NOT ANSWER WHETHER THE GATEWAY'S OWN CODE WAS MOVED**, because no runtime check can: a gateway whose controller held a
 * hardcoded hundred would pass everything here and still send a tenth. No controller holds one today, and Stripe and RazorPay, which ask for
 * a last digit of zero that nothing rounds to, are still not to be listed. That half is held by
 * {@see \Tests\Unit\Architecture\NoVerifiedThreeDecimalGatewayStillCountsInHundredthsTest}, which censuses those sites and fails on a
 * verified gateway that has one.
 *
 * The LIST is read with the gateway key as given, because the two callers differ today -- the payment start canonicalises before asking and
 * the readiness check does not, passing whatever `payment_gateways()` holds -- and making the LIST agree across them is a change of
 * behaviour on the readiness path that belongs in its own step with its own evidence.
 *
 * **Which arithmetic to ask is decided on the CANONICAL key, and that is not the same decision.** A spelling cannot be allowed to choose
 * which code's scale answers for a gateway, because the two answers differ: `my_fatoorah` written into the list above, with the shared
 * count-of-coins switch on, would pass the list on the readiness path and then be judged by arithmetic MyFatoorah does not run -- a dinar
 * allowed through while MyFatoorah itself still counts hundredths, which is the exact failure this class exists to refuse. Reading the list
 * loosely costs a payment; choosing the arithmetic loosely costs a tenth of one, so only the first is left as it was.
 */
final class ThreeDecimalGateways
{
    /** The providers somebody has verified take a three-decimal currency in its own smallest coin. Empty as it ships. */
    public const SETTING = 'gcc.storefronts.currency.verified_three_decimal_gateways';

    /** What an ordinary currency has, and what a hardcoded hundred expresses. Not configuration: the definition this class is about. */
    private const TWO_PLACES = 2;

    /**
     * The gateway whose DECIMAL amount is worked out by a class of its own, and not from a count of the currency's smallest coins.
     *
     * MyFatoorah's API takes `Order.Amount` as a decimal number, so nothing on its path multiplies a charge by a hundred and
     * {@see CurrencyMinorUnit} -- which governs the gateways that are sent a count of coins, and those that are sent the same count written
     * in whole units -- never touches it. Its own scale comes from {@see Money}, behind {@see Money::SWITCH}. Asking the shared arithmetic
     * about this gateway would answer for code it does not run: an owner who approved the MyFatoorah scale and filled in the list below
     * would still be refused until they also turned on a switch that changes what OTHER gateways charge, which is the opposite of what one
     * approval should cost.
     *
     * Every spelling of it answers here, because {@see placesTheArithmeticCountsIn} canonicalises first. An earlier version of this
     * comment said an unresolved alias "falls to the shared arithmetic instead, which refuses rather than allows". That was the wrong
     * direction and it was measured, not argued: with `my_fatoorah` in the list and the shared switch ON, the shared arithmetic answers
     * THREE for a dinar, so the alias would have been ALLOWED through on arithmetic this gateway does not run.
     */
    private const ITS_OWN_ARITHMETIC = 'fatoorah';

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
            && $this->placesTheArithmeticCountsIn($gateway, $code) === $places;
    }

    /**
     * The places the arithmetic that will actually handle [gateway]'s amounts is counting [currencyCode] in, right now.
     *
     * On the CANONICAL spelling, deliberately: which code handles a gateway's money is a fact about the gateway, not about how the key
     * happened to be written, and {@see PaymentGatewayCatalog} is the one authority on the spellings of one gateway.
     */
    private function placesTheArithmeticCountsIn(string $gateway, string $currencyCode): int
    {
        return match (true) {
            PaymentGatewayCatalog::canonicalKey($gateway) === self::ITS_OWN_ARITHMETIC => Money::places($currencyCode),
            // A pay-later adapter is handed a decimal amount already at the currency's own places, and no arithmetic of this platform follows.
            app(BnplMode::class)->concerns($gateway) => $this->currencies->decimalsOf($currencyCode),
            default => CurrencyMinorUnit::places($currencyCode),
        };
    }
}
