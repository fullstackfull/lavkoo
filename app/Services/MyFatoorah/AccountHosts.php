<?php

namespace App\Services\MyFatoorah;

/**
 * The one host an account is called on: what `myfatoorah.account_hosts` lists for its country and its environment, and for real payments of a country the
 * list does not answer for, what the owner wrote on the page of the gateway ({@see AddressesWrittenInThePanel}).
 *
 * MyFatoorah serves each country from a host of its own, and a key goes to the host of its own country or nowhere. This is a security gate. The list is read
 * from the configuration file, and an address from the panel counts only while it is a host of myfatoorah.com itself, so no row can send a key to somebody else.
 * Asked twice on purpose -- when the connection is built, so a country with nothing listed is refused with a reason, and by
 * MyFatoorahClient at the last point before the key leaves this server.
 */
final class AccountHosts
{
    /** Where this country's account is called in this environment, or null when no host is listed for the two. */
    public static function baseUrlFor(?string $country, string $environment): ?string
    {
        return self::listedFor(country: $country, environment: $environment)
            ?? ($environment === 'live' && trim((string) $country) !== '' ? app(AddressesWrittenInThePanel::class)->of(country: trim((string) $country)) : null);
    }

    /** What the configuration file lists, whatever the owner wrote. */
    public static function listedFor(?string $country, string $environment): ?string
    {
        $listed = ((array) config('myfatoorah.account_hosts', []))[strtoupper(trim((string) $country))][$environment] ?? null;

        if (!is_string($listed) || parse_url($listed, PHP_URL_SCHEME) !== 'https' || !is_string(parse_url($listed, PHP_URL_HOST))) {
            return null;
        }

        return rtrim($listed, '/');
    }

    /** Is this address on the host listed for that country and environment? */
    public static function lists(string $url, ?string $country, string $environment): bool
    {
        $baseUrl = self::baseUrlFor(country: $country, environment: $environment);

        return $baseUrl !== null && str_starts_with($url, $baseUrl . '/');
    }
}
