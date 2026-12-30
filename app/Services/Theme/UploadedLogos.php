<?php

namespace App\Services\Theme;

use App\Services\Storefront\StorefrontResolver;
use Illuminate\Container\Attributes\Singleton;

/**
 * Which logo the website wears, and with it every letter, paper and receipt: the one its look is drawn with, or the pictures the owner uploaded under the marks of the shop.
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
        return ((int) getWebConfig(name: self::SETTING) === 1 || $this->isOfACountry()) && $this->isThere();
    }

    /**
     * Those of these pictures of the uploaded logo that may stand at the head of a letter, a paper or a receipt: none while the owner keeps his logo off the site, because what leaves the shop
     * carries the mark its site wears, and none where the logo itself is gone, whatever was kept beside it.
     *
     * @param list<mixed> $pictures as the settings hold them, the preferred one first
     * @return list<mixed>
     */
    public function onWhatLeavesTheShop(array $pictures): array
    {
        return $this->areWorn() ? $pictures : [];
    }

    /**
     * The same for a letter. Outlook on Windows draws no WebP, so the PNG of the uploaded logo comes first; it is the platform's, and a country with a logo of its own has none.
     *
     * @return list<mixed>
     */
    public function onALetter(): array
    {
        return $this->onWhatLeavesTheShop(pictures: [$this->isOfACountry() ? null : getWebConfig(name: 'company_web_logo_png'), getWebConfig(name: 'company_web_logo')]);
    }

    /**
     * The same for a paper. The company that sells signs it and not the brand of a country (F-14), so it carries the platform's logo wherever the order was placed. A PNG in a shop that never had
     * a logo for its site was put there for its papers, and they print it; so they do where the file of that logo is lost and the owner has never said yet which logo he wants shown.
     *
     * @return list<mixed>
     */
    public function onAPaper(): array
    {
        return StorefrontResolver::fromConfig()->contextOfTheMarketItStartedIn()->serve(
            callback: function (): array {
                $forTheSite = getWebConfig(name: 'company_web_logo');
                $forPapers = getWebConfig(name: 'company_web_logo_png');
                $isLost = !empty($forTheSite['key']) && !$this->isThere();
                $wasNeverAsked = getWebConfig(name: self::SETTING) === null;

                return $forTheSite === null || ($isLost && $wasNeverAsked) ? [$forPapers] : $this->onWhatLeavesTheShop(pictures: [$forPapers, $forTheSite]);
            },
        );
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

    private function isOfACountry(): bool
    {
        return array_key_exists('company_web_logo', $this->brand->overridesOf());
    }

    private function isThere(): bool
    {
        return (int) (getWebConfig(name: 'company_web_logo')['status'] ?? 0) === 200;
    }
}
