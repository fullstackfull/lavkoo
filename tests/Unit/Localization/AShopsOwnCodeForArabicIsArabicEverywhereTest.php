<?php

namespace Tests\Unit\Localization;

use App\Services\Localization\LanguageOfAFolder;
use App\Services\SellerCenter\Shell;
use App\Services\Theme\Starters\StarterContent;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Arabic is filed under `sa` in one shop, `iq` or `sy` or `ks` in another. Lists that forgot one of them printed that shop's Arabic from left to right, under a wrong `lang`. */
class AShopsOwnCodeForArabicIsArabicEverywhereTest extends TestCase
{
    /** @return array<string, array{string, string, bool}> */
    public static function codes(): array
    {
        return [
            'Saudi' => ['sa', 'ar', true], 'Iraqi' => ['iq', 'ar', true], 'Syrian' => ['sy', 'ar', true], 'Kuwaiti' => ['ks', 'ar', true], 'Emirati' => ['ae', 'ar', true],
            'its own name' => ['ar', 'ar', true], 'with a region' => ['ar-IQ', 'ar', true],
            'English' => ['en', 'en', false], 'Bengali' => ['bd', 'bn', false], 'Hindi' => ['in', 'hi', false], 'Spanish' => ['es', 'es', false], 'Italian' => ['it', 'it', false], 'Persian' => ['fa', 'fa', true],
        ];
    }

    #[DataProvider('codes')]
    public function test_a_code_is_said_as_its_language_and_turned_its_way(string $code, string $language, bool $isTurned): void
    {
        $this->assertSame($language, LanguageOfAFolder::of($code));
        $this->assertSame($isTurned, LanguageOfAFolder::isWrittenFromRightToLeft($code));
        $this->assertSame($language === 'ar', StarterContent::isArabic($code));

        app()->setLocale($code);
        session()->put('local', $code);
        session()->forget('direction');
        $this->assertSame($language, Shell::locale());
    }
}
