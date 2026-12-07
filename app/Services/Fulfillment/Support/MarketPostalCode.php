<?php

namespace App\Services\Fulfillment\Support;

/**
 * The postal code of an address, judged by the numbering plan of the market the address is in (H1-05).
 *
 * The platform has never judged a postal code in any market, Saudi Arabia included: `zip` is carried as the customer typed it and is
 * never derived from anything else ({@see \App\Services\Address\NationalAddress} and `docs/address/README.md` both say so, and that
 * stays true -- this class reads the field and never writes it). The only ZIP judgment there was belongs to the shop's
 * ZIP-restriction list, which is per shop and not per country, so an impossible code was refused by nobody.
 *
 * The rule is per market and read from `gcc.storefronts.postal_code`, which is the same shape as the per-market phone facts beside
 * it ({@see MarketPhone}), for the same reason: the length of a national postal code is a published fact, and a platform that
 * compiles one country's into its code holds every other country to it or to nothing.
 *
 * **What is a fact and what is configuration.** That Saudi Arabia and Kuwait write five digits, Oman three, and Bahrain three or
 * four is the Universal Postal Union's published addressing format for each; that **the Emirates and Qatar operate no postal code
 * at all** is the same kind of fact, and it is why their entry is null rather than a pattern nobody could satisfy. Which
 * *ranges* inside a length are allocated is not a fact that holds still -- a new district gets a code -- so no range is compiled
 * in, and an operator who has a licensed gazetteer narrows the pattern in configuration rather than in a release.
 *
 * **Two things this deliberately does not do.** It never REQUIRES a postal code: `zip` is optional on every path that writes an
 * address today, several markets have no code to give, and refusing an address for a field it never had would stop a sale. And it
 * judges nothing for a country outside the six markets -- an address in Egypt is in none of them, and guessing a foreign plan is
 * how a platform refuses a customer it has no rule for.
 */
final class MarketPostalCode
{
    /**
     * Whether a postal code is judged at all. Off as the platform ships, and off is today's behaviour in every market.
     *
     * It is a switch and not a default because turning it on refuses an address a customer can save today -- a Saudi address whose
     * `zip` holds free text, which nothing has ever stopped -- so it is adopted market by market after the stored codes have been
     * read, not on the day the code lands.
     */
    public static function enforced(): bool
    {
        return (bool) config('gcc.storefronts.postal_code.enforced', false);
    }

    /**
     * Does this postal code answer the plan of this market?
     *
     * True whenever there is nothing to judge: the switch is off, the code is empty, the country is not one of the six markets, or
     * the market operates no postal code. A caller gets a refusal only where a market's own published length is not met.
     */
    public static function answersItsMarket(?string $country, mixed $zip): bool
    {
        if (!self::enforced()) {
            return true;
        }

        $pattern = self::patternOf($country);
        $given = is_scalar($zip) ? trim((string) $zip) : '';

        if ($pattern === null || $given === '') {
            return true;
        }

        return preg_match($pattern, $given) === 1;
    }

    /** The pattern a market's postal code must match, or null when the market has none and when the country is not a market. */
    public static function patternOf(?string $country): ?string
    {
        $code = strtoupper(trim((string) $country));

        if ($code === '') {
            $code = self::defaultCountry();
        }

        if ($code === '') {
            return null;
        }

        $rules = config('gcc.storefronts.postal_code.markets');
        $pattern = is_array($rules) ? ($rules[$code] ?? null) : null;

        return is_string($pattern) && $pattern !== '' ? $pattern : null;
    }

    /**
     * The market a caller that names no country is read by: the default storefront, and NOTHING when the configuration names none.
     *
     * The sibling phone class keeps a Saudi last resort here, and this one deliberately does not, because the two answer opposite
     * ways round: a null phone rule is a REFUSAL and the shipment is held on it, so a misconfigured default would stop every
     * shipment, while a null postal pattern means there is nothing to judge and the address is accepted. Judging nothing is the
     * same answer this class already gives a country outside the six, so a platform whose default storefront is blank keeps the
     * behaviour it has today instead of having Saudi Arabia's plan applied to it from a literal written in here.
     */
    private static function defaultCountry(): string
    {
        return strtoupper(trim((string) config('gcc.storefronts.default_country')));
    }
}
