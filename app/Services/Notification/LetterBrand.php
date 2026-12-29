<?php

namespace App\Services\Notification;

use App\Models\EmailTemplate;
use App\Services\Theme\UploadedLogos;

/**
 * The marks a letter carries. Mail programs do not draw SVG, and a letter without its shop's name at the head is taken for a stranger's, so where the shop's own logo is an SVG or has
 * no file the official mark is sent as a PNG.
 */
final class LetterBrand
{
    private const FOLDER = 'public/assets/lavkoo/mail/';

    private const ORDER_LETTERS = ['order-place', 'order-received'];

    private const SOCIAL = ['facebook', 'google-plus', 'instagram', 'linkedin', 'pinterest', 'twitter'];

    /**
     * The logo set for this letter, else the uploaded one where the site shows it too, else the mark of the look.
     *
     * @param array{path?: string|null, status?: int|string|null}|null $chosen the logo set for this letter, when one is
     * @param array{path?: string|null, status?: int|string|null}|null $uploaded the uploaded logo for a page of the panel; a letter finds the one for mail programs by itself
     * @param bool $isInABrowser a browser draws the page and prints it, as the receipt of the till: it draws an SVG too
     */
    public static function logo(?array $chosen = null, ?array $uploaded = null, bool $isInABrowser = false): string
    {
        $logos = app(UploadedLogos::class);
        $ofTheShop = $uploaded === null ? $logos->onALetter() : $logos->onWhatLeavesTheShop(pictures: [$uploaded]);

        return self::firstDrawable(pictures: [$chosen, ...$ofTheShop], isInABrowser: $isInABrowser) ?? self::picture(name: 'logo-green');
    }

    /** @param list<mixed> $pictures as the settings hold them, the preferred one first */
    public static function firstDrawable(array $pictures, bool $isInABrowser = false): ?string
    {
        foreach ($pictures as $picture) {
            if (self::isDrawable(picture: $picture, isInABrowser: $isInABrowser)) {
                return $picture['path'];
            }
        }

        return null;
    }

    /** The letters about an order have one picture, and the panel calls it their logo; the others have a picture of their own and a logo beside it. */
    public static function logoOf(EmailTemplate $template): string
    {
        return self::logo(chosen: in_array($template['template_design_name'], self::ORDER_LETTERS, true) ? $template->image_full_url : $template->logo_full_url);
    }

    public static function picture(string $name): string
    {
        return dynamicAsset(path: self::FOLDER . $name . '.png');
    }

    /** The light a letter opens in: niche, round, dusk, lamp or street. All are drawn by scripts/art/letters.py. */
    public static function ground(string $name): string
    {
        return dynamicAsset(path: self::FOLDER . "ground-{$name}.jpg");
    }

    public static function scene(string $name): string
    {
        return self::picture(name: "scene-{$name}");
    }

    /** The photograph beside the invented product of an example. */
    public static function example(): string
    {
        return dynamicAsset(path: self::FOLDER . 'example.jpg');
    }

    public static function social(string $name): string
    {
        return in_array($name, self::SOCIAL, true)
            ? self::picture(name: 'social-' . $name)
            : dynamicAsset(path: 'public/assets/back-end/img/' . $name . '.png');
    }

    private static function isDrawable(mixed $picture, bool $isInABrowser): bool
    {
        return is_array($picture)
            && (int) ($picture['status'] ?? 0) === 200
            && !empty($picture['path'])
            && ($isInABrowser || !str_ends_with(strtolower((string) parse_url($picture['path'], PHP_URL_PATH)), '.svg'));
    }
}
