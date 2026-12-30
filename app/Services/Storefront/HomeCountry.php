<?php

namespace App\Services\Storefront;

use Illuminate\Container\Container;

/**
 * The country this shop is a shop of, read from `config/home.php`, which is the one place that names it.
 *
 * It answers for what names no country: a row written before a row could say its market, a telephone number typed without a code, a courier asked before any
 * destination is known. It does not answer for a visitor, who may be served another market ({@see StorefrontContext}), nor for an address, which says its own
 * country. A configuration cached before that file was there leaves the country the platform was written for.
 */
final class HomeCountry
{
    private const BEFORE_IT_WAS_WRITTEN_DOWN = ['country' => 'SA', 'name' => 'Saudi Arabia', 'path' => 'sa', 'currency' => 'SAR', 'capital' => ['lat' => '24.7136', 'lng' => '46.6753'], 'mobiles_begin_with' => '5', 'phone' => ['country_code' => '966', 'national_length' => 9]];

    public static function code(): string
    {
        return self::read('country');
    }

    public static function name(): string
    {
        return self::read('name');
    }

    public static function path(): string
    {
        return self::read('path');
    }

    public static function currency(): string
    {
        return self::read('currency');
    }

    /** @return array{lat: string, lng: string} */
    public static function capital(): array
    {
        return self::configured('capital') ?? self::BEFORE_IT_WAS_WRITTEN_DOWN['capital'];
    }

    /** The dialling code without a plus. */
    public static function diallingCode(): string
    {
        return (string) (self::configured('phone.country_code') ?? self::BEFORE_IT_WAS_WRITTEN_DOWN['phone']['country_code']);
    }

    /** What a mobile number of this country looks like, for the empty field one is typed into: its first digit is shown and the others are not. */
    public static function numberLike(string $hidden = 'x'): string
    {
        $length = (int) (self::configured('phone.national_length') ?? self::BEFORE_IT_WAS_WRITTEN_DOWN['phone']['national_length']);

        return self::read('mobiles_begin_with') . str_repeat($hidden, $length - 1);
    }

    /** The same number as people of this country write it among themselves, with the zero before it where they write one. */
    public static function nationalNumberLike(string $hidden = 'x'): string
    {
        return (self::configured('phone.trunk_zero') ?? true ? '0' : '') . self::numberLike($hidden);
    }

    /** Whether the shop's money is written with the number of decimals typed in the panel, instead of those the standard gives its currency. */
    public static function writesDecimalsAsTyped(): bool
    {
        return (bool) self::configured('writes_decimals_as_typed');
    }

    public static function is(string $country): bool
    {
        return strtoupper(trim($country)) === self::code();
    }

    /**
     * A list of countries the platform ships with, and this one beside them where it is not among them.
     *
     * @param list<string> $countries
     * @return list<string>
     */
    public static function with(array $countries): array
    {
        return array_values(array_unique([...$countries, self::code()]));
    }

    private static function read(string $what): string
    {
        return (string) (self::configured($what) ?? self::BEFORE_IT_WAS_WRITTEN_DOWN[$what]);
    }

    /** Null as well where no application is running: a value object that asks for the shop's country is built without one too. */
    private static function configured(string $what): mixed
    {
        return Container::getInstance()->bound('config') ? config("home.{$what}") : null;
    }
}
