<?php

namespace App\Services\Theme\Components;

use App\Services\Storefront\StorefrontChoice;
use App\Services\Storefront\StorefrontResolver;

/**
 * The markets the editor of a theme asks about.
 *
 * A shop that sells in one country is asked about none: a tick for another one would hide the section from everybody, and a picture for it would be seen by nobody.
 * What a section or a card says about a market already is obeyed as ever, so it stays on the form, where it can be taken away.
 */
final class MarketsAsked
{
    /** @return array<int, string> the markets a section may be kept for */
    public static function toShowASectionIn(?string $ticked): array
    {
        $storefronts = StorefrontResolver::fromConfig();
        if ($storefronts->isEnabled()) {
            return SettingVersions::markets();
        }

        $elsewhere = array_filter(explode(',', (string) $ticked), StorefrontChoice::isTold(...));

        return $elsewhere === [] ? [] : array_values(array_intersect(SettingVersions::markets(), [$storefronts->defaultCountry(), ...$elsewhere]));
    }

    /**
     * @param  array<string, mixed>  $settings  what the section or the card holds
     * @return array<int, string> the markets one of its settings may hold a value of its own for
     */
    public static function toGiveAValueOfTheirOwn(string $key, array $settings): array
    {
        return StorefrontResolver::fromConfig()->isEnabled()
            ? SettingVersions::markets()
            : array_values(array_filter(SettingVersions::markets(), static fn (string $market): bool => !empty($settings[SettingVersions::nameFor(key: $key, market: $market)])));
    }
}
