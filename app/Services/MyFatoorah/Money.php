<?php

namespace App\Services\MyFatoorah;

use App\Services\Storefront\StorefrontCurrency;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Exact comparison of two money amounts, in the smallest coin the currency they are in actually has (D2-V1, owner register item 21).
 *
 * Deliberately not `==` on floats: 150.00 read back from the database and 150.00 parsed out of JSON are not reliably the same float, and an
 * amount check that is occasionally wrong is worse than none -- it would either release orders that were underpaid or flag correct payments
 * as mismatched.
 *
 * Deliberately not bcmath either: `bccomp` needs an extension that is not guaranteed to be loaded, and a payment check that throws because
 * of a missing extension fails in the worst possible place. An amount is compared as a whole number of the currency's smallest coin, in
 * integer arithmetic, which is exact on every build of PHP.
 *
 * **WHAT WAS WRONG WITH "WHOLE HALALAS", which is what this class counted in until now.** The riyal has two decimal places, so
 * `(int) round($amount * 100)` is the riyal's own smallest coin and the sentence this docblock used to carry -- *"SAR has two decimal
 * places, so the amounts are compared as whole halalas"* -- was true of the currency it was written for. Three of the six markets price in
 * thousandths: 1 KWD is 1,000 fils, 1 BHD 1,000 fils and 1 OMR 1,000 baisa (ISO 4217, and `gcc.storefronts.currency.decimals` says so).
 * Counting a dinar in hundredths makes this comparison a **tolerance of five fils either way**: a gateway reporting 10.229 against an
 * expected 10.234 reads as EXACT, and {@see format} drops the third decimal from the mismatch message, so the one place an operator would
 * see the difference prints both sides as 10.23. MyFatoorah is a Kuwaiti gateway and its configured currency list names KWD, so the obvious
 * second market on it is the one whose amounts it rounds.
 *
 * **AND WHY THE INVOICE AMOUNT MOVES IN THE SAME STEP, under ONE switch.** `PaymentInitiationService` created every invoice with
 * `round($amount, 2)` and stored `number_format($amount, 2)`, so a basket of 10.234 KWD was charged as 10.230 -- four fils of every such
 * basket not collected, measured in `AThreeDecimalPaymentIsTruncatedWhenItStartsTest`. Widening only the comparison would make that
 * truncation visible as a FAULT: `expected_amount` of 10.23 against a `payment_requests` row of 10.234 is a drift of four fils at three
 * places, so `amountDriftedFromRequest` would refuse every dinar payment with "the payment needs a refund or a deliberate decision". The
 * two halves are one rule -- {@see \App\Services\Payments\CurrencyMinorUnit} records the same lesson for the gateway that moved before
 * this one -- so {@see asCharged} and {@see asStored} read the same switch as {@see equal}, and the invoice, the stored snapshot and the
 * check that reads it back are always at the same scale.
 *
 * **THE SWITCH SHIPS OFF** (`gcc.payments.myfatoorah_amounts_in_the_currencys_minor_unit`). This class decides what a payment is charged
 * and whether a captured payment is accepted, and changing either is the owner's to make, not a repository's: while the switch is off every
 * amount is charged at two decimals, stored at two, counted in hundredths and printed to two, for every currency there is, by the same
 * expressions as before -- `round($amount, 2)`, `number_format($amount, 2)`, `round($amount * 100)` and `number_format($units / 100, 2)`,
 * PHP's own, called rather than reproduced. {@see places} is where the switch is read, once, and every other method here asks it.
 *
 * **SAR, AED, QAR and USD do not move either way, by construction and not by argument.** Those currencies have two places, so
 * {@see minorUnits} takes the same branch for them whatever the switch says. Saudi Arabia, the United Arab Emirates and Qatar are therefore
 * unaffected by this change in both switch states, and a test that sets the switch and asserts a riyal figure is unchanged is asserting
 * which branch ran, not a coincidence.
 *
 * How many places a currency has is NOT decided here: it comes from {@see StorefrontCurrency::decimalsOf()}, the one authority on it, which
 * the provider shipments, the Odoo postings, the wallet debit, the gateway refunds and the outbound gateway amounts all read, and which
 * answers two for every currency it is not told about. An amount whose currency was not recorded is two places as well: guessing a scale
 * for money nobody wrote the currency of is how a riyal figure would be read as a dinar one.
 *
 * **Why the caller passes the currency rather than this class finding one.** There is no currency on an amount: `expected_amount` and
 * MyFatoorah's `Transaction.PaidCurrencyValue` are numbers, and the currency lives beside them on the attempt. A class that reached for a
 * "current" currency would compare a stored dinar against a captured dinar at the scale of whatever market the request happened to arrive
 * on. The parameter is nullable and REQUIRED, like its two siblings' `places()`, so that a caller with no currency to hand says so in the
 * call instead of leaving the question unasked -- an optional parameter is how the two halves of the minor-unit fix came to disagree.
 *
 * **Why this is not {@see RefundMoney} or {@see \App\Services\Payments\CurrencyMinorUnit}**, which are the same arithmetic on the same
 * authority. Each of the three answers a different question and each carries its own switch, deliberately: a refund cap rounds only
 * DOWNWARDS (rounding a ceiling up is an over-refund), an outbound gateway amount rounds HALF_UP because it is what the customer is
 * charged, and this one decides whether money already taken is accepted. Turning on any one of the three must not move the other two,
 * because approving a charging change is not approving an acceptance change; `ARefundIsExactInTheCurrencysMinorUnitTest` has asserted that
 * promise in one direction since the refund switch went in, and {@see \Tests\Feature\MyFatoorah\TheMyFatoorahAmountFollowsTheCurrencysOwnCoinTest}
 * asserts it in the other two. What they share is the float-to-decimal conversion below, which is three lines and is left copied rather
 * than extracted, because extracting it would edit two live financial classes to save ten lines and belongs in a step with its own evidence.
 *
 * **Why not exact comparison with no tolerance at all**, which is {@see \App\Services\Money\DecimalAmount} and the rule the owner settled
 * for RF-07: a provider's own formatting is outside our control, and refusing a payment over a digit finer than any coin the currency has
 * would hold a customer's money for no gain. The defect here is a tolerance TEN TIMES the smallest coin; this closes it to half of one.
 */
