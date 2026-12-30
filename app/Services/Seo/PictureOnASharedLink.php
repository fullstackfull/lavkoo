<?php

namespace App\Services\Seo;

use App\Services\Theme\PictureOfTheShop;

/** The picture a page is shared with: the first of its own that is really there, else the one of the shop. */
final class PictureOnASharedLink
{
    /** @param array{path?: string|null}|null ...$ofThePage the best first */
    public static function firstOf(?array ...$ofThePage): string
    {
        foreach ($ofThePage as $picture) {
            if (!empty($picture['path'])) {
                return $picture['path'];
            }
        }

        return app(PictureOfTheShop::class)->drawnAs(file: 'share-1200x630.png', orUploadedAs: 'company_web_logo');
    }
}
