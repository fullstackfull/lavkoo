<?php

namespace Tests\Feature\SalesChannels;

use App\Models\SalesChannelAccount;
use App\Services\SalesChannels\ChannelAccountService;
use App\Services\SalesChannels\Support\ChannelAccountCountry;
use App\Services\SalesChannels\Support\ChannelAccountEntity;
use App\Services\Storefront\LegalEntityRegistry;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use RuntimeException;
use Tests\Support\ActivatesStorefront;
use Tests\Support\BuildsLegalEntityWorld;

/**
 * Which market a channel account sells in, and which company it sells for (H2-06).
 *
 * Two facts the account never carried. Without the first, one Trendyol seller id was ONE account for the whole platform: a merchant selling
 * as the same seller in Saudi Arabia and the Emirates could not have an account for each, and the second was refused by a unique key with no
 * way round it. Without the second, every channel order of every market was implicitly the one company this platform has always had, so an
 * Emirati account's settled fees went into the Saudi books with nothing saying they did not belong there.
 *
 * The market lives in a COLUMN as well as in the setting an operator declares, because a unique key cannot be built on a setting -- and the
 * column is a materialisation of `ChannelAccountCountry`'s answer and never a second source of it, which is what the two "derived, not the
 * column" tests here are about.
 */
class ChannelAccountMarketAndCompanyTest extends AdminSalesChannelsTestCase
{
    use ActivatesStorefront;
    use BuildsLegalEntityWorld;

    private const MIGRATION = '2027_01_22_100000_add_storefront_and_entity_to_sales_channel_accounts.php';

    private const UNIQUE_AFTER = 'sca_channel_env_external_country_unique';

    private const UNIQUE_BEFORE = 'sca_channel_env_external_unique';

    protected function tearDown(): void
    {
        Schema::dropIfExists('legal_entities');
        parent::tearDown();
    }

    // ---- the market a column holds ------------------------------------------------------------------------

    public function test_an_account_carries_the_market_its_own_settings_name(): void
    {
        $this->assertSame('SA', $this->trendyolAccount()->fresh()->storefront_country, 'Trendyol names its storefront');
        $this->assertSame('SA', $this->amazonAccount()->fresh()->storefront_country, 'an Amazon account of the Saudi marketplace sells in Saudi Arabia');
        $this->assertSame('SA', $this->noonAccount()->fresh()->storefront_country, 'noon writes its country in lower case and the column keeps the market code');
    }

    public function test_an_account_whose_market_cannot_be_told_carries_none_rather_than_a_guess(): void
    {
        $twoCountries = $this->accountOf('amazon', ['region' => 'eu', 'marketplace_ids' => ['A17E79C6D8DWNP', 'A2VIGQ35RCS4UG']], 'A2SELLER');
        $turkish = $this->accountOf('trendyol', ['storefront_code' => '', 'integration_name' => 'PharmacyHub'], '7654321');

        $this->assertSame('', $twoCountries->fresh()->storefront_country, "two countries' marketplaces are not one market");
        $this->assertSame('', $turkish->fresh()->storefront_country, 'the Turkish marketplace is a market this platform has no storefront for');
    }

    public function test_the_column_follows_a_declaration_changed_in_the_same_save(): void
    {
        $this->activateStorefrontFor('AE');
        config(['gcc.storefronts.enabled' => true]);
        $account = $this->accountOf('amazon', ['region' => 'eu', 'marketplace_ids' => ['A2VIGQ35RCS4UG']], 'A3SELLER');

        app(ChannelAccountService::class)->update($account, ['settings' => ['storefront_country' => 'AE']], [], [], 1);

        $this->assertSame('AE', $account->fresh()->storefront_country);
    }

    public function test_the_market_is_read_for_the_account_and_not_for_the_employee_asking(): void
    {
        $this->activateStorefrontFor('AE');
        config(['gcc.storefronts.enabled' => true, 'gcc.staff.country_scope.enabled' => true]);
        $account = $this->accountOf('trendyol', ['storefront_code' => 'SA', 'integration_name' => 'PharmacyHub'], '1111111');

        request()->attributes->set('staff_countries', ['AE']);

        $this->assertSame('SA', app(ChannelAccountCountry::class)->columnValueFor($account), 'what is written about an account is a fact about the account');
    }

