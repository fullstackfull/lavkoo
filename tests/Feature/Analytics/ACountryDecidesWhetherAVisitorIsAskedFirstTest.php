<?php

namespace Tests\Feature\Analytics;

use App\Services\Platform\Policy;
use App\Services\Privacy\ConsentRules;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Support\BecomesAShopOfAnotherCountry;
use Tests\Support\SetsAnOperatingRule;
use Tests\TestCase;

/** Whether a visitor is asked first is one answer for each country: the owner's where the country leaves it open, and nobody's where it does not. */
class ACountryDecidesWhetherAVisitorIsAskedFirstTest extends TestCase
{
    use BecomesAShopOfAnotherCountry, SetsAnOperatingRule;

    private const MIGRATION = 'migrations/2027_03_31_100000_ask_before_measuring_advertising_and_marketing.php';

    protected function setUp(): void
    {
        parent::setUp();
        $this->operatingRule(key: 'language', value: []);
    }

    public function test_a_shop_of_the_european_union_asks_first_whatever_is_stored(): void
    {
        $this->becomeAShopOf('IT');
        $this->assertSame(ConsentRules::ASK_FIRST, app(ConsentRules::class)->ofThisShop());

        $this->operatingRule(key: ConsentRules::RULE, value: ['IT' => ConsentRules::DO_NOT_ASK]);
        $this->assertSame(ConsentRules::ASK_FIRST, app(ConsentRules::class)->ofThisShop());
        $this->assertSame(ConsentRules::ASK_FIRST, app(Policy::class)->get(ConsentRules::RULE)['IT']);
        $this->assertTrue(app(ConsentRules::class)->decidesMarketing());
    }

    public function test_elsewhere_the_owner_chooses_and_a_country_nobody_chose_for_is_asked_first(): void
    {
        $this->becomeAShopOf('SY');
        $this->operatingRule(key: ConsentRules::RULE, value: '{}');
        $this->assertSame(ConsentRules::ASK_FIRST, app(ConsentRules::class)->ofThisShop());

        foreach ([ConsentRules::TELL, ConsentRules::DO_NOT_ASK, ConsentRules::ASK_FIRST] as $chosen) {
            $this->operatingRule(key: ConsentRules::RULE, value: ['SY' => $chosen]);
            $this->assertSame($chosen, app(ConsentRules::class)->ofThisShop());
        }
    }

    public function test_an_answer_that_is_none_of_the_three_is_refused(): void
    {
        $rules = app(Policy::class)->rules('analytics');
        $this->assertSame([], array_diff(['required'], explode('|', $rules[ConsentRules::RULE])));

        $this->expectException(ValidationException::class);
        validator([ConsentRules::RULE => ['SA' => 'never']], array_intersect_key($rules, array_flip([ConsentRules::RULE, ConsentRules::RULE . '.*'])))->validate();
    }

    public function test_the_release_puts_the_rule_in_force_and_takes_it_back(): void
    {
        $this->assertFalse(app(ConsentRules::class)->isInForce());
        $this->assertSame(ConsentRules::TELL, app(ConsentRules::class)->ofThisShop(), 'What stood before the rule goes on until its row is there.');

        $migration = require database_path(self::MIGRATION);
        $migration->up();
        $migration->up();
        $this->assertSame(1, DB::table('business_settings')->where('type', ConsentRules::RULE)->count());
        $this->assertSame(ConsentRules::ASK_FIRST, app(ConsentRules::class)->ofThisShop());

        $this->operatingRule(key: ConsentRules::RULE, value: ['SA' => ConsentRules::TELL]);
        $migration->up();
        $this->assertSame(ConsentRules::TELL, app(ConsentRules::class)->ofThisShop(), 'What the owner chose is not written over.');

        $migration->down();
        $this->assertFalse(app(ConsentRules::class)->isInForce());
    }

    public function test_the_settings_of_the_analytics_ask_for_each_country_and_say_why_one_is_fixed(): void
    {
        $page = fn (): string => view('admin-views.analytics.sections.settings', ['data' => [
            'fields' => app(Policy::class)->shownIn('analytics'),
            'values' => app(\App\Services\Analytics\Support\AnalyticsPolicy::class)->all() + app(Policy::class)->all(group: 'analytics'),
            'country_header' => '',
        ]])->withErrors([])->render();

        $this->operatingRule(key: ConsentRules::RULE, value: ['SA' => ConsentRules::TELL]);
        $open = $page();
        $this->assertMatchesRegularExpression('~name="closed_account_conversations_days"[^>]*value="180"~', $open);
        $this->assertStringContainsString('name="consent_rule_by_country[SA]"', $open);
        $this->assertMatchesRegularExpression('~value="tell_and_allow_to_refuse"\s+selected~', $open);
        $this->assertStringNotContainsString('name="analytics_require_consent"', $open, 'The rule by country has taken the place of the one switch.');

        $this->becomeAShopOf('FR');
        $fixed = $page();
        $this->assertStringContainsString('<select class="form-control" id="consent_rule_by_country_FR" disabled>', $fixed);
        $this->assertStringContainsString(e(translate('in_the_countries_of_the_european_union_the_european_economic_area_and_the_united_kingdom_a_visitor_is_always_asked_first_so_it_is_not_changed_here')), $fixed);
    }
}
