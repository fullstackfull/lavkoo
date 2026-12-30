<?php

namespace App\Services\Seo;

use App\Models\RobotsMetaContent;
use Illuminate\Database\Eloquent\Model;

/** What the owner wrote in the panel for a page of the shop to be found and shared under. */
final class WrittenForAPage
{
    /** The row for all pages is handed to every page that has none of its own. It names the shop, so no page takes its title from it. */
    public static function title(?Model $row): ?string
    {
        if ($row instanceof RobotsMetaContent) {
            return $row->page_name === StorefrontPageMeta::FALLBACK_PAGE ? null : $row->meta_title;
        }

        return $row?->title;
    }

    /**
     * What a product or a post is called in a tab, in a search and on a shared link: the title written for it, or else its name. The form of a product puts the
     * name into that field by itself, in the language the shop is written in. Such a copy is nobody's title, so a reader of another language is told the name
     * in his own.
     *
     * @param string $inColumn where the row keeps its name
     */
    public static function titleOf(Model $shown, ?Model $row, string $inColumn): string
    {
        $name = (string) $shown->getAttribute($inColumn);
        $written = (string) $row?->title;

        if (in_array($written, ['', $name, $shown->getRawOriginal($inColumn)], true)) {
            return $name;
        }

        return $shown->translations()->where(['key' => $inColumn, 'value' => $written])->exists() ? $name : $written;
    }
}
