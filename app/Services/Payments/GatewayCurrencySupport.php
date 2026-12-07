<?php

namespace App\Services\Payments;

use App\Models\Currency;

/**
 * Can this gateway take this currency? (D2-V1)
 *
 * The three places that start a gateway payment -- the checkout, the wallet top-up and an order edit's
 * due amount -- each resolved a currency the gateway would accept and then CONVERTED the amount into it.
 * A customer in a Gulf market whose gateway cannot take that market's currency was therefore charged a
 * converted amount in some other currency, and when nothing matched at all the amount went out labelled
 * USD. Nobody was told. This class is the one place that question is now asked, and the three callers
 * all read the same answer.
 *
 * SHIPS OFF. `gateway_currency_refusal` is a business setting whose shipped value is `0`: the migration
 * registers the row so an operator can find the switch at all, and never touches a value already set.
 * Every installation -- a shipped Saudi one included -- therefore behaves exactly as it does today until
 * somebody switches it on deliberately. The switch is read before anything else, so the cost of this on
 * a live payment start is one lookup in the settings cache the request has already warmed.
 *
 * SCOPED TO THE CONVERSION. An installation that prices in one currency converts nothing and so
 * substitutes nothing; the single-currency branch of all three callers charges the system default
 * currency as it stands. There is no silent substitution there to refuse, and refusing would turn a
 * working payment into a dead one, so this answers "allowed" for that money model whatever the switch
 * says.
 *
 * ONE CODE, JUDGED AND CHARGED. chargedCurrencyCode() is the only place the currency is read off the
 * request, and the three callers hand its answer BOTH to the question here and to the conversion. The
 * first round asked the question about an upper-cased code while the conversion was still given the raw
 * one, and the legacy resolver's own lookup is case-sensitive: `sar` was judged takeable as SAR and then
 * charged as KWD 31 on a cart worth SAR 375 (measured; found by Reviewer A). One code, read once, ends
 * that.
 *
 * A GATEWAY THAT DECLARES NOTHING IS NOT JUDGED. `mercadopago_pix` has a start route and no entry in
 * the declared-currency map at all, so a question asked of it refuses every currency there is and a
 * gateway an operator configured stops taking money (measured; found by both reviewers). The platform
 * has no claim about what such a gateway takes, exactly as it has none about a request that names no
 * currency, so the answer is the same: allowed, and the catalogue hole is recorded instead.
 */
final class GatewayCurrencySupport
{
    public const SETTING = 'gateway_currency_refusal';

    public function __construct(private readonly PaymentGatewayCatalog $catalog = new PaymentGatewayCatalog())
    {
    }

    /** True once an operator has switched the refusal on. Absent, empty or '0' -- the shipped state -- is off. */
    public function enabled(): bool
    {
        // is_scalar, because a settings row holding JSON would otherwise be cast to a string and take the
        // whole payment start down with it. Anything that is not the single character '1' is off.
        $value = getWebConfig(name: self::SETTING);

        return is_scalar($value) && (string) $value === '1';
    }

    /**
     * The currency this payment is being charged in: the one the question below is asked about AND the
     * one the three callers hand to the conversion, so the code judged and the code charged are one
     * string and cannot drift apart.
     *
     * SWITCHED OFF, THIS IS THE EXPRESSION THE CALLERS ALREADY HAD -- the posted field or the session,
     * untouched -- so a shipped installation reads exactly what it read before. Switched on it is
     * normalised, and a request that names no currency at all falls back to the currency the store
     * prices in by default: the shipped customer app's own checkout sends no `current_currency_code`
     * (measured against the Flutter payload; found by Reviewer A), and leaving that unjudged let the
     * resolver pick the gateway's first active declared currency and charge BDT 11,000 for a cart worth
     * SAR 375 with the refusal switched ON.
     */
    public function chargedCurrencyCode(\ArrayAccess|array $request): mixed
    {
        $named = $request['current_currency_code'] ?? session('currency_code');

        if (!$this->answers()) {
            return $named;
        }

        $code = is_scalar($named) ? strtoupper(trim((string) $named)) : '';

        return $code === '' ? $this->storeDefaultCurrencyCode() : $code;
    }

