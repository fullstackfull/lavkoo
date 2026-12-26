<?php

namespace App\Services\Markets;

use App\Models\Market;
use App\Services\Storefront\StorefrontCountry;

/**
 * The markets the configuration file describes, in the words of the register: what an import writes, and what a row of the register is compared with. It is
 * read from the file each time and names no country, so an installation that ships with five markets, or with seven, is answered with its own.
 */
final class ShippedMarkets
{
    public function __construct(private readonly MarketRegister $register)
    {
    }

    /** @return array<string, array<string, mixed>> the entries of the file, by code */
    public function all(): array
    {
        return $this->register->shippedStorefronts();
    }

    /** @return array<string, mixed> the attributes of the row that says what the file says of this market */
    public function rowOf(string $code): array
    {
        return $this->register->withoutTheRegister(static function () use ($code): array {
            $entry = config('gcc.storefronts.countries')[$code];
            $country = StorefrontCountry::of($code);
            $phone = config('gcc.storefronts.phone')[$country] ?? null;

            return [
                'code' => $code,
                'country' => $country,
                'path' => $entry['path'],
                'currency' => $entry['currency'],
                'decimals' => (int) (config('gcc.storefronts.currency.decimals')[$entry['currency']] ?? MarketRules::DECIMALS_OF_MOST_CURRENCIES),
                'name' => $entry['name'] ?? $code,
                'names' => null,
                'timezone' => $entry['timezone'] ?? config('app.timezone'),
                'default_language' => config('gcc.storefronts.language.by_country')[$code] ?? null,
                'languages' => config('gcc.storefronts.language.lists_by_country')[$code] ?? null,
                'phone' => is_array($phone) ? $phone : null,
                'postal_code_pattern' => config('gcc.storefronts.postal_code.markets')[$country] ?? null,
                'address_places' => null,
            ];
        });
    }

    /**
     * What a row says otherwise than the file, by field. A field the row may change is told as a change; one it may not is a contradiction, and the file is what
     * is in force.
     *
     * @return array<string, array{file: mixed, row: mixed, is_a_contradiction: bool}>
     */
    public function differencesOf(Market $market): array
    {
        $file = $this->flat($this->rowOf(code: (string) $market->code));
        $row = $this->flat(array_intersect_key($market->attributesToArray(), $this->rowOf(code: (string) $market->code)));
        $differences = [];

        foreach ($file as $field => $said) {
            if ($said !== ($row[$field] ?? null)) {
                $differences[$field] = ['file' => $said, 'row' => $row[$field] ?? null, 'is_a_contradiction' => !in_array($field, MarketRules::CHANGED_ON_A_SHIPPED_MARKET, true)];
            }
        }

        return $differences;
    }

    /**
     * @param array<string, mixed> $attributes
     * @return array<string, mixed>
     */
    private function flat(array $attributes): array
    {
        $phone = $attributes['phone'] ?? null;
        unset($attributes['phone']);

        foreach (['country_code', 'national_length', 'trunk_zero', 'pattern'] as $part) {
            $attributes["phone.{$part}"] = $phone[$part] ?? null;
        }

        return $attributes;
    }
}