    // ---- one seller id, one account per market ------------------------------------------------------------

    public function test_one_seller_id_can_have_an_account_in_two_markets(): void
    {
        $saudi = $this->accountOf('trendyol', ['storefront_code' => 'SA', 'integration_name' => 'PharmacyHub'], '1234567');
        $emirati = $this->accountOf('trendyol', ['storefront_code' => 'AE', 'integration_name' => 'PharmacyHub'], '1234567');

        $this->assertSame('SA', $saudi->fresh()->storefront_country);
        $this->assertSame('AE', $emirati->fresh()->storefront_country);
        $this->assertSame(2, SalesChannelAccount::where('external_account_id', '1234567')->count());
    }

    /**
     * What this used to be, and why it changed. `AdminSalesChannelsAccountsTest::test_one_seller_id_is_one_account_per_channel_and_environment`
     * asserted that the SECOND account of a seller id was refused whatever market it named, which was the unique key as
     * `2026_11_07_100100` wrote it. H2-06's second criterion is that a seller id has an account per storefront, so the refusal is now
     * narrower: the same seller id in the same market is still one account, and the test above is its other half.
     */
    public function test_the_same_seller_id_in_the_same_market_is_still_one_account(): void
    {
        $this->accountOf('trendyol', ['storefront_code' => 'SA', 'integration_name' => 'PharmacyHub'], '1234567');

        $this->expectException(QueryException::class);
        $this->accountOf('trendyol', ['storefront_code' => 'SA', 'integration_name' => 'Other'], '1234567');
    }

    public function test_the_form_refuses_a_seller_id_already_connected_for_that_market_and_accepts_another_market(): void
    {
        $this->post(route('admin.sales-channels.accounts.store'), $this->form())->assertSessionHasNoErrors();

        $this->post(route('admin.sales-channels.accounts.store'), $this->form())->assertSessionHasErrors('external_account_id');
        $this->post(route('admin.sales-channels.accounts.store'), $this->form(['settings' => ['storefront_code' => 'AE']]))->assertSessionHasNoErrors();

        $this->assertSame(2, SalesChannelAccount::count());
    }

    public function test_the_form_reads_the_market_of_a_legacy_account_from_its_settings_and_not_from_the_empty_column(): void
    {
        $this->post(route('admin.sales-channels.accounts.store'), $this->form())->assertSessionHasNoErrors();
        // Every row saved before the column existed holds `''`. A form comparing columns would let a second account of the same market in.
        SalesChannelAccount::query()->update(['storefront_country' => '']);

        $this->post(route('admin.sales-channels.accounts.store'), $this->form())->assertSessionHasErrors('external_account_id');

        $this->assertSame(1, SalesChannelAccount::count());
    }

    public function test_the_same_seller_id_in_the_stage_environment_is_still_another_account(): void
    {
        $this->post(route('admin.sales-channels.accounts.store'), $this->form())->assertSessionHasNoErrors();
        $this->post(route('admin.sales-channels.accounts.store'), $this->form(['environment' => 'sandbox']))->assertSessionHasNoErrors();

        $this->assertSame(2, SalesChannelAccount::count());
    }

    // ---- the company an account sells for -----------------------------------------------------------------

    public function test_while_legal_entities_are_off_an_account_names_no_company_whatever_is_sent(): void
    {
        $this->runLegalEntityMigrations();
        $entity = $this->registerEntity('SA');
        config(['gcc.storefronts.legal_entities.enabled' => false]);
        app(LegalEntityRegistry::class)->flush();

        $account = $this->accountOf('trendyol', ['storefront_code' => 'SA', 'integration_name' => 'PharmacyHub'], '1234567', entityId: $entity->id);

        $this->assertNull($account->fresh()->legal_entity_id);
        $this->assertFalse(app(ChannelAccountEntity::class)->isRecorded());
    }

