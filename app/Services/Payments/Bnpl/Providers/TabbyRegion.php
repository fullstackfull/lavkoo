<?php

namespace App\Services\Payments\Bnpl\Providers;

/**
 * Where a merchant of Tabby is. Tabby runs two platforms that know nothing of each other: a key of one is answered 401, 403 or 404 by the other, so a
 * call is made in the region of the merchant account and never tried in the second. The country of the shop or of the customer does not choose it.
 *
 * Read at docs.tabby.ai/api-reference/overview on 2027-01-01.
 */
enum TabbyRegion: string
{
    case SAUDI_ARABIA = 'sa';

    case EMIRATES = 'ae';

    public function api(): string
    {
        return 'https://api.tabby.' . $this->ending() . '/';
    }

    public function checkout(): string
    {
        return 'https://checkout.tabby.' . $this->ending() . '/';
    }

    /** Where a merchant of this region works. */
    public function country(): string
    {
        return strtoupper($this->value);
    }

    public static function ofCountry(string $country): ?self
    {
        return self::tryFrom(strtolower($country));
    }

    /** The one currency Tabby documents for a merchant of this region. */
    public function currency(): string
    {
        return match ($this) {
            self::SAUDI_ARABIA => 'SAR',
            self::EMIRATES => 'AED',
        };
    }

    /** @return array<string, string> region => the host the server calls */
    public static function hosts(): array
    {
        return array_combine(
            array_column(self::cases(), 'value'),
            array_map(static fn (self $region): string => (string) parse_url($region->api(), PHP_URL_HOST), self::cases()),
        );
    }

    private function ending(): string
    {
        return match ($this) {
            self::SAUDI_ARABIA => 'sa',
            self::EMIRATES => 'ai',
        };
    }
}
