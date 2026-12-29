<?php

namespace App\Services\Seo;

use App\Services\Theme\StorefrontBrand;
use App\Services\Theme\UploadedLogos;

/** The picture a page is shared with: the first of its own that is really there, else the one of the shop. */
final class PictureOnASharedLink
{
    /** Drawn for shared links, where the look of the shop has one. */
    private const OF_THE_LOOK = 'assets/lavkoo/brand/share-1200x630.png';

    /** @param array{path?: string|null}|null ...$ofThePage the best first */
    public static function firstOf(?array ...$ofThePage): string
    {
        foreach ($ofThePage as $picture) {
            if (!empty($picture['path'])) {
                return $picture['path'];
            }
        }

        return self::ofTheShop();
    }

    private static function ofTheShop(): string
    {
        if (is_file(public_path(self::OF_THE_LOOK)) && !app(UploadedLogos::class)->areWorn()) {
            return dynamicAsset(path: 'public/' . self::OF_THE_LOOK);
        }

        return app(StorefrontBrand::class)->of(field: 'company_web_logo')['path'] ?? '';
    }
}
