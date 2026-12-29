<?php

declare(strict_types=1);

namespace Tests\Unit\TestWorld;

use App\Services\Storefront\HomeCountry;
use Database\Seeders\TestWorld\MarketProfile;
use Tests\TestCase;

/** The test world was first filled for one shop. Where another shop stands on the same platform, the world is of that shop's country, money and Arabic. */
class TheWorldIsOneOfTheShopItStandsInTest extends TestCase
{
    public function test_the_country_of_the_shop_is_a_market_the_world_can_fill(): void
    {
        $home = MarketProfile::of(HomeCountry::code());

        self::assertSame(HomeCountry::currency(), $home->currency);
        self::assertSame(HomeCountry::diallingCode(), $home->diallingCode);
        self::assertSame(config('home.timezone'), $home->timezone);
        self::assertStringStartsWith('+' . HomeCountry::diallingCode(), $home->mobile(1));
        self::assertSame((int) config('home.phone.national_length') + strlen('+' . HomeCountry::diallingCode()), strlen($home->mobile(1)));
    }

    public function test_the_seeders_ask_the_shop_which_arabic_and_which_home_it_has(): void
    {
        foreach (glob(database_path('seeders/TestWorld/*.php')) as $seeder) {
            self::assertDoesNotMatchRegularExpression("/'locale' => '|'app_language' => '|MarketProfile::of\\('/", (string) file_get_contents($seeder), basename($seeder) . ' names a language or a home of its own');
        }
    }
}
