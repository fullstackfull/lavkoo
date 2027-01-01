<?php

namespace App\Services\Geography\Uploads;

use App\Enums\Geography\PlaceLevel;
use App\Services\Geography\Directory\PlaceText;

/** The words a file may use for the level of a place, beside the codes of the directory. */
final class WordsForALevel
{
    private const WORDS = [
        'admin1' => ['region', 'governorate', 'emirate', 'province', 'state', 'منطقه', 'محافظه', 'اماره', 'ولايه'],
        'admin2' => ['county', 'markaz', 'department', 'wilayat', 'مركز', 'قضاء', 'منطقهاداريه'],
        'admin3' => ['subdistrict', 'nahiya', 'ناحيه'],
        'locality' => ['city', 'town', 'village', 'settlement', 'مدينه', 'قريه', 'بلده'],
        'district' => ['neighbourhood', 'neighborhood', 'quarter', 'suburb', 'حي', 'ضاحيه'],
        'block' => ['sector', 'قطعه', 'بلوك'],
    ];

    public static function level(string $word): ?PlaceLevel
    {
        $level = PlaceLevel::tryFrom(strtolower(trim($word)));
        if ($level !== null) {
            return $level;
        }
        $key = PlaceText::key($word);
        foreach (self::WORDS as $code => $words) {
            if (in_array($key, $words, true)) {
                return PlaceLevel::from($code);
            }
        }

        return null;
    }
}
