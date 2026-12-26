<?php

namespace App\Services\Theme;

/** The campaigns a merchant stands on a list, beside its title and among its products, out of how the page is arranged. */
final class PageCampaign
{
    public const TILE = 'tile_';

    public const HEADING = 'heading_';

    /** @var list<string> what a part of the page brings of its picture, its words and where it leads, each under its own beginning */
    private const PARTS = ['image', 'image_mobile', 'image_dark', 'image_alt', 'title', 'text', 'link', 'color'];

    /**
     * @param  array<string, mixed>  $arrangement as {@see ShopScreenFrame::arrangementOf()} gives it
     * @return array<string, mixed>|null a card for the pictures' own partial, or null where the merchant has said nothing
     */
    public static function of(array $arrangement, string $part): ?array
    {
        $card = [];
        foreach (self::PARTS as $key) {
            $card[$key] = $arrangement[$part . $key] ?? null;
        }

        return array_filter([$card['image'], $card['image_mobile'], $card['title']]) === [] ? null : $card;
    }

    /** Before which of so many products the tile stands. A shorter list has it last. */
    public static function placeOfTheTile(array $arrangement, int $products): int
    {
        return min(max(1, (int) ($arrangement[self::TILE . 'position'] ?? 1)), $products + 1) - 1;
    }
}