    public function test_an_account_sells_for_the_company_registered_for_its_market(): void
    {
        $this->turnTheRegistryOn();
        $saudi = $this->registerEntity('SA');
        $emirati = $this->registerEntity('AE');

        $account = $this->accountOf('trendyol', ['storefront_code' => 'SA', 'integration_name' => 'PharmacyHub'], '1234567', entityId: $saudi->id);

        $this->assertSame((int) $saudi->id, $account->fresh()->legal_entity_id);
        $this->assertNotSame((int) $emirati->id, $account->fresh()->legal_entity_id);
    }

    public function test_another_markets_company_is_refused(): void
    {
        $this->turnTheRegistryOn();
        $this->registerEntity('SA');
        $emirati = $this->registerEntity('AE');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('registered for SA');
        $this->accountOf('trendyol', ['storefront_code' => 'SA', 'integration_name' => 'PharmacyHub'], '1234567', entityId: $emirati->id);
    }

    public function test_an_account_whose_market_cannot_be_told_may_name_no_company(): void
    {
        $this->turnTheRegistryOn();
        $saudi = $this->registerEntity('SA');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('does not say which market it sells in');
        $this->accountOf('amazon', ['region' => 'eu', 'marketplace_ids' => ['A17E79C6D8DWNP', 'A2VIGQ35RCS4UG']], 'A2SELLER', entityId: $saudi->id);
    }

    public function test_a_market_with_no_registered_company_leaves_the_account_naming_none(): void
    {
        $this->turnTheRegistryOn();
        $this->registerEntity('SA');

        $account = $this->accountOf('trendyol', ['storefront_code' => 'AE', 'integration_name' => 'PharmacyHub'], '1234567');

        $this->assertNull($account->fresh()->legal_entity_id);
        $this->assertNull(app(ChannelAccountEntity::class)->forAccount($account->fresh()));
    }

    public function test_changing_the_company_withdraws_the_connection_result_the_approvals_and_the_write_permission(): void
    {
        $this->turnTheRegistryOn();
        $saudi = $this->registerEntity('SA');
        $account = $this->accountOf('trendyol', ['storefront_code' => 'SA', 'integration_name' => 'PharmacyHub'], '1234567');
        $this->connected($account);
        $account->forceFill(['capabilities' => ['connection_test', 'read_only_sync', 'product_sync'], 'capability_approvals' => ['price_publishing' => ['by' => 1]], 'write_enabled' => true, 'dry_run' => false])->save();

        app(ChannelAccountService::class)->update($account, ['legal_entity_id' => $saudi->id], [], [], 1);

        $after = $account->fresh();
        $this->assertSame((int) $saudi->id, $after->legal_entity_id);
        $this->assertSame('untested', $after->connection_status);
        $this->assertSame(['connection_test'], $after->capabilities);
        $this->assertSame([], $after->capability_approvals);
        $this->assertFalse($after->write_enabled);
        $this->assertTrue($after->dry_run);
    }

    public function test_moving_an_account_to_another_market_drops_the_company_it_can_no_longer_sell_for(): void
    {
        $this->turnTheRegistryOn();
        $saudi = $this->registerEntity('SA');
        $account = $this->accountOf('trendyol', ['storefront_code' => 'SA', 'integration_name' => 'PharmacyHub'], '1234567', entityId: $saudi->id);

        app(ChannelAccountService::class)->update($account, ['settings' => ['storefront_code' => 'AE']], [], [], 1);

        $after = $account->fresh();
        $this->assertSame('AE', $after->storefront_country);
        $this->assertNull($after->legal_entity_id, 'the Saudi company cannot sell in the Emirates');
    }

    public function test_a_save_that_chooses_no_company_keeps_the_one_the_account_already_names(): void
    {
        $this->turnTheRegistryOn();
        $saudi = $this->registerEntity('SA');
        $account = $this->accountOf('trendyol', ['storefront_code' => 'SA', 'integration_name' => 'PharmacyHub'], '1234567', entityId: $saudi->id);

        app(ChannelAccountService::class)->update($account, ['name' => 'Renamed'], [], [], 1);

        $this->assertSame((int) $saudi->id, $account->fresh()->legal_entity_id);
    }

