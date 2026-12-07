<?php

namespace Tests\Feature\Catalog;

use App\Enums\Fulfillment\ProviderCode;
use App\Models\ProviderCatalogItem;
use App\Services\Catalog\ProductCodeScope;
use App\Services\Fulfillment\Data\ImportResult;
use App\Services\Storefront\StorefrontCatalog;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Fulfillment\M5aznTestCase;
use Tests\Support\BuildsCodeScopeCatalog;

/**
 * A10: an M5AZN item is parked for review when its SKU or barcode is already used by a product of the country the item would be imported
 * into. With the switch off that is a product of any country, as before.
 *
 * And WHICH country that is, which is the half this file was written without: the connection's own, read by `ProviderStorefrontCountry` --
 * its `storefront_country` setting, then M5AZN's own `country_code`, then the default storefront's. The matching half of this feature already
 * asked that question (it is what narrows the suggestions a staged item is offered); the create half wrote the default storefront's country
 * whatever the connection served, so a Kuwaiti warehouse's item became a SAUDI product and then never matched its own connection again.
 */
class M5aznImporterCodeScopeTest extends M5aznTestCase
{
    use BuildsCodeScopeCatalog;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutImageDownloads();
        $this->addStorefrontCountryColumn();
    }

    protected function tearDown(): void
    {
        StorefrontCatalog::flush();

        parent::tearDown();
    }

    private function imported(): ImportResult
    {
        $this->stage();

        return $this->importer()->import($this->staged()->id);
    }

    public function test_with_the_switch_off_a_sku_held_by_a_product_of_another_country_still_parks_the_item(): void
    {
        $this->makeProduct(900, null, ['code' => 'VC1000', 'storefront_country' => 'KW']);

        $result = $this->imported();

        $this->assertSame(ImportResult::NEEDS_REVIEW, $result->outcome);
        $this->assertSame('sku_or_barcode_already_used_by_another_product', $result->reason);
    }

    public function test_with_the_switch_off_a_barcode_held_by_a_product_of_another_country_still_parks_the_item(): void
    {
        $this->makeProduct(900, null, ['code' => 'OTHER', 'barcode' => '6281000000011', 'storefront_country' => 'KW']);

        $this->assertSame(ImportResult::NEEDS_REVIEW, $this->imported()->outcome);
    }

    public function test_with_the_switch_on_a_sku_held_only_by_another_country_does_not_park_the_item(): void
    {
        $this->scopeCodesByCountry();
        $this->makeProduct(900, null, ['code' => 'VC1000', 'barcode' => 'OTHERBARCODE', 'storefront_country' => 'KW']);

        $result = $this->imported();

        $this->assertSame(ImportResult::IMPORTED, $result->outcome);
        $this->assertSame('VC1000', DB::table('products')->where('id', $result->productId)->value('code'));
    }

    public function test_with_the_switch_on_a_barcode_held_only_by_another_country_does_not_park_the_item(): void
    {
        $this->scopeCodesByCountry();
        $this->makeProduct(900, null, ['code' => 'OTHER', 'barcode' => '6281000000011', 'storefront_country' => 'KW']);

        $this->assertSame(ImportResult::IMPORTED, $this->imported()->outcome);
    }

    public function test_with_the_switch_on_a_sku_held_in_the_country_the_item_is_imported_into_parks_it(): void
    {
        $this->scopeCodesByCountry();
        $this->makeProduct(900, null, ['code' => 'VC1000', 'storefront_country' => 'SA']);

        $result = $this->imported();

        $this->assertSame(ImportResult::NEEDS_REVIEW, $result->outcome);
        $this->assertSame('sku_or_barcode_already_used_by_another_product', $result->reason);
        $this->assertSame(1, DB::table('products')->count());
    }

    public function test_with_the_switch_on_a_barcode_held_in_the_country_the_item_is_imported_into_parks_it(): void
    {
        $this->scopeCodesByCountry();
        $this->makeProduct(900, null, ['code' => 'OTHER', 'barcode' => '6281000000011', 'storefront_country' => 'SA']);

        $this->assertSame(ImportResult::NEEDS_REVIEW, $this->imported()->outcome);
    }

    public function test_the_item_is_checked_in_the_country_it_is_written_to(): void
    {
        $this->scopeCodesByCountry();

        $result = $this->imported();

        $this->assertSame(ProductCodeScope::TABLE_DEFAULT_COUNTRY, DB::table('products')->where('id', $result->productId)->value('storefront_country'));
    }

    /** @return list<string> the statements that wrote a product row */
    private function productInserts(callable $import): array
    {
        $statements = [];
        DB::listen(static function ($query) use (&$statements): void {
            if (preg_match('/^insert into [`"]products[`"]/', $query->sql) === 1) {
                $statements[] = $query->sql;
            }
        });
        $import();

        return $statements;
    }

    public function test_the_row_names_its_country_only_while_the_switch_is_on(): void
    {
        $off = $this->productInserts(fn () => $this->imported());
        DB::table('products')->delete();
        DB::table('provider_product_mappings')->delete();
        ProviderCatalogItem::query()->update(['status' => ProviderCatalogItem::STATUS_NEW]);
        $this->scopeCodesByCountry();
        $on = $this->productInserts(fn () => $this->importer()->import($this->staged()->id));

        $this->assertCount(1, $off);
        $this->assertStringNotContainsString('storefront_country', $off[0], 'the row is what it always was');
        $this->assertCount(1, $on);
        $this->assertStringContainsString('storefront_country', $on[0], 'what was checked is what is written');
    }

    public function test_a_missing_column_acts_as_off(): void
    {
        $this->scopeCodesByCountry();
        $this->makeProduct(900, null, ['code' => 'VC1000', 'storefront_country' => 'KW']);
        $this->dropStorefrontCountryColumn();

        $this->assertSame(ImportResult::NEEDS_REVIEW, $this->imported()->outcome);
    }

    public function test_an_operator_can_still_force_the_import_whatever_the_country(): void
    {
        $this->scopeCodesByCountry();
        $this->makeProduct(900, null, ['code' => 'VC1000', 'storefront_country' => 'SA']);
        $this->stage();

        $result = $this->importer()->import($this->staged()->id, force: true);

        $this->assertSame(ImportResult::IMPORTED, $result->outcome);
        $this->assertSame(ProviderCatalogItem::STATUS_IMPORTED, $this->staged()->status);
    }

    public function test_an_item_without_a_sku_or_barcode_is_never_parked_by_the_check(): void
    {
        $this->scopeCodesByCountry();
        $this->makeProduct(900, null, ['code' => 'VC1000', 'storefront_country' => 'SA']);
        $this->stage([['id' => 777, 'name' => 'No identifiers', 'quantity' => 3, 'cost' => 1.0, 'price' => 2.0]]);

        $this->assertSame(ImportResult::IMPORTED, $this->importer()->import($this->staged('777')->id)->outcome);
    }

    // ---- which country the item is created in ----------------------------------------------------------------------------------

    public function test_an_item_is_created_in_the_country_its_connection_serves(): void
    {
        $this->scopeCodesByCountry();
        $this->connectionServes('KW');
        $this->m5aznServesTheRoute('KW');

        $result = $this->imported();

        $this->assertSame(ImportResult::IMPORTED, $result->outcome);
        $this->assertSame('KW', DB::table('products')->where('id', $result->productId)->value('storefront_country'));
    }

    public function test_the_providers_own_country_setting_decides_where_the_item_is_created(): void
    {
        $this->scopeCodesByCountry();
        $this->connectionServes('ae', under: 'country_code');
        $this->m5aznServesTheRoute('AE');

        $result = $this->imported();

        $this->assertSame(ImportResult::IMPORTED, $result->outcome);
        $this->assertSame('AE', DB::table('products')->where('id', $result->productId)->value('storefront_country'), 'M5AZN already names the country it sells in');
    }

    public function test_a_sku_held_in_the_default_market_does_not_park_an_item_imported_into_another_one(): void
    {
        $this->scopeCodesByCountry();
        $this->connectionServes('KW');
        $this->m5aznServesTheRoute('KW');
        $this->makeProduct(900, null, ['code' => 'VC1000', 'barcode' => '6281000000011', 'storefront_country' => 'SA']);

        $this->assertSame(ImportResult::IMPORTED, $this->imported()->outcome, 'the check asked the Saudi catalogue for a Kuwaiti import');
    }

    public function test_with_the_switch_off_the_country_the_connection_serves_changes_nothing(): void
    {
        $this->connectionServes('KW');
        $this->makeProduct(900, null, ['code' => 'VC1000', 'storefront_country' => 'SA']);

        $this->assertSame(ImportResult::NEEDS_REVIEW, $this->imported()->outcome, 'with the scope off a code is one product everywhere');
    }

    /**
     * The carrier's coverage is asked AFTER the product is created, by the one service that may own a product -- so an import into a market
     * the carrier has not declared a route for lands as a product nobody fulfils, parked with the market named. That is Q-33 in force, not a
     * defect of this change: before it, the same item was created as a SAUDI product and assigned, which is the outcome that hid the question.
     */
    public function test_an_import_into_a_market_the_carrier_has_not_declared_is_parked_with_the_market_named(): void
    {
        $this->scopeCodesByCountry();
        $this->connectionServes('KW');

        $result = $this->imported();

        $this->assertSame(ImportResult::NEEDS_REVIEW, $result->outcome);
        $this->assertSame('assignment_refused:fulfillment_provider_does_not_serve_the_products_market', $result->reason);
        $this->assertSame('KW', DB::table('products')->where('id', 1)->value('storefront_country'));
        $this->assertNull(DB::table('products')->where('id', 1)->value('fulfillment_provider'), 'a product nobody fulfils, not a Saudi one');
    }

    public function test_nothing_is_created_for_a_connection_that_names_a_market_we_have_no_storefront_for(): void
    {
        $this->scopeCodesByCountry();
        $this->connectionServes('EG');

        $result = $this->imported();

        $this->assertSame(ImportResult::NEEDS_REVIEW, $result->outcome);
        $this->assertSame('connection_serves_no_storefront_of_ours', $result->reason);
        $this->assertSame(0, DB::table('products')->count(), 'every product of ours would be another country\'s');
    }

    public function test_with_the_switch_off_a_connection_that_names_a_market_we_have_no_storefront_for_imports_as_before(): void
    {
        $this->connectionServes('EG');

        $this->assertSame(ImportResult::IMPORTED, $this->imported()->outcome);
    }

    /**
     * The country this connection works against, written where `ProviderStorefrontCountry` reads it.
     *
     * Both settings of the chain are written, because a real M5AZN connection ALWAYS carries one: `country_code` is in the adapter's own
     * defaults as `SA`, so a test that writes only `storefront_country` leaves a second country named behind it. Pass `under` to name the
     * country in one setting alone and empty the other, which is how the fallback is driven: an empty setting names nothing.
     */
    private function connectionServes(string $country, ?string $under = null): void
    {
        $named = $under === null
            ? ['storefront_country' => $country, 'country_code' => $country]
            : ['storefront_country' => '', 'country_code' => '', $under => $country];

        $row = DB::table('integration_settings')->where('provider', ProviderCode::M5azn->value);
        $settings = json_decode((string) $row->value('settings'), true);
        $row->update(['settings' => json_encode(array_merge(is_array($settings) ? $settings : [], $named))]);
    }

    /** H1-02's coverage: the domestic route of a market this carrier is declared for, beside the Saudi one it ships with. */
    private function m5aznServesTheRoute(string $market): void
    {
        config(['fulfillment.providers.m5azn.routes' => ['SA:SA', $market . ':' . $market]]);
    }
}
