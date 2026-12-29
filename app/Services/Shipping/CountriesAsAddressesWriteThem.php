<?php

namespace App\Services\Shipping;

use App\Enums\GlobalConstant;
use App\Services\Storefront\ProductCountry;
use App\Services\Storefront\StorefrontChoice;

/**
 * A shipping zone names its countries in words, and a parcel falls into it when the country of the address is written with the very same words. Addresses write
 * "Saudi Arabia" and "Syrian Arab Republic", so a zone that says "SA" or "Syria" takes no parcel at all and nothing ever said so. This says which words are right.
 */
final class CountriesAsAddressesWriteThem
{
    /** @return array<string, string> the words of an address for every market a person is given to choose from */
    public static function ofTheMarkets(): array
    {
        return self::wordsOf(markets: ProductCountry::offered());
    }

    /**
     * What a zone says, as a person reads it.
     *
     * @param list<string>|null $countries
     * @return list<array{market: ?string, name: string, isMet: bool}> `isMet` is false for words no address is written with
     */
    public static function told(?array $countries): array
    {
        $markets = array_flip(array_map(mb_strtolower(...), self::wordsOf(markets: ProductCountry::options())));
        $known = array_flip(array_map(mb_strtolower(...), array_column(GlobalConstant::COUNTRIES, 'name')));

        return array_map(static function (mixed $country) use ($markets, $known): array {
            $word = mb_strtolower(trim((string) $country));
            $market = $markets[$word] ?? null;

            return ['market' => $market, 'name' => $market === null ? (string) $country : StorefrontChoice::nameOf(country: $market), 'isMet' => isset($known[$word])];
        }, array_values($countries ?? []));
    }

    /**
     * @param list<string> $markets
     * @return array<string, string>
     */
    private static function wordsOf(array $markets): array
    {
        $names = array_column(GlobalConstant::COUNTRIES, 'name', 'code');

        return array_filter(collect($markets)->mapWithKeys(static fn (string $market): array => [$market => $names[substr($market, 0, 2)] ?? ''])->all());
    }
}