    /**
     * The gateway key this payment is judged AND charged under.
     *
     * The same trap as the currency, in the other argument: the question canonicalises an older gateway
     * spelling and the legacy resolver does not, so `my_fatoorah` with a Riyal was judged takeable --
     * fatoorah declares SAR -- and then charged in USD, because the resolver looked `my_fatoorah` up in
     * the declared-currency map, found nothing, and fell through. Switched off this is the raw key the
     * callers already passed, so a shipped installation is unmoved; switched on the question and the
     * conversion are given the same gateway.
     *
     * Only the CURRENCY LOOKUP is affected. The payment row's `payment_method` and the route the
     * customer is sent to are built from the request elsewhere and still carry the spelling they posted.
     */
    public function chargedGatewayKey(\ArrayAccess|array $request): mixed
    {
        $posted = $request['payment_method'] ?? null;

        if (!$this->answers() || !is_scalar($posted)) {
            return $posted;
        }

        return PaymentGatewayCatalog::canonicalKey(trim((string) $posted));
    }

    /**
     * The answer for a payment the customer is starting, read off the request the middleware left.
     *
     * The gateway and the currency are taken from the request HERE and nowhere else, so the question is
     * asked about exactly the currency the conversion further down is given. Reading them at each call
     * site instead would let one of the three drift and judge a currency that was never charged.
     */
    public function decideForRequest(\ArrayAccess|array $request): GatewayCurrencyDecision
    {
        $gateway = $request['payment_method'] ?? null;
        $currency = $this->chargedCurrencyCode($request);

        // A posted field can be an array, and this must never be the thing that turns that into a 500:
        // anything that is not a plain value is "no answer", which leaves the payment exactly where it
        // was before this guard existed.
        return $this->decide(
            gateway: is_scalar($gateway) ? (string) $gateway : null,
            currencyCode: is_scalar($currency) ? (string) $currency : null,
        );
    }

    /** Is there a question to answer at all -- the switch on, and a money model that converts? */
    private function answers(): bool
    {
        return $this->enabled() && getWebConfig(name: 'currency_model') === 'multi_currency';
    }

    /** The code of the currency the store prices in by default, or null if it has none to read. */
    private function storeDefaultCurrencyCode(): ?string
    {
        $code = Currency::where('id', getWebConfig(name: 'system_default_currency'))->value('code');

        return is_scalar($code) ? strtoupper(trim((string) $code)) : null;
    }

    /**
     * The code this payment is really charged in: what the legacy resolver answered, unless the catalogue makes no claim
     * about the gateway, in which case see below. The three starters read this one answer so none of them can drift.
     *
     * The gateway and the code are HANDED IN rather than read off the request again, and they are the same two values the
     * resolver above was given -- the discipline the rest of this class keeps, for the reason it gives: a second reading is
     * a second chance for the code judged and the code charged to disagree.
     */
    public function codeToCharge(mixed $gateway, mixed $currency, string $resolved): string
    {
        return $this->codeToChargeWhenTheCatalogueMakesNoClaim(
            gateway: is_scalar($gateway) ? (string) $gateway : null,
            currencyCode: is_scalar($currency) ? (string) $currency : null,
        ) ?? $resolved;
    }

