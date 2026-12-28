<?php

namespace App\Services\Notification;

use App\Models\EmailTemplate;

/**
 * The marks a letter carries. Mail programs do not draw SVG, and a letter without its shop's name at the head is taken for a stranger's, so where the shop's own logo is an SVG or has
 * no file the official mark is sent as a PNG.
 */
final class LetterBrand
{
    private const FOLDER = 'public/assets/lavkoo/mail/';

    private const ORDER_LETTERS = ['order-place', 'order-received'];

    private const SOCIAL = ['facebook', 'google-plus', 'instagram', 'linkedin', 'pinterest', 'twitter'];

    /** @param array{path?: string|null, status?: int|string|null}|null $chosen the logo set for this letter, when one is */
    public static function logo(?array $chosen = null): string
    {
        return self::firstDrawable(pictures: [$chosen, getWebConfig(name: 'company_web_logo')]) ?? self::picture(name: 'logo-green');
    }

    /** @param list<mixed> $pictures as the settings hold them, the preferred one first */
    public static function firstDrawable(array $pictures): ?string
    {
        foreach ($pictures as $picture) {
            if (self::isDrawable(picture: $picture)) {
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

    private static function isDrawable(mixed $picture): bool
    {
        return is_array($picture)
            && (int) ($picture['status'] ?? 0) === 200
            && !empty($picture['path'])
            && !str_ends_with(strtolower((string) parse_url($picture['path'], PHP_URL_PATH)), '.svg');
    }
}
