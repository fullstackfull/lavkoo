<?php

namespace App\Services\Theme\Components;

use Closure;

/**
 * The other values one setting may hold beside its own: `image_market_KW` for one market, `image_app` for the customer app, `image_dark` for the dark palette,
 * `image_mobile` for a phone.
 *
 * A market's value and the app's are chosen here, by the server, so no client ever receives another market's picture. A phone's and the dark one travel with the
 * page, because one page serves every width and both palettes.
 */
final class SettingVersions
{
    public const APP = 'app';

    public const DARK = 'dark';

    public const MOBILE = 'mobile';

    private const MARKET = 'market_';

    /**
     * The suffixes a field may be stored under beside its own name.
     *
     * @param  array<string, mixed>  $field
     * @return array<int, string>
     */
    public static function of(array $field): array
    {
        return match (true) {
            !empty($field['versions']) => [self::MOBILE, self::APP, self::DARK, ...array_map(static fn (string $market): string => self::MARKET . $market, self::markets())],
            !empty($field['responsive']) => [self::APP],
            default => [],
        };
    }

    /** @return array<int, string> */
    public static function markets(): array
    {
        return CommonFields::schema()['markets']['options'];
    }

    /** The name a setting's value for one market is stored under. */
    public static function nameFor(string $key, string $market): string
    {
        return "{$key}_" . self::MARKET . $market;
    }

    /**
     * The settings as one market's website or app reads them. The market is asked for only where a setting holds a value for one.
     *
     * @param  array<string, mixed>  $settings
     * @param  array<string, array<string, mixed>>  $schema
     * @param  Closure(): ?string  $market
     * @return array<string, mixed>
     */
    public static function fold(array $settings, array $schema, Closure $market, bool $app = false): array
    {
        foreach ($schema as $key => $field) {
            foreach (self::of($field) as $version) {
                $name = "{$key}_{$version}";
                $isMarket = str_starts_with($version, self::MARKET);

                if (!array_key_exists($name, $settings) || (!$isMarket && $version !== self::APP)) {
                    continue;
                }
                if ($isMarket ? $version === self::MARKET . $market() : $app) {
                    $settings = self::replace(settings: $settings, key: $key, value: $settings[$name]);
                }
                unset($settings[$name]);
            }
        }

        return $settings;
    }

    /** One market's picture replaces the shared one at every width, and the app's replaces a phone's: the sibling would otherwise win over it on the client. */
    private static function replace(array $settings, string $key, mixed $value): array
    {
        if ($value === null || $value === '') {
            return $settings;
        }
        foreach ([$key, "{$key}_" . self::MOBILE, "{$key}_tablet"] as $name) {
            if ($name === $key || array_key_exists($name, $settings)) {
                $settings[$name] = $value;
            }
        }

        return $settings;
    }
}
