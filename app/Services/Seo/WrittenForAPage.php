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
}
