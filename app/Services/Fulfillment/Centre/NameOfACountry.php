<?php

namespace App\Services\Fulfillment\Centre;

use App\Enums\GlobalConstant;
use App\Services\Address\AddressCountry;

/** A country known by its two letters, under its name in the language of the page. */
final class NameOfACountry
{
    public static function of(?string $code): ?string
    {
        return AddressCountry::readable(array_column(GlobalConstant::COUNTRIES, 'name', 'code')[strtoupper((string) $code)] ?? $code);
    }

    /** @return array<string, string> every country by its two letters, in the order of their names */
    public static function all(): array
    {
        return array_column(AddressCountry::inTheLanguageOfThePage(GlobalConstant::COUNTRIES), 'label', 'code');
    }
}
