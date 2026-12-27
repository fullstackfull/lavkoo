<?php

namespace App\Services\Documents;

use Mpdf\Language\LanguageToFont;

/** Mpdf chooses a typeface for each language it meets; Arabic is written in the shop's own under its own name or the one mpdf gives to the script (`und-Arab`), and the scripts that one does not hold keep mpdf's choice. */
final class FontOfALanguage extends LanguageToFont
{
    public function __construct(private readonly string $font)
    {
    }

    public function getLanguageOptions($llcc, $adobeCJK)
    {
        [$coreSuitable, $font] = parent::getLanguageOptions($llcc, $adobeCJK);

        return [$coreSuitable, preg_match('/^ar\b|-arab\b/i', (string) $llcc) === 1 ? $this->font : $font];
    }
}
