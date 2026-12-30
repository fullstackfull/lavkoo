<?php

namespace App\Services\Seo;

use App\Models\BusinessPage;

/** What the shop says of itself in the foot of its pages, in a search and on a shared link: how the page About us begins, once its owner has written it. */
final class WordsOfTheShop
{
    /** The installer fills the page with this sentence. A shop that still has it has said nothing yet. */
    private const WRITTEN_BY_THE_INSTALLER = 'this is about us page. hello and hi from about page description';

    public static function description(): string
    {
        $said = BeginningOfAText::inPlainWords(written: BusinessPage::where('slug', 'about-us')->first()?->description);

        return rtrim(strtolower($said), ' .') === self::WRITTEN_BY_THE_INSTALLER ? '' : $said;
    }
}
