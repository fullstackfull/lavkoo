<?php

namespace App\Services\Theme;

/**
 * A picture of the shop for a place outside its pages, such as a link that is shared or a notice of the browser: the one its look is drawn with, or the one the
 * owner uploaded where he wears a logo of his own or the look has none.
 */
final readonly class PictureOfTheShop
{
    private const DRAWN_WITH_THE_LOOK = 'assets/lavkoo/brand/';

    public function __construct(private UploadedLogos $logos, private StorefrontBrand $brand)
    {
    }

    /** Its address, or nothing where there is neither. */
    public function drawnAs(string $file, string $orUploadedAs): string
    {
        if (is_file(public_path(self::DRAWN_WITH_THE_LOOK . $file)) && !$this->logos->areWorn()) {
            return dynamicAsset(path: 'public/' . self::DRAWN_WITH_THE_LOOK . $file);
        }

        return $this->brand->of(field: $orUploadedAs)['path'] ?? '';
    }
}
