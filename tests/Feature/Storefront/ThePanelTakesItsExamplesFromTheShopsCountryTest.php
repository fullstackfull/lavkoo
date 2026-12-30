<?php

namespace Tests\Feature\Storefront;

use App\Models\Admin;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ViewErrorBag;
use Tests\Support\PublicAnswers\OpensTheWholeShop;
use Tests\TestCase;

/**
 * What the panel gives as an example, asks for or falls back on is of the country the shop stands in: the help drawers named a city and the purses of Bangladesh, the warehouse
 * of Torod showed Saudi numbers, the general settings asked every shop for its number in a Saudi register, and a telephone field with nothing to go by opened on the United States.
 */
class ThePanelTakesItsExamplesFromTheShopsCountryTest extends TestCase
{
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
}