    public function test_the_account_page_offers_the_company_of_its_market_and_no_other(): void
    {
        $this->turnTheRegistryOn();
        $saudi = $this->registerEntity('SA');
        $emirati = $this->registerEntity('AE');
        $account = $this->accountOf('trendyol', ['storefront_code' => 'SA', 'integration_name' => 'PharmacyHub'], '1234567');

        $html = $this->get(route('admin.sales-channels.accounts.show', $account))->assertOk()->getContent();

        $this->assertStringContainsString('name="legal_entity_id"', $html);
        $this->assertStringContainsString($saudi->legal_name, $html);
        $this->assertStringNotContainsString($emirati->legal_name, $html, "another market's company is not on the list");

        $this->post(route('admin.sales-channels.accounts.update', $account), $this->form(['legal_entity_id' => $saudi->id]))->assertSessionHasNoErrors();
        $this->assertSame((int) $saudi->id, $account->fresh()->legal_entity_id);
    }

    public function test_the_company_is_not_on_the_page_while_the_registry_is_off_and_never_on_the_create_form(): void
    {
        $offAccount = $this->accountOf('trendyol', ['storefront_code' => 'SA', 'integration_name' => 'PharmacyHub'], '1234567');
        $this->assertStringNotContainsString('name="legal_entity_id"', $this->get(route('admin.sales-channels.accounts.show', $offAccount))->assertOk()->getContent());

        $this->turnTheRegistryOn();
        $this->registerEntity('SA');

        // The market is not settled until the form is saved, so there is no company to offer yet; it is chosen on the account page after.
        $this->assertStringNotContainsString('name="legal_entity_id"', $this->get(route('admin.sales-channels.accounts.create', ['channel' => 'trendyol']))->assertOk()->getContent());
    }

    public function test_a_market_with_no_registered_company_says_so_instead_of_offering_a_list(): void
    {
        $this->turnTheRegistryOn();
        $this->registerEntity('SA');
        $account = $this->accountOf('trendyol', ['storefront_code' => 'AE', 'integration_name' => 'PharmacyHub'], '1234567');

        $html = $this->get(route('admin.sales-channels.accounts.show', $account))->assertOk()->getContent();

        $this->assertStringNotContainsString('name="legal_entity_id"', $html);
        $this->assertStringContainsString(translate('no_company_is_registered_for_this_market'), $html);
    }

    // ---- the schema ---------------------------------------------------------------------------------------

    public function test_the_migration_adds_both_columns_and_widens_the_key_and_runs_twice(): void
    {
        $this->assertTrue(Schema::hasColumn('sales_channel_accounts', 'storefront_country'));
        $this->assertTrue(Schema::hasColumn('sales_channel_accounts', 'legal_entity_id'));
        $this->assertTrue($this->hasIndex(self::UNIQUE_AFTER), 'the wide key is there');
        $this->assertFalse($this->hasIndex(self::UNIQUE_BEFORE), 'the narrow key went once the wide one was there');

        (require database_path('migrations/' . self::MIGRATION))->up();

        $this->assertTrue($this->hasIndex(self::UNIQUE_AFTER), 'a second run changes nothing');
    }

    public function test_the_rollback_is_refused_once_an_account_names_a_market_or_a_company(): void
    {
        $migration = require database_path('migrations/' . self::MIGRATION);
        $this->accountOf('trendyol', ['storefront_code' => 'SA', 'integration_name' => 'PharmacyHub'], '1234567');

        try {
            $migration->down();
            $this->fail('the rollback should have been refused');
        } catch (RuntimeException $refusal) {
            $this->assertStringContainsString('name the market they sell in', $refusal->getMessage());
        }

        SalesChannelAccount::query()->update(['storefront_country' => '', 'legal_entity_id' => 7]);

        try {
            $migration->down();
            $this->fail('the rollback should have been refused');
        } catch (RuntimeException $refusal) {
            $this->assertStringContainsString('name the company they sell for', $refusal->getMessage());
        }

        $this->assertTrue(Schema::hasColumn('sales_channel_accounts', 'storefront_country'), 'nothing was dropped');
    }

