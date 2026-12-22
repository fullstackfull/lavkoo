<?php

namespace Tests\Feature\OperationalCosts;

use App\Http\Middleware\ModulePermissionMiddleware;
use App\Models\Admin;
use App\Models\SalesChannelAccount;
use App\Services\Storefront\StorefrontCatalog;
use Illuminate\Support\Facades\DB;
use Tests\Feature\SalesChannels\AdminSalesChannelsTestCase;
use Tests\Support\BuildsStaffScopeWorld;

/**
 * The account pages need the Sales channels permission, but the setting that makes the putting back of returned units automatic decides something the Operational costs module owns
 * (automatic cost layers and reversals of the cost of goods): a role that cannot decide a return by hand cannot switch it on, off or leave it changed. The permission middleware is
 * left on: admin 4 holds only Sales channels, the master admin holds both.
 *
 * An account sells in one market, so an employee whose countries name roles of their own (g:254) needs the permission in the market of the account.
 */
class AccountReturnSettingPermissionTest extends AdminSalesChannelsTestCase
{
    use BuildsStaffScopeWorld;

    protected function middlewareToDisable(): array
    {
        return array_values(array_filter(parent::middlewareToDisable(), static fn (string $class): bool => $class !== ModulePermissionMiddleware::class));
    }

    /** @return array<string, mixed> the account form as the page posts it, with the switch as given */
    private function form(int|string|null $autoRestock, array $overrides = []): array
    {
        $settings = ['storefront_code' => 'SA', 'integration_name' => 'PharmacyHub', 'accept_language' => 'ar', 'torod_reference_field' => 'order_number', 'auto_link_exact_barcode' => 0, 'prices_include_tax' => 1, 'route_cod_orders' => 0, 'carrier_codes' => 'smsa=SMSA'];
        if ($autoRestock !== null) {
            $settings['auto_restock_accepted_returns'] = $autoRestock;
        }

        return array_replace_recursive([
            'name' => 'Trendyol KSA', 'external_account_id' => '1234567', 'currency' => 'SAR', 'settings' => $settings, 'secrets' => ['api_key' => '', 'api_secret' => ''],
        ], $overrides);
    }

    private function autoRestock(SalesChannelAccount $account): bool
    {
        return (bool) $account->fresh()->setting('auto_restock_accepted_returns');
    }

    /** Admin 4, whose own role holds both permissions here: the role of their Saudi row holds the sales channels alone, the Emirati row names none. */
    private function signInWithBothPermissionsAndTheRoleOfSaudiArabiaHoldingOne(): void
    {
        (require database_path('migrations/2026_11_25_100000_add_storefront_country_to_products.php'))->up();
        StorefrontCatalog::flush();
        $this->runStaffScopeMigration();
        $this->beforeApplicationDestroyed(fn () => $this->rollBackStaffScopeMigration());
        $this->switchCountryRolesOn();
        $this->insertStaffRole(id: 90, modules: ['sales_channels', 'operational_costs']);
        DB::table('admins')->where('id', 4)->update(['admin_role_id' => 90]);
        $this->giveCountryWithRole(adminId: 4, country: 'SA', roleId: 4);
        $this->giveCountryWithRole(adminId: 4, country: 'AE', roleId: null);
        $this->actingAs(Admin::findOrFail(4), 'admin');
    }

    public function test_a_role_without_operational_costs_cannot_switch_on_the_automatic_putting_back_of_units(): void
    {
        $account = $this->trendyolAccount();
        $this->actingAs(Admin::findOrFail(4), 'admin');

        $this->post(route('admin.sales-channels.accounts.update', $account), $this->form(1))->assertRedirect();

        $this->assertFalse($this->autoRestock($account), 'Putting units back is an operational-costs decision; switching it on needs that permission too.');
    }

    public function test_a_role_without_operational_costs_changes_the_rest_of_the_account_and_leaves_the_switch_as_it_was(): void
    {
        $account = $this->trendyolAccount();
        $account->forceFill(['settings' => array_replace((array) $account->settings, ['auto_restock_accepted_returns' => true])])->save();
        $this->actingAs(Admin::findOrFail(4), 'admin');

        $this->post(route('admin.sales-channels.accounts.update', $account), $this->form(0, ['name' => 'Renamed by channels']))->assertRedirect();

        $this->assertSame('Renamed by channels', $account->fresh()->name);
        $this->assertTrue($this->autoRestock($account), 'The page posted 0 for a switch it showed disabled: that is not a decision to switch it off.');
    }

    public function test_a_role_without_operational_costs_creates_an_account_with_the_switch_off(): void
    {
        $this->actingAs(Admin::findOrFail(4), 'admin');

        $this->post(route('admin.sales-channels.accounts.store'), $this->form(1, ['channel' => 'trendyol', 'environment' => 'production', 'seller_id' => 0, 'secrets' => ['api_key' => 'key-abc-123', 'api_secret' => 'secret-xyz-789']]))->assertRedirect();

        $this->assertFalse($this->autoRestock(SalesChannelAccount::firstOrFail()));
    }

