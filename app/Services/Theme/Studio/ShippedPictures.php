<?php

namespace App\Services\Theme\Studio;

/**
 * Where the pictures that came with the themes are served from. A host may point its domain at `public/` or at the folder above it, and the same file then has
 * two addresses. A design keeps the address it was drawn with, and a design is carried from one host to another, so an address is made right when it is read.
 */
final class ShippedPictures
{
    private const FOLDER = '/assets/lavkoo/';

    /** @param  string  $path  below `public/`, with the slash before it */
    public static function address(string $path): string
    {
        return (DOMAIN_POINTED_DIRECTORY == 'public' ? '' : '/public') . $path;
    }

    /** What a design holds, with every address of such a picture as this host serves it. */
    public static function servedIn(mixed $held): mixed
    {
        if (is_array($held)) {
            return array_map(self::servedIn(...), $held);
        }

        return is_string($held) && str_contains($held, self::FOLDER)
            ? preg_replace('~(?:/public)?' . self::FOLDER . '~', self::address(path: self::FOLDER), $held)
            : $held;
    }
}
