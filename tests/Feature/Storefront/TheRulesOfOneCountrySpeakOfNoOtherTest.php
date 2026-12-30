<?php

namespace Tests\Feature\Storefront;

use App\Http\Controllers\Admin\Settings\PlatformPolicyController;
use App\Models\Admin;
use App\Services\Platform\Policy;
use App\Services\Staff\DoorsOfTheRoles;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ViewErrorBag;
use Tests\Support\BuildsBusinessPages;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * The operating rules and the form of a role explained themselves by countries the shop does not sell in: who approves in which country, which employee is given which
 * countries, which market a visitor lands in. A shop of one country reads the same rules and the same rights in words about itself (DEF-PORT-161).
 */
class TheRulesOfOneCountrySpeakOfNoOtherTest extends TestCase
{
    use BuildsBusinessPages;
    use RestoresLanguageFiles;

    private const COUNTRIES_OF_AN_EMPLOYEE = 'second_approver_for_staff_countries';

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildBusinessPageTables();
        View::getFinder()->prependLocation(base_path('tests/Support/panel-views'));
        View::share('errors', new ViewErrorBag());
        config(['gcc.storefronts.enabled' => false, 'gcc.storefronts.default_country' => 'SA']);
        $this->actingAs((new Admin)->forceFill(['id' => 1, 'admin_role_id' => 1]), 'admin');
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    public function test_the_rules_explain_themselves_in_words_about_the_country_of_the_shop(): void
    {
        $words = $this->whatTheRulesSayOfOneCountryAndOfSeveral();
        $ofOne = $this->pageOfTheRules('second_approver');
        foreach ($words as [$one, $several]) {
            $this->assertStringContainsString(e($one), $ofOne);
            $this->assertStringNotContainsString(e($several), $ofOne);
        }

        $this->sellInSeveralCountries();

        $ofSeveral = $this->pageOfTheRules('second_approver');
        foreach ($words as [, $several]) {
            $this->assertStringContainsString(e($several), $ofSeveral);
        }
    }

    public function test_the_rule_about_the_countries_of_an_employee_is_asked_where_there_are_some_or_where_it_is_on(): void
    {
        $asked = fn (): bool => str_contains($this->pageOfTheRules('second_approver'), 'name="' . self::COUNTRIES_OF_AN_EMPLOYEE . '"');

        $this->assertFalse($asked());

        app(Policy::class)->save([self::COUNTRIES_OF_AN_EMPLOYEE => '1']);
        $this->app->forgetInstance(Policy::class);
        $this->assertTrue($asked(), 'a rule that is on can be switched off');

        app(Policy::class)->save([self::COUNTRIES_OF_AN_EMPLOYEE => '0']);
        $this->app->forgetInstance(Policy::class);
        $this->assertFalse($asked());

        $this->sellInSeveralCountries();

        $this->assertTrue($asked());
    }

    /** The four rights are asked about either way, because one of them is what starts the selling in several countries. */
    public function test_the_rights_over_the_countries_are_named_by_what_they_do_in_this_shop(): void
    {
        $room = static fn (): array => DoorsOfTheRoles::behindTheDoors()['storefronts'];
        $ofOne = $room();

        $this->assertSame(translate('legal_texts_and_selling_in_several_countries'), $ofOne['name']);
        $this->assertContains(translate('may_prepare_the_countries_to_sell_in_later'), $ofOne['rights']);
        $this->assertContains(translate('may_start_selling_in_several_countries'), $ofOne['rights']);

        $this->sellInSeveralCountries();

        $this->assertSame(array_keys($ofOne['rights']), array_keys($room()['rights']));
        $this->assertSame(translate('markets_and_their_legal_texts'), $room()['name']);
        $this->assertContains(translate('may_open_and_pause_a_market'), $room()['rights']);
        $this->assertContains(translate('may_choose_the_market_a_visitor_lands_in'), $room()['rights']);
    }

    /** @return list<array{0: string, 1: string}> */
    private function whatTheRulesSayOfOneCountryAndOfSeveral(): array
    {
        return [
            [translate('an_action_switched_on_here_changes_nothing_until_another_administrator_of_the_same_module_approves_it'), translate('an_action_switched_on_here_changes_nothing_until_another_administrator_of_the_same_module_and_country_approves_it')],
            [translate('maintenance_mode_and_the_in_house_shop'), translate('the_state_of_a_country_store_the_default_store_maintenance_mode_and_the_in_house_shop')],
            [translate('a_shipment_sent_by_hand'), translate('a_shipment_sent_by_hand_and_a_marketplace_order_let_through_after_its_market_stopped')],
            [translate('the_terms_the_policies_and_the_other_pages_of_the_shop'), translate('the_pages_every_store_shares_a_legal_text_of_one_country_always_needs_somebody_who_did_not_write_it')],
        ];
    }

    private function pageOfTheRules(string $group): string
    {
        return app(PlatformPolicyController::class)->index(request(), $group)->render();
    }

    private function sellInSeveralCountries(): void
    {
        config(['gcc.storefronts.enabled' => true]);
    }
}
