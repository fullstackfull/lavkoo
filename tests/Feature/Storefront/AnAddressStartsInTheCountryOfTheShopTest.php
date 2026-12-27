<?php

namespace Tests\Feature\Storefront;

use App\Enums\GlobalConstant;
use App\Services\Address\AddressCountry;
use App\Services\Storefront\StorefrontContext;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * A shopper in the shop of Kuwait was given a Saudi dialling code for every phone number, a list of all countries in English on an Arabic page with none of them
 * chosen at the checkout, and Afghanistan as the country of an address they saved in their account.
 */
final class AnAddressStartsInTheCountryOfTheShopTest extends TestCase
{
    /** @return array<string, array{string}> */
    public static function pagesWithAPhoneNumber(): array
    {
        return ['the shop' => ['layouts/front-end/app'], 'the blog' => ['web-views/blogs/blog-layouts']];
    }

    public function test_the_list_is_in_the_language_of_the_page_and_keeps_the_name_that_is_stored(): void
    {
        session(['local' => 'sa']);
        app()->setLocale('ar');
        $arabic = AddressCountry::inTheLanguageOfThePage(countries: GlobalConstant::COUNTRIES);
        $kuwait = collect($arabic)->firstWhere('code', 'KW');

        $this->assertSame(['name' => 'Kuwait', 'code' => 'KW', 'label' => 'الكويت'], $kuwait);
        $this->assertCount(count(GlobalConstant::COUNTRIES), $arabic);
        $this->assertSame([], array_values(array_filter($arabic, static fn (array $country): bool => preg_match('/\p{Arabic}/u', $country['label']) !== 1)));

        $this->assertSame(['الكويت', 'مصر', 'Atlantis', null], array_map(AddressCountry::readable(...), ['Kuwait', 'Egypt', 'Atlantis', null]));

        session(['local' => 'en']);
        $this->assertSame('Kuwait', AddressCountry::readable(country: 'Kuwait'));
        $this->assertSame('Kuwait', collect(AddressCountry::inTheLanguageOfThePage(countries: GlobalConstant::COUNTRIES))->firstWhere('code', 'KW')['label']);
    }

    public function test_a_new_address_starts_in_the_country_of_the_shop(): void
    {
        $this->assertNull(AddressCountry::ofANewAddress(isStructured: false));
        $this->assertSame('SA', AddressCountry::ofANewAddress(isStructured: true));

        config(['gcc.storefronts.enabled' => true]);
        $this->app->instance(StorefrontContext::class, new StorefrontContext(country: 'KW', currency: 'KWD', storefrontsEnabled: true));
        $this->assertSame('KW', AddressCountry::ofANewAddress(isStructured: false));
        $this->assertSame('KW', AddressCountry::ofANewAddress(isStructured: true));
    }

    #[DataProvider('pagesWithAPhoneNumber')]
    public function test_a_phone_number_starts_with_the_dialling_code_of_the_shop(string $page): void
    {
        $source = (string) file_get_contents(base_path("resources/themes/default/{$page}.blade.php"));

        $this->assertStringContainsString("StorefrontCatalog::countryOfTheVisitor() ?? getWebConfig(name: 'country_code')", $source);
    }
}
