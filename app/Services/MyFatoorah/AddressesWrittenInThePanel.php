<?php

namespace App\Services\MyFatoorah;

use App\Services\AuditLogger;
use App\Services\Storefront\HomeCountry;
use App\Services\Storefront\StorefrontCountry;
use App\Services\Storefront\StorefrontResolver;

/**
 * The addresses MyFatoorah takes real payments at, as the owner of the shop wrote them on the page of the gateway: one for each country it sells in.
 *
 * MyFatoorah gives every country a host of its own and names it in the merchant's agreement, so the person who holds the agreement writes it (the owner's decision of
 * 2026-12-30). What keeps a key safe is that an address is accepted here only when it is a host of myfatoorah.com itself, over https and with nothing after the
 * name, and that this is asked again when it is read: a row changed by hand, or a slip of the pen, sends a key to nobody else.
 *
 * A country whose address stands in `config/myfatoorah.php` keeps that one and is not asked for here.
 */
final class AddressesWrittenInThePanel
{
    private const KEPT_AS = 'live_hosts';

    private const A_HOST_OF_THE_PROVIDER = '/^(?:[a-z0-9](?:[a-z0-9-]*[a-z0-9])?\.)+myfatoorah\.com$/';

    /** The rehearsal's host takes no real payment, so it is not an answer to where real payments go. */
    private const OF_THE_REHEARSAL = 'apitest.myfatoorah.com';

    public function __construct(private readonly GatewayConfigRepository $settings, private readonly AuditLogger $audit)
    {
    }

    public function of(string $country): ?string
    {
        return self::asAnAddress(written: $this->stored()[strtoupper($country)] ?? null);
    }

    /**
     * What an owner wrote, as the address it stands for, or null when it is not one of the provider's. `https://` may be left out, and so may the slash at the end.
     */
    public static function asAnAddress(mixed $written): ?string
    {
        if (!is_string($written)) {
            return null;
        }

        $host = strtolower(trim($written));
        $host = rtrim(str_starts_with($host, 'https://') ? substr($host, 8) : $host, '/');

        return preg_match(self::A_HOST_OF_THE_PROVIDER, $host) === 1 && $host !== self::OF_THE_REHEARSAL ? 'https://' . $host : null;
    }

    /** @return array<string, string> the countries whose address is the owner's to write, and what is written for each, an empty text where nothing is */
    public function asked(): array
    {
        $markets = StorefrontResolver::fromConfig()->isEnabled() ? StorefrontCountry::served() : [];
        $asked = [];

        foreach (array_unique([HomeCountry::code(), ...$markets]) as $country) {
            if (AccountHosts::listedFor(country: $country, environment: 'live') === null) {
                $asked[$country] = (string) $this->of(country: $country);
            }
        }

        return $asked;
    }

    /** @param array<string, string|null> $addresses by country; an empty one takes the address away, and a country that is not asked for is left out */
    public function write(array $addresses): void
    {
        $before = $this->stored();
        $after = $before;

        foreach (array_intersect_key($addresses, $this->asked()) as $country => $written) {
            $after[$country] = self::asAnAddress(written: $written);
        }

        $after = array_filter($after);

        if ($after === $before) {
            return;
        }

        $this->settings->save(settings: [self::KEPT_AS => $after]);
        $this->audit->record(action: 'myfatoorah.address_changed', before: $before, after: $after);
    }

    /** @return array<string, mixed> */
    private function stored(): array
    {
        $kept = json_decode((string) ($this->settings->row()->additional_data ?? ''), true);

        return is_array($kept[self::KEPT_AS] ?? null) ? $kept[self::KEPT_AS] : [];
    }
}
