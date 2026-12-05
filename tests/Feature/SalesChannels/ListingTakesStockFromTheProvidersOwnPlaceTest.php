<?php

namespace Tests\Feature\SalesChannels;

use App\Models\InventoryLocation;
use App\Models\SalesChannelAccount;
use App\Models\SalesChannelProductMapping;
use App\Services\Fulfillment\FulfillmentSchema;
use App\Services\SalesChannels\Inventory\Allocation\PoolWarnings;
use App\Services\SalesChannels\Inventory\InventoryLocationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

use Tests\Support\BuildsSalesChannelSchema;
use Tests\Support\CreatesChannelAccounts;
use Tests\TestCase;

/**
 * A listing that takes its stock from somewhere other than where the product's own provider keeps it is flagged to the person who
 * just changed it (`PoolWarnings::OTHER_LOCATION`, C2-07).
 *
 * The warning exists because the two facts are recorded in different places and nothing makes them agree: a listing names the
 * location it draws from (`sales_channel_product_mappings.stock_location_id`) while the product names the provider that holds its
 * stock (`products.fulfillment_provider`). Set them to different providers and the listing publishes a quantity that the place it
 * would be picked from does not hold -- an oversell that neither record is wrong enough to prevent on its own.
 *
 * The tracker row for this criterion read `PoolWarnings::OTHER_LOCATION; no test found by name`, which was true: nothing in `tests/`
 * named this class. A criterion whose evidence is a constant's name is a criterion nobody can re-check, so this drives the decision
 * instead -- including the two silences, which matter more than the warning here, because on today's platform no product carries a
 * provider at all and this warning must therefore never fire.
 */
class ListingTakesStockFromTheProvidersOwnPlaceTest extends TestCase
{
    use BuildsSalesChannelSchema;
    use CreatesChannelAccounts;

    private const PRODUCT = 7711;

    private SalesChannelAccount $account;

    private InventoryLocation $torod;

    private InventoryLocation $own;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildSalesChannelSchema();
        Http::preventStrayRequests();
        FulfillmentSchema::flush();

        [$this->torod, , $this->own] = app(InventoryLocationService::class)->ensureDefaults();
        $this->account = $this->noonAccount();
    }

    /** The warning this criterion is about, or null -- read off the service the admin screen reads it off. */
    private function warningFor(InventoryLocation $location): ?array
    {
        $warnings = app(PoolWarnings::class)->after($this->listingAt($location));

        return collect($warnings)->firstWhere('code', PoolWarnings::OTHER_LOCATION);
    }

    private function listingAt(InventoryLocation $location): SalesChannelProductMapping
    {
        return SalesChannelProductMapping::create([
            'account_id' => $this->account->id, 'product_id' => self::PRODUCT, 'listing_key' => 'LK-1', 'external_sku' => 'SKU-1',
            'external_barcode' => 'BC-1', 'status' => 'mapped', 'stock_location_id' => $location->id, 'fulfillment_mode' => 'fbpi',
            'inventory_publish' => true, 'price_publish' => true, 'price_source' => 'manual', 'snapshot' => ['manual_price' => '49.95'],
        ]);
    }

    private function productKeptBy(?string $provider): void
    {
        DB::table('products')->insert(['id' => self::PRODUCT, 'name' => 'Paracetamol 500mg', 'fulfillment_provider' => $provider]);
    }

    // ---- the warning ------------------------------------------------------------------------------------------------

    public function test_a_listing_drawing_from_another_providers_location_is_flagged_with_both_names(): void
    {
        $this->productKeptBy('m5azn');

        $warning = $this->warningFor($this->torod);

        $this->assertNotNull($warning, 'a listing drawing from Torod while the product is kept by M5AZN must be flagged');
        $this->assertSame(PoolWarnings::OTHER_LOCATION, $warning['code']);
        $this->assertSame('Torod Point warehouse / m5azn', $warning['detail'], 'the flag must name the place it draws from AND the provider that holds the stock, or nobody can tell which to change');
    }

    /** The own warehouse carries no provider, so a product kept by one is being drawn from our own shelf -- the same disagreement. */
    public function test_a_listing_drawing_from_our_own_shelf_for_a_product_a_provider_keeps_is_flagged_too(): void
    {
        $this->productKeptBy('m5azn');

        $this->assertSame('Own warehouse / m5azn', $this->warningFor($this->own)['detail'] ?? null);
    }

    // ---- the silences, which are what this installation actually does -----------------------------------------------

    public function test_a_listing_drawing_from_the_providers_own_location_is_not_flagged(): void
    {
        $this->productKeptBy('torod_point');

        $this->assertNull($this->warningFor($this->torod), 'agreement must be silent, or the warning is noise and gets ignored');
    }

    /**
     * No product of this installation names a provider, so this warning fires on none of them. The criterion is about a disagreement,
     * and a product that says nothing disagrees with nothing -- flagging it would flag the entire catalogue.
     */
    public function test_a_product_naming_no_provider_is_not_flagged(): void
    {
        $this->productKeptBy(null);

        $this->assertNull($this->warningFor($this->torod));
    }

    public function test_a_product_whose_provider_is_blank_is_not_flagged(): void
    {
        $this->productKeptBy('');

        $this->assertNull($this->warningFor($this->torod));
    }

    /**
     * Dormant before its migration: the column the comparison reads is what the whole decision rests on.
     *
     * Rolled back through the migration's OWN `down()` rather than a hand-written drop, so this also proves that rollback runs --
     * dropping the column alone fails on SQLite, because the index the migration adds beside it has to go first.
     */
    public function test_nothing_is_flagged_while_the_products_column_does_not_exist(): void
    {
        $this->productKeptBy('m5azn');

        (require database_path('migrations/2026_11_05_100100_add_fulfillment_provider_to_products_table.php'))->down();
        FulfillmentSchema::flush();

        $this->assertFalse(FulfillmentSchema::productColumnReady());
        $this->assertNull($this->warningFor($this->torod));
    }

    // ---- and it reaches a person ------------------------------------------------------------------------------------

    /**
     * A warning the screen has no sentence for is a code nobody sees. The admin listing screen turns each code into a sentence, and
     * this asserts the sentence for this code exists -- read out of the controller's own source, because a mapping that is dropped
     * when the code is renamed is exactly how a flag goes quiet without anything failing.
     */
    public function test_the_admin_screen_has_a_sentence_for_this_code(): void
    {
        $controller = file_get_contents(base_path('app/Http/Controllers/Admin/SalesChannels/ChannelProductController.php'));

        $this->assertStringContainsString('PoolWarnings::OTHER_LOCATION =>', $controller, 'the screen must name this code, or the flag never becomes a sentence');
        $this->assertMatchesRegularExpression('/PoolWarnings::OTHER_LOCATION => translate\(/', $controller);
    }
}
