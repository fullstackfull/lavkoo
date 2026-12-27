<?php

namespace App\Services\Documents;

use Mpdf\Config\ConfigVariables;
use Mpdf\Config\FontVariables;
use Mpdf\Mpdf;

/** The sheet every invoice, statement and label is printed on. A PDF reads no web font, so the shop's typeface is handed to it as a file. */
final class Paper
{
    private const FONT = 'tajawal';

    private const FOLDER = 'public/assets/lavkoo/fonts';

    /** @param array<string, mixed> $settings what this sheet has of its own, such as its size */
    public static function sheet(array $settings = []): Mpdf
    {
        return new Mpdf([
            'mode' => 'utf-8',
            'format' => [190, 250],
            'autoLangToFont' => true,
            'autoScriptToLang' => true,
            'fontDir' => [...(new ConfigVariables())->getDefaults()['fontDir'], base_path(self::FOLDER)],
            'fontdata' => (new FontVariables())->getDefaults()['fontdata'] + [
                self::FONT => ['R' => 'Tajawal-Regular.ttf', 'B' => 'Tajawal-Bold.ttf', 'useOTL' => 0xFF],
            ],
            'default_font' => self::FONT,
            'languageToFont' => new FontOfALanguage(font: self::FONT),
            ...$settings,
        ]);
    }
}
