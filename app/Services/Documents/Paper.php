<?php

namespace App\Services\Documents;

use Illuminate\Support\Facades\File;
use Mpdf\Config\ConfigVariables;
use Mpdf\Config\FontVariables;
use Mpdf\Mpdf;

/** The sheet every invoice, statement and label is printed on. A PDF reads no web font, so the shop's typeface is handed to it as a file. */
final class Paper
{
    private const FONT = 'tajawal';

    private const FOLDER = 'public/assets/lavkoo/fonts';

    private const AN_HOUR = 3600;

    /** @param array<string, mixed> $settings what this sheet has of its own, such as its size */
    public static function sheet(array $settings = []): Mpdf
    {
        $library = (new ConfigVariables())->getDefaults();
        self::clearWhatOldPapersLeft(folder: "{$library['tempDir']}/mpdf");

        return new Mpdf([
            'mode' => 'utf-8',
            'format' => [190, 250],
            'autoLangToFont' => true,
            'autoScriptToLang' => true,
            'cacheCleanupInterval' => false,
            'fontDir' => [...$library['fontDir'], base_path(self::FOLDER)],
            'fontdata' => (new FontVariables())->getDefaults()['fontdata'] + [
                self::FONT => ['R' => 'Tajawal-Regular.ttf', 'B' => 'Tajawal-Bold.ttf', 'useOTL' => 0xFF],
            ],
            'default_font' => self::FONT,
            'languageToFont' => new FontOfALanguage(font: self::FONT),
            ...$settings,
        ]);
    }

    /**
     * The library puts its drawings into one folder and clears the old ones away after every paper. Two papers written at once then reach for the
     * same file, and the second failed because the first had already taken it: the shop clears the folder itself and minds no file that is gone.
     */
    private static function clearWhatOldPapersLeft(string $folder): void
    {
        foreach (File::glob("{$folder}/*") ?: [] as $left) {
            if (!is_dir($left) && @filemtime($left) < time() - self::AN_HOUR) {
                File::delete($left);
            }
        }
    }
}