    /**
     * The code to charge in when the catalogue makes NO claim about this gateway, or null when that is not the question.
     *
     * `decide()` answers "allowed" for such a gateway and says why: the platform has no declaration to contradict, and
     * refusing every currency there is would stop a gateway an operator configured from taking money. What it cannot do is
     * say what to CHARGE, and the legacy resolver answers that with a hard-coded dollar -- `getPaymentGatewayCurrencyCode()`
     * ends in `return 'USD';`, reached exactly when the declared set is empty. Measured: `mercadopago_pix` with a Saudi
     * customer is charged **USD 100 on a cart worth SAR 375** (D803). Nothing about the gateway says it takes dollars; the
     * catalogue says nothing about it at all, and a hole in a map is not a claim about a customer's money.
     *
     * So this answers the one question that IS answerable: the customer is charged in the currency the cart is priced in,
     * which needs no conversion and no claim. The store's default currency is the second answer, for a request that named
     * none. When neither is an ACTIVE row there is no rate to charge against and this answers null, which leaves the
     * resolver exactly where it was -- a dollar is a poor last resort and it is still better than a currency the store
     * cannot price.
     *
     * ONE GATEWAY, MEASURED, NOT A CLASS OF THEM: of the 39 keys with a start route, `mercadopago_pix` is the only one that
     * declares nothing, and no gateway in the shipped default list does. `GatewayRegistryConsistencyTest` holds that set.
     *
     * Dormant with the rest of this guard: it answers null while the refusal switch is off or the store prices in one
     * currency, so a shipped installation -- a Saudi one included -- reads what it read before.
     */
    public function codeToChargeWhenTheCatalogueMakesNoClaim(?string $gateway, ?string $currencyCode): ?string
    {
        $gateway = trim((string) $gateway);

        if (!$this->answers() || $gateway === '' || !$this->catalog->declaresNoCurrency(gateway: $gateway)) {
            return null;
        }

        $code = strtoupper(trim((string) $currencyCode));

        foreach ([$code, (string) $this->storeDefaultCurrencyCode()] as $candidate) {
            if ($candidate !== '' && Currency::where(['code' => $candidate, 'status' => 1])->exists()) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * The answer the checkout, the wallet top-up and an order edit's due payment all read.
     *
     * A currency is takeable when the gateway declares it AND the store still prices in it. Both halves
     * matter: a currency row an administrator has switched off has no rate anybody may charge against, so
     * a gateway declaring it does not make the charge possible -- and that is the case today's resolver
     * hid best, because it is the one that ended at a bare 'USD'.
     *
     * When no currency is named the question cannot be asked -- there is no claim about the customer's
     * money to test -- so the answer is "allowed" and the legacy resolver decides as it always has.
     */
    public function decide(?string $gateway, ?string $currencyCode): GatewayCurrencyDecision
    {
        $gateway = trim((string) $gateway);
        $code = strtoupper(trim((string) $currencyCode));

        if (!$this->enabled() || $gateway === '' || getWebConfig(name: 'currency_model') !== 'multi_currency') {
            return GatewayCurrencyDecision::allow(gateway: $gateway, currencyCode: $code === '' ? null : $code);
        }

        // NOBODY HAS NAMED A CURRENCY, and the second of D803's two fallbacks is here. The request named none -- the shipped
        // customer app's checkout sends no `current_currency_code` -- and `chargedCurrencyCode()` had none to put in its place
        // either, because `system_default_currency` points at no row: a store that cannot say what it prices in. Left alone,
        // the legacy resolver answers that question with the gateway's FIRST ACTIVE DECLARED CURRENCY, by row order, and
        // charged BDT 11,000 for a cart worth SAR 375 (measured). That is money moving at a figure no operator and no
        // customer ever decided, which is the one thing this guard exists to stop, so the payment is refused instead -- the
        // same answer the conversion guard gives for the same reason ({@see \App\Services\Payments\CheckoutCurrency}).
        //
        // Only when the store names NO row: a store that does price in something and a caller that handed in no code is not
        // a payment path -- the three starters all read `chargedCurrencyCode()`, which would have supplied that default --
        // and refusing there would be this class answering a question it was never asked.
        if ($code === '') {
            return $this->storeDefaultCurrencyCode() === null
                ? GatewayCurrencyDecision::refuse(gateway: $gateway, currencyCode: null, reason: GatewayCurrencyDecision::NO_CURRENCY_TO_CHARGE_IN)
                : GatewayCurrencyDecision::allow(gateway: $gateway, currencyCode: null);
        }

        // A gateway with no entry in the declared-currency map makes no claim this can test, so there is
        // no claim to contradict. Judging it anyway refuses every currency there is.
        //
        // What still has to hold is that the payment is charged in SOMETHING somebody decided, and the rule that answers
        // that for such a gateway is the one asked here, so the decision and the charge cannot disagree: the currency the
        // cart is priced in, else the store's own default, and NOTHING when neither is an active row. Nothing means the
        // legacy resolver has the last word, and for an empty declared set its last word is the bare `return 'USD';` --
        // D803's first fallback, charging a cart worth SAR 375 as USD 100. A currency the store cannot price is not a
        // currency it can be paid in, whatever the gateway would have accepted, so that payment is refused rather than
        // converted into dollars nobody chose.
        if ($this->catalog->declaresNoCurrency(gateway: $gateway)) {
            return $this->codeToChargeWhenTheCatalogueMakesNoClaim(gateway: $gateway, currencyCode: $code) === null
                ? GatewayCurrencyDecision::refuse(gateway: $gateway, currencyCode: $code, reason: GatewayCurrencyDecision::NO_CURRENCY_TO_CHARGE_IN)
                : GatewayCurrencyDecision::allow(gateway: $gateway, currencyCode: $code);
        }

        if (!$this->catalog->declaresCurrency(gateway: $gateway, currencyCode: $code)) {
            return GatewayCurrencyDecision::refuse(gateway: $gateway, currencyCode: $code, reason: GatewayCurrencyDecision::NOT_DECLARED);
        }

        if (!Currency::where(['code' => $code, 'status' => 1])->exists()) {
            return GatewayCurrencyDecision::refuse(gateway: $gateway, currencyCode: $code, reason: GatewayCurrencyDecision::CURRENCY_INACTIVE);
        }

        return GatewayCurrencyDecision::allow(gateway: $gateway, currencyCode: $code);
    }
}
