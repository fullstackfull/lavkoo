<?php

namespace App\Services\Seo;

use App\Services\Theme\PictureOfTheShop;
use App\Services\Theme\UploadedLogos;
use Illuminate\Database\Eloquent\Model;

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

    /** Whether a page without a picture of its own is shared with the logo the owner uploaded: he wrote nothing that comes before it, and the shop wears that logo. */
    public static function isTheUploadedLogo(?Model $written): bool
    {
        return $written === null && app(UploadedLogos::class)->areWorn();
    }
}
