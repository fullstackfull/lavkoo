<?php

namespace App\Utils;

use Illuminate\Support\Facades\App;

/**
 * Which kind of request is running, decided on the segments of its path and nowhere else.
 *
 * A substring test on the address (the scheme and host included) takes a store installed in /vendor-store, a host called api.example.com,
 * a product called api-gadget or a page such as /vendor-shop for the panel or the API. Request::is() is anchored, but it matches a regular
 * expression with the u flag against the decoded path, which fails for a path that is not valid UTF-8 (/admin/search/caf%E9) and then
 * matches nothing. Splitting the decoded path into segments does neither.
 */
class RequestArea
{
    /** The first segment of every panel. */
    public const PANEL_ROOTS = ['admin', 'seller', 'vendor'];

    /** The versions of the API under /api that the seller apps use. The customer API, /api/v1, is not among them. */
    public const SELLER_API_VERSIONS = ['v2', 'v3'];

    /** Pages under a panel's address that are drawn with the storefront layout: a shop's registration, and a draft of the blog as its reader will see it. */
    private const DRAWN_AS_THE_STOREFRONT = [['vendor', 'auth', 'registration'], ['admin', 'blog', 'draft-preview']];

    /** The panels and the seller APIs: what they show is for the people who run the store, so it is not limited to what a shopper may see. */
    public static function isPanel(): bool
    {
        $segments = request()->segments();

        if (in_array(needle: array_slice(array: $segments, offset: 0, length: 3), haystack: self::DRAWN_AS_THE_STOREFRONT, strict: true)) {
            return false;
        }

        $root = $segments[0] ?? null;

        return in_array(needle: $root, haystack: self::PANEL_ROOTS, strict: true)
            || ($root === 'api' && in_array(needle: $segments[1] ?? null, haystack: self::SELLER_API_VERSIONS, strict: true));
    }

    /** The panels opened in a browser, not the seller apps' APIs: they show a name or a text exactly as the staff typed it, never translated. */
    public static function isWebPanel(): bool
    {
        return self::isPanel() && !self::isApi();
    }

    /** Every API request, whatever its version: it is asked for in the language the app sent, not in the shopper's. */
    public static function isApi(): bool
    {
        return request()->segment(1) === 'api';
    }

    /** The app reads in its own language, a page of the website in the one it stands in. */
    public static function languageOfTheReader(): string
    {
        return self::isApi() ? App::getLocale() : getDefaultLanguage();
    }
}
