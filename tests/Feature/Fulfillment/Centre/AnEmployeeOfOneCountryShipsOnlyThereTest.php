<?php

namespace Tests\Feature\Fulfillment\Centre;

use App\Services\Fulfillment\Decision\Data\AccountOfACompany;
use Tests\Support\BuildsStaffScopeWorld;

/** Who works for one country reads and changes the accounts of that country. The rules are of every market at once, so they are not theirs. */
class AnEmployeeOfOneCountryShipsOnlyThereTest extends WhoShipsTestCase
{
    use BuildsStaffScopeWorld;

    private AccountOfACompany $theirs;

    private AccountOfACompany $another;

    private AccountOfACompany $nobodys;

    protected function setUp(): void
    {
        parent::setUp();
        // The scopes wait for the market of a product, so without its column they would restrict nobody.
        (require database_path('migrations/2026_11_25_100000_add_storefront_country_to_products.php'))->up();
        $this->runStaffScopeMigration();
        $this->theirs = $this->carrierAccount('bosta', 'Bosta of Kuwait', facts: ['storefront_country' => 'KW']);
        $this->another = $this->carrierAccount('bosta', 'Bosta of Oman', facts: ['storefront_country' => 'OM']);
        $this->nobodys = $this->carrierAccount('bosta', 'Bosta of no shop', facts: ['storefront_country' => null]);
        $employee = $this->asAnEmployeeWith('business_settings');
        $this->switchStaffScopesOn();
        $this->giveCountries(adminId: $employee->id, countries: ['KW']);
        $this->signInAsStaff($employee->id);
    }

    public function test_the_list_holds_the_accounts_of_their_country(): void
    {
        $this->get(route('admin.fulfillment-providers.who-ships.index'))->assertOk()
            ->assertSee('Bosta of Kuwait')->assertDontSee('Bosta of Oman')->assertDontSee('Bosta of no shop')->assertDontSee(translate('rules_of_shipping'));
    }

    public function test_every_page_of_another_account_is_closed(): void
    {
        foreach (['account', 'work', 'roads'] as $page) {
            $this->get($this->at($this->theirs, $page))->assertOk();
            foreach ([$this->another, $this->nobodys] as $account) {
                $this->assertContains($this->get($this->at($account, $page))->status(), [302, 403, 404], $page);
            }
        }
    }

    public function test_an_account_is_not_moved_out_of_their_country(): void
    {
        $this->post($this->at($this->theirs, 'update'), ['name' => 'Bosta of Kuwait', 'storefront_country' => 'OM', 'environment' => 'test']);

        $this->assertSame('KW', $this->row($this->theirs)->storefront_country);
    }

    public function test_the_rules_and_the_trial_are_closed(): void
    {
        foreach (['rules', 'try'] as $page) {
            $this->assertContains($this->get(route('admin.fulfillment-providers.who-ships.' . $page))->status(), [302, 403, 404], $page);
        }
    }

    public function test_the_report_is_of_their_market(): void
    {
        config(['gcc.storefronts.enabled' => true, 'gcc.storefronts.active' => ['SA', 'KW', 'OM']]);
        $markets = $this->get(route('admin.fulfillment-providers.who-ships.report', ['market' => 'OM']));

        $markets->assertSessionHasErrors('market');
        $this->get(route('admin.fulfillment-providers.who-ships.report'))->assertOk()->assertViewHas('markets', ['KW']);
    }

    public function test_the_units_of_every_warehouse_together_are_closed(): void
    {
        $this->get(route('admin.fulfillment-providers.where-goods-stand'))->assertNotFound();
        $this->post(route('admin.fulfillment-providers.where-goods-stand.save', 1), ['stops_when_old' => 1])->assertNotFound();
    }
}
