<?php

namespace Tests\Feature\Storefront;

use App\Enums\Fulfillment\ProviderCode;
use App\Http\Controllers\Admin\Settings\BusinessSettingsController;
use App\Models\Admin;
use App\Services\Fulfillment\Support\ProviderConfig;
use App\Services\Theme\LocalisedSettings;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ViewErrorBag;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BecomesAShopOfAnotherCountry;
use Tests\Support\PublicAnswers\OpensTheWholeShop;
use Tests\TestCase;

/**
 * What the panel gives as an example, asks for or falls back on is of the country the shop stands in: the help drawers named a city and the purses of Bangladesh, the warehouse
 * of Torod showed Saudi numbers, the general settings asked every shop for its number in a Saudi register, and a telephone field with nothing to go by opened on the United States.
 */
class ThePanelTakesItsExamplesFromTheShopsCountryTest extends TestCase
{
    use BecomesAShopOfAnotherCountry;
    use OpensTheWholeShop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheWholeShop();
        View::getFinder()->prependLocation(base_path('tests/Support/panel-views'));
        View::share('errors', new ViewErrorBag());
        $this->actingAs(Admin::query()->first(), 'admin');
    }

    protected function tearDown(): void
    {
        $this->closeTheWholeShop();
        parent::tearDown();
    }

    /** DEF-PORT-163. */
    public function test_the_help_of_the_panel_names_no_city_and_no_purse_of_a_country_the_shop_knows_nothing_of(): void
    {
        foreach (['en', 'sa', 'ae', 'ks', 'bd', 'es', 'in'] as $language) {
            session(['local' => $language]);
            app()->setLocale($language);

            foreach (['_refund-setup', '_add-new-product', '_brand-setup', '_category-setup', '_general-setup'] as $drawer) {
                $help = view("layouts.admin.partials.offcanvas.{$drawer}")->render();

                $this->assertDoesNotMatchRegularExpression('/dhaka|bkash|nagad|rocket|دكا|بيكاش|بكاش|ناجاد|রকেট|ঢাকা|ढाका|बिकाश/iu', $help, "{$drawer} in {$language}");
            }
        }
    }

    /** @return array<string, array{0: string, 1: string, 2: string}> the country, its number as the world dials it, and as its people do */
    public static function numbers(): array
    {
        return [
            'Saudi Arabia' => ['SA', '009665XXXXXXXX', '05XXXXXXXX'],
            'Syria' => ['SY', '009639XXXXXXXX', '09XXXXXXXX'],
            'Iraq' => ['IQ', '009647XXXXXXXXX', '07XXXXXXXXX'],
            'Kuwait, where nobody writes a zero before a number' => ['KW', '009655XXXXXXX', '5XXXXXXX'],
        ];
    }

    /** DEF-PORT-164. */
    #[DataProvider('numbers')]
    public function test_the_warehouse_of_torod_shows_how_a_number_of_the_shops_country_is_written(string $country, string $abroad, string $athome): void
    {
        $this->becomeAShopOf($country);

        preg_match('~<select[^>]*name="phone_format".*?</select>~s', $this->theFieldsOfTorod(), $field);
        preg_match_all('~<option value="(\w+)"[^>]*>([^<]+)</option>~', $field[0], $choices);

        $this->assertSame(['international_00' => $abroad, 'local' => $athome], array_combine($choices[1], $choices[2]));
    }

    /** DEF-PORT-165. */
    public function test_the_number_in_the_saudi_register_is_asked_of_a_saudi_shop_and_of_one_that_wrote_a_number_down(): void
    {
        $this->assertTrue($this->asksForTheNumberOfTheRegister(), 'a shop of Saudi Arabia');

        $this->becomeAShopOf('IQ');
        $this->assertFalse($this->asksForTheNumberOfTheRegister(), 'a shop of Iraq');

        $this->theShopSets('company_platform_no', '7001234567');
        $this->assertTrue($this->asksForTheNumberOfTheRegister(), 'a shop of Iraq that wrote a number down');
        $this->assertStringContainsString('value="7001234567"', $this->theGeneralSettings());

        $this->theShopSets('company_platform_no', '');
        config(['gcc.storefronts.enabled' => true]);
        $this->assertTrue($this->asksForTheNumberOfTheRegister(), 'a shop of several countries');
    }

    /** DEF-PORT-166. */
    public function test_a_telephone_field_opens_on_the_shops_country_where_the_panel_names_none(): void
    {
        DB::table('business_settings')->where('type', 'country_code')->delete();
        $this->forgetWhatWasRead();
        $this->becomeAShopOf('SY');

        $pages = [
            'the website' => $this->get(route('contacts'))->getContent(),
            'the forgotten password of a seller' => view('vendor-views.auth.forgot-password.index')->render(),
            'the panel of the staff' => view('layouts.admin.partials._translator-for-js')->render(),
            'the panel of the sellers' => view('layouts.vendor.partials._translated-message-container')->render(),
        ];
        foreach ($pages as $whose => $page) {
            preg_match('~class="system-default-country-code" data-value="([^"]*)"~', $page, $opens);
            $this->assertSame('SY', $opens[1] ?? null, $whose);
        }

        $this->theShopSets('country_code', 'JO');
        $this->assertStringContainsString('class="system-default-country-code" data-value="JO"', view('layouts.admin.partials._translator-for-js')->render(), 'what the panel names comes first');
    }

    private function theFieldsOfTorod(): string
    {
        return view('admin-views.fulfillment.partials._torod-fields', [
            'config' => new ProviderConfig(provider: ProviderCode::TorodPoint, enabled: false, baseUrl: '', settings: [], credentials: []), 'secrets' => [], 'secretField' => static fn (string $name): string => '', 'defaultCompanyId' => null, 'page' => [],
            'stockField' => ['path' => null, 'stated' => false], 'provider' => 'torod_point',
        ])->render();
    }

    private function asksForTheNumberOfTheRegister(): bool
    {
        return str_contains($this->theGeneralSettings(), 'name="company_platform_no"');
    }

    private function theGeneralSettings(): string
    {
        return app(BusinessSettingsController::class)->index(request())->render();
    }

    private function theShopSets(string $what, string $value): void
    {
        DB::table('business_settings')->updateOrInsert(['type' => $what], ['value' => $value]);
        $this->forgetWhatWasRead();
    }

    private function forgetWhatWasRead(): void
    {
        Cache::flush();
        clearWebConfigCacheKeys();
        LocalisedSettings::forget();
    }
}
