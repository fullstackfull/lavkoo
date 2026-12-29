<?php

namespace Tests\Feature\Localization;

use App\Models\Admin;
use App\Models\Seller;
use App\Services\Theme\LocalisedSettings;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BecomesAShopOfAnotherCountry;
use Tests\Support\PublicAnswers\OpensTheWholeShop;
use Tests\Support\PublicAnswers\WholeShop;
use Tests\TestCase;

/**
 * The list of languages at the head of both panels draws a flag beside each one, and drew it by the code of the folder its texts are filed under. A shop of Syria whose Arabic
 * is filed under `ae` had the flag of the Emirates on every page, and one that files it under `sa` the flag of Saudi Arabia (DEF-PORT-156).
 */
class TheArabicOfAShopWearsTheFlagOfItsCountryTest extends TestCase
{
    use BecomesAShopOfAnotherCountry;
    use OpensTheWholeShop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheWholeShop();
    }

    protected function tearDown(): void
    {
        $this->closeTheWholeShop();
        parent::tearDown();
    }

    /** @return array<string, array{0: string, 1: array<string, string>}> the country of the shop, and the flag each of its languages wears, the reader's own first */
    public static function shopsAndTheirLanguages(): array
    {
        return [
            'Syria that files its Arabic as the Emirates do' => ['SY', ['ae' => 'sy', 'en' => 'en']],
            'Kuwait that files its Arabic as Saudi Arabia does' => ['KW', ['sa' => 'kw', 'en' => 'en']],
            'Kuwait beside the Arabic of the Emirates' => ['KW', ['ks' => 'kw', 'ae' => 'ae']],
            'Iraq' => ['IQ', ['iq' => 'iq', 'es' => 'es']],
            'Saudi Arabia' => ['SA', ['sa' => 'sa', 'ae' => 'ae', 'en' => 'en']],
        ];
    }

    /** @param array<string, string> $flags */
    #[DataProvider('shopsAndTheirLanguages')]
    public function test_the_menu_of_languages_of_both_panels_draws_the_flag_of_the_shops_country_beside_its_arabic(string $country, array $flags): void
    {
        $this->becomeAShopOf($country);
        $this->theShopReads(array_keys($flags));
        session(['local' => array_key_first($flags)]);
        $this->actingAs(Admin::query()->first(), 'admin');
        $this->actingAs(Seller::query()->find(WholeShop::SHOP_ID), 'seller');

        foreach (['admin', 'vendor'] as $panel) {
            preg_match_all('~img/flags/([a-z]+)\.png~', view("layouts.{$panel}.partials.v2._header")->render(), $drawn);

            $this->assertSame([reset($flags), ...array_values($flags)], $drawn[1], "the {$panel} panel");
        }
    }

    /** @param list<string> $languages */
    private function theShopReads(array $languages): void
    {
        $list = array_map(static fn (string $language, int $place): array => [
            'id' => $place + 1, 'name' => $language, 'code' => $language, 'direction' => 'rtl', 'status' => 1, 'default' => $place === 0,
        ], $languages, array_keys($languages));

        DB::table('business_settings')->updateOrInsert(['type' => 'language'], ['value' => json_encode($list)]);
        Cache::flush();
        clearWebConfigCacheKeys();
        LocalisedSettings::forget();
    }
}
