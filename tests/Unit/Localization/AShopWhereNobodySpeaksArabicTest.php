<?php

namespace Tests\Unit\Localization;

use App\Http\Controllers\Seller\PreferencesController;
use App\Models\AddressCity;
use App\Services\Localization\LanguageOfAFolder;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BecomesAShopOfAnotherCountry;
use Tests\TestCase;

/** The platform was written for shops that open in Arabic. One of Italy or France took Arabic for the language of every reader who was not English, and hung its own flag beside it. */
class AShopWhereNobodySpeaksArabicTest extends TestCase
{
    use BecomesAShopOfAnotherCountry;

    /** @return array<string, array{string, string|null, string}> the country of the shop, what the browser asks for, the language of a page that has no shop to ask */
    public static function readers(): array
    {
        return [
            'an Italian in Italy, whose texts this tree does not hold' => ['IT', 'it_IT', 'en'],
            'a German in Italy' => ['IT', 'de_DE', 'en'],
            'nobody said, in Italy' => ['IT', null, 'en'],
            'an Arab in Italy' => ['IT', 'ar_MA', 'sa'],
            'a German in Saudi Arabia, as before' => ['SA', 'de_DE', 'sa'],
            'nobody said, in Saudi Arabia, as before' => ['SA', null, 'sa'],
            'an Englishman in Saudi Arabia, as before' => ['SA', 'en_GB', 'en'],
        ];
    }

    #[DataProvider('readers')]
    public function test_a_page_without_a_shop_to_ask_speaks_to_its_reader(string $country, ?string $asked, string $language): void
    {
        $this->becomeAShopOf($country);
        $isHeldHere = $country === 'IT' && str_starts_with((string) $asked, 'it') && is_dir(resource_path('lang/it'));

        $this->assertSame($isHeldHere ? 'it' : $language, LanguageOfAFolder::withoutAShopToAsk(asked: $asked));
    }

    public function test_arabic_does_not_wear_the_flag_of_a_country_that_does_not_speak_it(): void
    {
        $this->becomeAShopOf('IT');

        $this->assertNotSame('it', LanguageOfAFolder::flagOf(LanguageOfAFolder::ofTheShopsArabic()));
        $this->assertSame('it', LanguageOfAFolder::flagOf('it'));
        $this->assertSame('fr', LanguageOfAFolder::flagOf('fr'));
    }

    public function test_a_town_is_named_in_arabic_only_for_a_reader_of_arabic(): void
    {
        $town = new AddressCity(['name_en' => 'Jeddah', 'name_ar' => 'جدة']);

        foreach (['en', 'it', 'fr', 'es'] as $language) {
            $this->assertSame('Jeddah', $town->name($language), $language);
        }
        foreach (['ar', 'sa', 'iq', 'ks'] as $language) {
            $this->assertSame('جدة', $town->name($language), $language);
        }
    }

    public function test_turning_the_panel_to_the_side_it_already_stands_on_leaves_its_language(): void
    {
        session(['local' => 'es', 'direction' => 'ltr']);

        (new PreferencesController())->direction(Request::create('/vendor/preferences/direction', 'GET', ['value' => 'ltr']));

        $this->assertSame('es', session('local'));
    }
}
