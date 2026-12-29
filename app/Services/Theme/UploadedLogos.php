<?php

namespace App\Services\Theme;

use Illuminate\Container\Attributes\Singleton;

/**
 * Which logo the website wears: the one its look is drawn with, or the pictures the owner uploaded under the marks of the shop.
 *
 * The drawn one is worn until the owner says otherwise. A country that was given a logo of its own wears that one: whoever writes it down means it to be seen.
 *
 * A picture is one, and the site has a day and a night. The panel asks for the logo of the foot "on a dark ground, so choose a light one", so that is the picture every
 * dark ground shows, and the one of the head is for the light ones.
 */
#[Singleton]
final readonly class UploadedLogos
{
    public const SETTING = 'website_wears_the_uploaded_logos';

    public function __construct(private StorefrontBrand $brand)
    {
    }

    /** Said by the owner, or by a country's own record, and there to be shown: a file that is gone leaves the drawn logo in its place. */
    public function areWorn(): bool
    {
        $isAskedFor = (int) getWebConfig(name: self::SETTING) === 1 || array_key_exists('company_web_logo', $this->brand->overridesOf());

        return $isAskedFor && (int) (getWebConfig(name: 'company_web_logo')['status'] ?? 0) === 200;
    }

    /**
     * The two pictures of one place: for a light ground, and for a dark one.
     *
     * @param array<string, mixed> $webConfig the settings every view of the site is given, dressed for the country in force
     * @return array{light: string, dark: string}
     */
    public function pictures(array $webConfig, bool $isForAPhone = false): array
    {
        $onLight = $isForAPhone && !empty($webConfig['mob_logo']['path']) ? 'mob_logo' : 'web_logo';

        return [
            'light' => getStorageImages(path: $webConfig[$onLight] ?? null, type: 'logo'),
            'dark' => getStorageImages(path: $webConfig[empty($webConfig['footer_logo']['path']) ? $onLight : 'footer_logo'] ?? null, type: 'logo'),
        ];
    }
}
