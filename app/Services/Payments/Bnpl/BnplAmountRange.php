<?php

namespace App\Services\Payments\Bnpl;

use App\Services\Storefront\StorefrontCountry;
use Brick\Math\BigDecimal;
use Illuminate\Container\Attributes\Singleton;

/**
 * The amount range a buy-now-pay-later provider will take, per market and per currency (D2-09).
 *
 * The criterion is "a BNPL method is offered only where the storefront's account has it enabled for the order's
 * CURRENCY AND AMOUNT RANGE". The currency half is {@see \App\Services\Payments\GatewayCapabilityRegistry}, which has
 * listed Tabby and Tamara unconfirmed in all six markets since `BnplIsListedUnconfirmedTest`. **The amount-range half
 * had no mechanism at all**, and that is what this is.
 *
 * Every instalment provider has a floor and a ceiling, they differ per market and per currency, and they are the
 * provider's own figures -- which is why the register's cells wait on the owner's Q-33. So this ships EMPTY, and an
 * empty range is **not eligible** rather than unbounded:
 *
 *   `config('gcc.payments.bnpl.amount_ranges')` => []
 *
 * That direction is the whole point. An absent range read as "any amount" would mean the first operator to confirm a
 * provider's market in the register accidentally offered instalments on a 2-riyal order and on a 200,000-riyal one,
 * because nobody had written the limits down yet. An absent range read as "not eligible" means the limits are a thing
 * somebody has to obtain, exactly as the confirmation is, and {@see refusalFor()} names which of the two is missing.
 *
 * It decides nothing about currencies: a range is stored per currency and a currency the range does not name is
 * refused by that absence, so a provider confirmed for a market in riyals does not become eligible in dinars here.
 */
#[Singleton]
final class BnplAmountRange
{
    public const NO_RANGE = 'no_amount_range_is_recorded_for_this_gateway_in_this_market';

    public const NO_RANGE_FOR_CURRENCY = 'the_recorded_range_names_no_limits_in_this_currency';

    public const BELOW_MINIMUM = 'the_amount_is_below_the_recorded_minimum';

    public const ABOVE_MAXIMUM = 'the_amount_is_above_the_recorded_maximum';

    public const UNREADABLE = 'the_recorded_range_cannot_be_read_as_two_amounts';

    /**
     * Does the recorded range cover this amount? Anything it does not positively cover is false.
     *
     * @param string $amount the order's amount, as a decimal string: a float of a three-decimal dinar is not the amount
     */
    public function covers(string $gateway, string $country, string $currency, string $amount): bool
    {
        return $this->refusalFor($gateway, $country, $currency, $amount) === null;
    }

    /** Why this amount is not covered, or null when it is. Asked without an amount: why the record could cover none, or null when it is complete. */
    public function refusalFor(string $gateway, string $country, string $currency, ?string $amount): ?string
    {
        $limits = $this->limitsFor($gateway, $country, $currency);
        if (is_string($limits)) {
            return $limits;
        }
        if ($amount === null) {
            return null;
        }

        [$minimum, $maximum] = $limits;
        $asked = BigDecimal::of($amount);

        return match (true) {
            $asked->isLessThan($minimum) => self::BELOW_MINIMUM,
            $asked->isGreaterThan($maximum) => self::ABOVE_MAXIMUM,
            default => null,
        };
    }

    /**
     * The recorded minimum and maximum, or the refusal that stands in their place.
     *
     * @return array{0: BigDecimal, 1: BigDecimal}|string
     */
    private function limitsFor(string $gateway, string $country, string $currency): array|string
    {
        $ranges = (array) config('gcc.payments.bnpl.amount_ranges', []);
        $market = $ranges[strtolower($gateway)][StorefrontCountry::of($country)] ?? null;
        if (!is_array($market) || $market === []) {
            return self::NO_RANGE;
        }

        $limits = $market[strtoupper($currency)] ?? null;
        if (!is_array($limits)) {
            return self::NO_RANGE_FOR_CURRENCY;
        }

        $minimum = $limits['minimum'] ?? null;
        $maximum = $limits['maximum'] ?? null;
        if (!is_numeric($minimum) || !is_numeric($maximum)) {
            return self::UNREADABLE;
        }

        // A range whose floor is above its ceiling covers nothing and is a typo, not an exclusion of everything:
        // it is reported as unreadable so that an operator is told, rather than silently refusing every order.
        $floor = BigDecimal::of((string) $minimum);
        $ceiling = BigDecimal::of((string) $maximum);

        return $floor->isGreaterThan($ceiling) ? self::UNREADABLE : [$floor, $ceiling];
    }

    /**
     * Every market and currency this gateway has limits recorded for, for the readiness report that names what an
     * operator still has to obtain.
     *
     * @return array<string, list<string>> market => the currencies its range names
     */
    public function recordedMarketsOf(string $gateway): array
    {
        $markets = (array) (config('gcc.payments.bnpl.amount_ranges', [])[strtolower($gateway)] ?? []);
        $recorded = [];

        foreach ($markets as $country => $currencies) {
            if (is_array($currencies) && $currencies !== []) {
                $recorded[strtoupper((string) $country)] = array_map('strval', array_keys($currencies));
            }
        }

        ksort($recorded);

        return $recorded;
    }
}