    public function test_the_page_shows_the_switch_to_a_role_without_the_permission_but_not_changeable_and_says_why(): void
    {
        $account = $this->trendyolAccount();
        $account->forceFill(['settings' => array_replace((array) $account->settings, ['auto_restock_accepted_returns' => true])])->save();

        $this->actingAs(Admin::findOrFail(4), 'admin');
        $restricted = $this->get(route('admin.sales-channels.accounts.show', $account))->assertOk()->getContent();
        $this->get(route('admin.sales-channels.accounts.create', ['channel' => 'trendyol']))->assertOk()->assertSee('id="trendyol-auto-restock"', false)->assertSee('disabled', false);

        $this->actingAs(Admin::findOrFail(1), 'admin');
        $master = $this->get(route('admin.sales-channels.accounts.show', $account))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<input[^>]*id="trendyol-auto-restock"[^>]*checked[^>]*disabled|<input[^>]*id="trendyol-auto-restock"[^>]*disabled[^>]*checked/', $restricted, 'It shows what is set, and it cannot be changed here.');
        $this->assertStringContainsString(e(translate('needs_the_operational_costs_permission')), $restricted);
        $this->assertDoesNotMatchRegularExpression('/<input[^>]*id="trendyol-auto-restock"[^>]*disabled/', $master);
        $this->assertStringNotContainsString(e(translate('needs_the_operational_costs_permission')), $master);
    }

    public function test_the_switch_is_changed_with_the_role_of_the_market_the_account_sells_in(): void
    {
        $saudi = $this->trendyolAccount();
        $emirati = $this->trendyolAccount(sellerId: '7654321');
        $emirati->forceFill(['name' => 'Trendyol UAE', 'settings' => array_replace((array) $emirati->settings, ['storefront_code' => 'AE'])])->save();
        $this->signInWithBothPermissionsAndTheRoleOfSaudiArabiaHoldingOne();

        $this->post(route('admin.sales-channels.accounts.update', $saudi), $this->form(1, ['name' => 'Renamed in Saudi Arabia']))->assertRedirect();
        $ofTheEmirates = $this->form(1, ['external_account_id' => '7654321', 'settings' => ['storefront_code' => 'AE']]);
        $this->post(route('admin.sales-channels.accounts.update', $emirati), $ofTheEmirates)->assertRedirect();

        $this->assertSame(['Renamed in Saudi Arabia', false], [$saudi->fresh()->name, $this->autoRestock($saudi)], 'the rest of the form is theirs, the switch is not');
        $this->assertTrue($this->autoRestock($emirati), 'and in the Emirates it is');
    }

    /** A form that moves an account changes the one that stands in the market it leaves; one that says nothing of the market leaves it where it is. */
    public function test_an_account_is_judged_where_it_stands_and_where_the_form_puts_it(): void
    {
        $saudi = $this->trendyolAccount();
        $emirati = $this->trendyolAccount(sellerId: '7654321');
        $emirati->forceFill(['settings' => array_replace((array) $emirati->settings, ['storefront_code' => 'AE', 'auto_restock_accepted_returns' => true])])->save();
        $this->signInWithBothPermissionsAndTheRoleOfSaudiArabiaHoldingOne();

        $this->post(route('admin.sales-channels.accounts.update', $saudi), $this->form(1, ['settings' => ['storefront_code' => 'AE']]))->assertRedirect();
        $this->assertSame(['AE', false], [$saudi->fresh()->setting('storefront_code'), $this->autoRestock($saudi)], 'the account is moved, and its switch is not');

        $silent = $this->form(0, ['external_account_id' => '7654321']);
        unset($silent['settings']['storefront_code']);
        $this->post(route('admin.sales-channels.accounts.update', $emirati), $silent)->assertRedirect();
        $this->assertSame(['AE', false], [$emirati->fresh()->setting('storefront_code'), $this->autoRestock($emirati)], 'the market it stands in answers for it');
    }

    public function test_a_new_account_takes_the_switch_with_the_role_of_the_market_it_is_described_in(): void
    {
        $this->signInWithBothPermissionsAndTheRoleOfSaudiArabiaHoldingOne();
        $new = ['channel' => 'trendyol', 'environment' => 'production', 'seller_id' => 0, 'secrets' => ['api_key' => 'key-abc-123', 'api_secret' => 'secret-xyz-789']];

        foreach (['SA' => '1111111', 'AE' => '2222222'] as $market => $sellerId) {
            $described = $this->form(1, $new + ['external_account_id' => $sellerId, 'settings' => ['storefront_code' => $market]]);
            $this->post(route('admin.sales-channels.accounts.store'), $described)->assertRedirect();
        }

        $this->assertSame(
            ['1111111' => false, '2222222' => true],
            SalesChannelAccount::query()->orderBy('external_account_id')->get()
                ->mapWithKeys(fn (SalesChannelAccount $account): array => [$account->external_account_id => $this->autoRestock($account)])->all(),
        );
    }

    public function test_the_master_admin_holds_both_permissions_and_changes_the_switch(): void
    {
        $account = $this->trendyolAccount();

        $this->post(route('admin.sales-channels.accounts.update', $account), $this->form(1))->assertRedirect();
        $this->assertTrue($this->autoRestock($account));

        $this->post(route('admin.sales-channels.accounts.update', $account), $this->form(0))->assertRedirect();
        $this->assertFalse($this->autoRestock($account));
    }
}