final class Money
{
    /** The switch. Off as it ships: every amount is compared in hundredths and printed to two decimals, exactly as it always has been. */
    public const SWITCH = 'gcc.payments.myfatoorah_amounts_in_the_currencys_minor_unit';

    /** What this comparison has always counted in, and what the riyal, the dirham and the Qatari riyal have. */
    public const TWO_PLACES = 2;

    /** The smallest coins in one unit of a two-place currency, and what a hardcoded hundred expresses. */
    private const AS_IT_ALWAYS_WAS = 100;

    /**
     * Decimals kept while a binary float is turned into an exact decimal.
     *
     * Ten, which is past what a double can carry for an amount of money, so the conversion neither invents a digit nor rounds one away
     * before the currency's own scale is applied.
     */
    private const FLOAT_DIGITS = 10;

    /**
     * What an invoice is created for: the order's amount at the smallest coin [currencyCode] has.
     *
     * HALF_UP, which is what `round()` does to a positive amount, because this is the figure the customer is CHARGED and not a cap -- the
     * over-refund guard that rounds only downwards is {@see RefundMoney}, where a ceiling is what is being computed.
     */
    public static function asCharged(string|float|int|null $amount, ?string $currencyCode): float
    {
        return round((float) $amount, self::places($currencyCode));
    }

    /** The exact text the attempt's `expected_amount` column receives, at the same places the charge was made at. */
    public static function asStored(string|float|int|null $amount, ?string $currencyCode): string
    {
        return number_format((float) $amount, self::places($currencyCode), '.', '');
    }

    /** Are two amounts the same, to the smallest coin [currencyCode] has? */
    public static function equal(string|float|int|null $left, string|float|int|null $right, ?string $currencyCode): bool
    {
        $places = self::places($currencyCode);

        return self::minorUnits($left, $places) === self::minorUnits($right, $places);
    }

    /** Normalise to a string with exactly as many decimals as [currencyCode] has, which is how an operator is shown an amount. */
    public static function format(string|float|int|null $amount, ?string $currencyCode): string
    {
        $places = self::places($currencyCode);
        $units = self::minorUnits($amount, $places);

        if ($places === self::TWO_PLACES) {
            return number_format($units / self::AS_IT_ALWAYS_WAS, self::TWO_PLACES, '.', '');
        }

        return (string) BigDecimal::ofUnscaledValue($units, $places);
    }

    /** The places an amount in this currency is counted at: the currency's own while the switch is on, two otherwise. */
    public static function places(?string $currencyCode): int
    {
        if (!self::exactHandlingIsOn()) {
            return self::TWO_PLACES;
        }

        $code = trim((string) $currencyCode);

        return $code === '' ? self::TWO_PLACES : app(StorefrontCurrency::class)->decimalsOf($code);
    }

    /**
     * The amount as a whole number of the currency's smallest coin.
     *
     * At two places this is `round()` before the integer cast, which is what this class has always done and matters for its own reason:
     * `(int) (1.15 * 100)` is 114 on a binary float, because 1.15 is stored slightly below 1.15, and that would read a correct payment as
     * one halala short. At any other number of places the same figure is reached through exact decimal arithmetic, so a third decimal is
     * neither invented by the float nor rounded away before the currency's scale is applied.
     */
    private static function minorUnits(string|float|int|null $amount, int $places): int
    {
        if ($amount === null || $amount === '') {
            return 0;
        }

        if ($places === self::TWO_PLACES) {
            return (int) round(((float) $amount) * self::AS_IT_ALWAYS_WAS);
        }

        return self::decimal($amount)->multipliedBy(10 ** $places)->toScale(0, RoundingMode::HALF_UP)->toInt();
    }

    private static function exactHandlingIsOn(): bool
    {
        return filter_var(config(self::SWITCH, false), FILTER_VALIDATE_BOOLEAN);
    }

    private static function decimal(string|float|int|null $amount): BigDecimal
    {
        return BigDecimal::of(is_float($amount)
            ? number_format($amount, self::FLOAT_DIGITS, '.', '')
            : (string) $amount);
    }
}
