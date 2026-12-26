<?php

namespace App\Utils;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Whether anything still names a file of the folder of banners. Copies of a banner share the file of the one they were made from
 * ({@see \App\Services\Theme\ThemeCopyToMarket}, {@see \App\Services\Theme\ThemeBannerLink}), and the settings of a theme may hold its address, so a file a
 * banner lets go of is deleted only when this answers no.
 */
final class BannerFileHolders
{
    private const COLUMNS = [
        'banners' => ['photo', 'mobile_photo'],
        'theme_versions' => ['settings'],
        'theme_sections' => ['settings'],
        'theme_blocks' => ['settings'],
        'theme_saved_parts' => ['sections'],
        'experience_campaigns' => ['overrides'],
    ];

    /** A name a JSON writer could have spelled in another way is not searched for: it counts as held. */
    public static function hold(string $fileName): bool
    {
        if (preg_match('/^[A-Za-z0-9._-]+$/D', $fileName) !== 1) {
            return true;
        }

        foreach (self::COLUMNS as $table => $columns) {
            if (Schema::hasTable($table) && DB::table($table)->whereAny($columns, 'like', "%{$fileName}%")->exists()) {
                return true;
            }
        }

        return false;
    }
}
