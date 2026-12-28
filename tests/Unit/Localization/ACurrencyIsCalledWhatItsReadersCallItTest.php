<?php

namespace Tests\Unit\Localization;

use App\Services\Markets\WorldCurrency;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ACurrencyIsCalledWhatItsReadersCallItTest extends TestCase
{
    /** @return array<string, array{string, string, string, string}> */
    public static function names(): array
    {
        return [
            'the name the world gives it' => ['SAR', 'Saudi Riyal', 'ar', 'ريال سعودي'],
            'in small letters' => ['SYP', 'syrian pound', 'ar', 'ليرة سورية'],
            'a name the shop chose' => ['SAR', 'نقاط', 'ar', 'نقاط'],
            'three letters that are no currency' => ['XQA', 'Test coin', 'ar', 'Test coin'],
        ];
    }

    #[DataProvider('names')]
    public function test_the_name(string $code, string $name, string $locale, string $isCalled): void
    {
        $this->assertSame($isCalled, WorldCurrency::nameForItsReaders(code: $code, name: $name, locale: $locale));
    }
}