    public function test_the_rollback_puts_the_narrow_key_back_while_no_account_names_a_market(): void
    {
        $migration = require database_path('migrations/' . self::MIGRATION);

        $migration->down();

        $this->assertFalse(Schema::hasColumn('sales_channel_accounts', 'storefront_country'));
        $this->assertFalse(Schema::hasColumn('sales_channel_accounts', 'legal_entity_id'));
        $this->assertTrue($this->hasIndex(self::UNIQUE_BEFORE), 'one seller id is one account again');

        $migration->up();
    }

    // ---- the backfill -------------------------------------------------------------------------------------

    public function test_the_backfill_reports_before_it_writes_and_leaves_an_untellable_market_alone(): void
    {
        $saudi = $this->accountOf('trendyol', ['storefront_code' => 'SA', 'integration_name' => 'PharmacyHub'], '1234567');
        $twoCountries = $this->accountOf('amazon', ['region' => 'eu', 'marketplace_ids' => ['A17E79C6D8DWNP', 'A2VIGQ35RCS4UG']], 'A2SELLER');
        SalesChannelAccount::query()->update(['storefront_country' => '']);

        $this->artisan('sales-channels:account-market-backfill')->assertSuccessful();
        $this->assertSame('', $saudi->fresh()->storefront_country, 'a run with no option writes nothing');

        $this->artisan('sales-channels:account-market-backfill', ['--write' => true])->assertSuccessful();

        $this->assertSame('SA', $saudi->fresh()->storefront_country);
        $this->assertSame('', $twoCountries->fresh()->storefront_country, 'a market nobody can tell is left empty rather than guessed');
    }

    // ---- helpers ------------------------------------------------------------------------------------------

    /** @param array<string, mixed> $settings */
    private function accountOf(string $channel, array $settings, string $sellerId, ?int $entityId = null): SalesChannelAccount
    {
        return app(ChannelAccountService::class)->create(
            array_filter([
                'channel' => $channel,
                'name' => strtoupper($channel) . ' ' . $sellerId,
                'external_account_id' => $sellerId,
                'settings' => $settings,
                'legal_entity_id' => $entityId,
            ], static fn (mixed $value): bool => $value !== null),
            $this->secretsOf($channel),
            adminId: 1,
        );
    }

    /** @return array<string, string> */
    private function secretsOf(string $channel): array
    {
        return match ($channel) {
            'amazon' => ['lwa_client_id' => 'amzn1.application-oa2-client.test', 'lwa_client_secret' => 'client-secret-xyz', 'refresh_token' => 'Atzr|refresh-token-abc'],
            'noon' => ['key_id' => 'key-abc', 'project_code' => 'proj_x'],
            default => ['api_key' => 'key-abc-123', 'api_secret' => 'secret-xyz-789'],
        };
    }

    /** @return array<string, mixed> */
    private function form(array $overrides = []): array
    {
        return array_replace_recursive([
            'channel' => 'trendyol', 'name' => 'Trendyol KSA', 'environment' => 'production', 'seller_id' => 0, 'external_account_id' => '1234567', 'currency' => 'SAR',
            'settings' => [
                'storefront_code' => 'SA', 'integration_name' => 'PharmacyHub', 'accept_language' => 'ar', 'torod_reference_field' => 'order_number',
                'auto_link_exact_barcode' => 0, 'prices_include_tax' => 1, 'route_cod_orders' => 0, 'carrier_codes' => '',
            ],
            'secrets' => ['api_key' => 'key-abc-123', 'api_secret' => 'secret-xyz-789'],
        ], $overrides);
    }

    private function turnTheRegistryOn(): void
    {
        $this->runLegalEntityMigrations();
        $this->activateStorefrontFor('AE');
        $this->turnLegalEntitiesOn();
    }

    private function hasIndex(string $name): bool
    {
        return collect(Schema::getIndexes('sales_channel_accounts'))->contains(static fn (array $index): bool => $index['name'] === $name);
    }
}
