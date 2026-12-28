<?php

namespace App\Services\Catalog;

/**
 * The film of a product is a YouTube film and nothing else.
 *
 * Its address stands in a frame on the page of the product and in the panels, and it comes from two forms, an import file and the seller API. So it is read here,
 * where it is printed as well as where it is typed: a foreign host, or an address that only mentions YouTube somewhere, is no film.
 */
final class FilmOfAProduct
{
    private const A_FILM = '#^(?:https?:)?(?://)?(?:www\.|m\.)?(youtube(?:-nocookie)?\.com)/embed/([\w-]+)(\?[\w\-=&%.;]*)?$#i';

    /** The address a frame may open, always over https, or null where it is none. */
    public static function addressOf(?string $given): ?string
    {
        if (preg_match(self::A_FILM, trim((string) $given), $found) !== 1) {
            return null;
        }

        return 'https://www.' . strtolower($found[1]) . '/embed/' . $found[2] . ($found[3] ?? '');
    }
}
