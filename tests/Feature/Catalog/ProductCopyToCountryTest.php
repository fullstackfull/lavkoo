<?php

namespace Tests\Feature\Catalog;

use App\Exceptions\OrderMixesSellingCompaniesException;
use App\Models\Product;
use App\Services\Catalog\ProductCopyRefused;
use App\Services\Catalog\ProductCopyToCountry;
use App\Services\Catalog\ProductVariantSku;
use App\Services\Storefront\OneSellingCompanyPerOrder;
use App\Services\Storefront\StorefrontCatalog;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\Support\BuildsCodeScopeCatalog;
use Tests\Support\BuildsTheRegisterOfMarkets;
use Tests\TestCase;

/**
 * B-07: the same product goes into a second country deliberately — an explicit target that is never the source's own country, the code kept
 * only when it is free there, an audit line, image files of the copy's own, and no stock or price carried across the border.
 *
 * The plan's rule is that catalogue products stay independent per country, so what is proved here is as much what a copy does NOT do.
 */
class ProductCopyToCountryTest extends TestCase
{
    use BuildsCodeScopeCatalog;
    use BuildsTheRegisterOfMarkets;

    private ProductCopyToCountry $copier;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildCodeScopeProducts();
        $this->buildCodeScopeRelationTables();
        $this->buildAuditLogTable();
        Storage::fake('public');
        config(['filesystems.disks.default' => 'public']);
        $this->copier = app(ProductCopyToCountry::class);
    }

    protected function tearDown(): void
    {
        StorefrontCatalog::flush();

        parent::tearDown();
    }

    // ---- dormant until the markets are on ----------------------------------------------------------------------------------------

    public function test_the_action_is_not_offered_while_the_switch_is_off(): void
    {
        $source = $this->sourceProduct();

        $this->assertFalse($this->copier->isAvailable());
        $this->assertSame([], $this->copier->targetsFor($source));
    }

    public function test_a_copy_asked_for_while_the_switch_is_off_is_refused(): void
    {
        $source = $this->sourceProduct();

        $this->expectException(ProductCopyRefused::class);
        $this->copier->copy(source: $source, targetCountry: 'KW');
    }

    // ---- an explicit target, never the source's own country ----------------------------------------------------------------------

    public function test_the_targets_are_every_configured_country_except_the_products_own(): void
    {
        $this->trackCountries();
        $source = $this->sourceProduct(country: 'SA');

        $targets = $this->copier->targetsFor($source);

        $this->assertNotContains('SA', $targets);
        $this->assertContains('KW', $targets);
        $this->assertSame(count(config('gcc.storefronts.countries')) - 1, count($targets));
    }

    public function test_a_product_is_copied_into_a_market_that_was_added_with_its_code_and_without_its_price_or_its_stock(): void
    {
        $this->trackCountries();
        $this->buildTheRegisterOfMarkets();
        $this->addMarket($this->egypt());
        $this->addMarket($this->wholesaleShopInEgypt());
        $source = $this->sourceProduct(code: 'SKU100', extra: ['unit_price' => 100, 'current_stock' => 7]);

        $this->assertSame(['EG', 'XE'], array_values(array_intersect($this->copier->targetsFor($source), ['EG', 'XE'])));

        foreach (['EG', 'XE'] as $market) {
            $copy = $this->copier->copy(source: $source, targetCountry: $market)->product->refresh();

            $this->assertSame([$market, 'SKU100', 0.0, 0], [$copy->storefront_country, $copy->code, (float) $copy->unit_price, (int) $copy->current_stock]);
        }

        $source->refresh();
        $this->assertSame([100.0, 7], [(float) $source->unit_price, (int) $source->current_stock]);
    }

    public function test_a_copy_into_the_source_country_is_refused(): void
    {
        $this->trackCountries();
        $source = $this->sourceProduct(country: 'SA');

        try {
            $this->copier->copy(source: $source, targetCountry: 'SA');
            $this->fail('a copy into the source country was made');
        } catch (ProductCopyRefused $refused) {
            $this->assertStringContainsString('SA', $refused->getMessage());
        }

        $this->assertSame(1, Product::query()->count(), 'nothing may be created by a refused copy');
    }

    public function test_a_copy_with_no_target_named_is_refused(): void
    {
        $this->trackCountries();
        $source = $this->sourceProduct();

        foreach ([null, '', 'ZZ', 'kw', 123] as $target) {
            try {
                $this->copier->copy(source: $source, targetCountry: $target);
                $this->fail('a copy was made for the target ' . var_export($target, true));
            } catch (ProductCopyRefused) {
                $this->assertSame(1, Product::query()->count());
            }
        }
    }

    // ---- the code is kept only when it is free there -----------------------------------------------------------------------------

    public function test_the_code_and_the_barcode_are_kept_when_the_target_country_has_neither(): void
    {
        $this->trackCountries();
        $source = $this->sourceProduct(code: 'SKU100', barcode: '6291234567890');

        $copy = $this->copier->copy(source: $source, targetCountry: 'KW')->product;

        $this->assertSame('SKU100', $copy->code);
        $this->assertSame('6291234567890', $copy->barcode);
        $this->assertSame('KW', $copy->storefront_country);
    }

    public function test_a_code_the_target_country_already_holds_is_left_for_the_admin_to_type(): void
    {
        $this->trackCountries();
        $source = $this->sourceProduct(code: 'SKU100');
        $this->insertCodedProduct(code: 'SKU100', country: 'KW');

        $copy = $this->copier->copy(source: $source, targetCountry: 'KW')->product;

        $this->assertNull($copy->code, 'the code is kept only when it is free in the target country');
    }

    public function test_a_barcode_the_target_country_already_holds_is_left_for_the_admin_to_type(): void
    {
        $this->trackCountries();
        $source = $this->sourceProduct(code: 'SKU100', barcode: '6291234567890');
        $this->insertCodedProduct(code: 'OTHER', country: 'KW', barcode: '6291234567890');

        $copy = $this->copier->copy(source: $source, targetCountry: 'KW')->product;

        $this->assertSame('SKU100', $copy->code);
        $this->assertNull($copy->barcode);
    }

    public function test_the_copy_does_not_make_the_target_country_refuse_its_own_catalogue(): void
    {
        $this->trackCountries();
        $source = $this->sourceProduct(code: 'SKU100');

        $copy = $this->copier->copy(source: $source, targetCountry: 'KW')->product;

        $this->assertNotSame($source->slug, $copy->slug, 'a slug names one product');
        $this->assertSame(2, Product::query()->where('code', 'SKU100')->count());
    }

    // ---- no stock and no price cross the border ----------------------------------------------------------------------------------

    /**
     * C-05: the copy is a ROW OF ITS OWN with STOCK OF ITS OWN, which is two claims and needs both directions.
     *
     * `test_editing_the_source_after_the_copy_does_not_touch_the_copy` shows one of them. This shows the other and is the one that
     * matters commercially: once the Kuwaiti copy has stock, taking units off it must leave the Saudi shelf where it was. Each
     * country's stock being its own product row is the whole row-per-country design, and the two rows share a code and a barcode, so a
     * writer that reached for either would join them back together -- which is what
     * {@see \Tests\Feature\Storefront\StorefrontStockIsolationTest} drives through the real checkout and the real restock path. Here it
     * is the copy itself: a new id, both rows present, and the figures moving independently.
     */
    public function test_the_copy_is_a_row_of_its_own_whose_stock_moves_without_the_sources(): void
    {
        $this->trackCountries();
        $source = $this->sourceProduct(extra: ['current_stock' => 42]);

        $copy = $this->copier->copy(source: $source, targetCountry: 'KW')->product;

        $this->assertNotSame((int) $source->id, (int) $copy->id, 'a copy is a new row and not an edit of the one it was copied from');
        $this->assertSame(42, (int) Product::query()->findOrFail($source->id)->current_stock, 'the source kept its units');

        DB::table('products')->where('id', $copy->id)->update(['current_stock' => 7]);
        DB::table('products')->where('id', $copy->id)->decrement('current_stock', 3);

        $this->assertSame(4, (int) Product::query()->findOrFail($copy->id)->current_stock, 'the copy keeps its own figure');
        $this->assertSame(42, (int) Product::query()->findOrFail($source->id)->current_stock, 'and the source is untouched by what the other country sold');
    }

    public function test_the_copy_carries_no_stock_and_no_price(): void
    {
        $this->trackCountries();
        $source = $this->sourceProduct(extra: ['current_stock' => 42, 'unit_price' => 199, 'purchase_price' => 120, 'discount' => 15]);

        $copy = $this->copier->copy(source: $source, targetCountry: 'KW')->product;

        $this->assertSame(0, (int) $copy->current_stock);
        $this->assertSame(0.0, (float) $copy->unit_price);
        $this->assertSame(0.0, (float) $copy->purchase_price);
        $this->assertSame(0.0, (float) $copy->discount);
    }

    public function test_the_copy_is_not_published_so_a_product_with_no_price_cannot_be_sold(): void
    {
        $this->trackCountries();
        $source = $this->sourceProduct(extra: ['status' => 1, 'featured_status' => 1]);

        $copy = $this->copier->copy(source: $source, targetCountry: 'KW')->product;

        $this->assertSame(0, (int) $copy->status);
        $this->assertSame(0, (int) $copy->featured_status);
    }

    public function test_every_variant_of_the_copy_keeps_its_shape_and_its_sku_but_no_quantity_and_no_price(): void
    {
        $this->trackCountries();
        $variation = json_encode([['type' => 'Red', 'price' => 199, 'sku' => 'V-RED', 'qty' => 12]]);
        $source = $this->sourceProduct(extra: ['variation' => $variation]);

        $copy = $this->copier->copy(source: $source, targetCountry: 'KW')->product;

        $this->assertSame(
            [['type' => 'Red', 'price' => 0, 'sku' => 'V-RED', 'qty' => 0]],
            array_map(static fn (array $variant): array => ['type' => $variant['type'], 'price' => $variant['price'], 'sku' => $variant['sku'], 'qty' => $variant['qty']], json_decode($copy->getAttributes()['variation'], true)),
        );
    }

    /**
     * The defect this pins: the code and the barcode were dropped when the target country held them, and every variant SKU was carried across
     * all the same. One admin click then left two live Kuwaiti products the form refuses to save again, and a Kuwaiti till scan of the printed
     * label named both of them.
     */
    public function test_a_variant_sku_the_target_country_already_holds_is_left_for_the_admin_to_type(): void
    {
        $this->trackCountries();
        $source = $this->sourceProduct(extra: ['variation' => json_encode([['type' => 'Red', 'price' => 199, 'sku' => 'V-1', 'qty' => 12]])]);
        $this->insertCodedProduct(code: 'KW-OTHER', country: 'KW', extra: [
            'name' => 'Serum KW',
            'variation' => json_encode([['type' => 'Blue', 'price' => 10, 'sku' => 'V-1', 'qty' => 3]]),
        ]);

        $made = $this->copier->copy(source: $source, targetCountry: 'KW');

        $this->assertSame('', json_decode($made->product->getAttributes()['variation'], true)[0]['sku']);
        $this->assertSame(['V-1'], $made->variantSkusNotKept);
    }

    public function test_a_copy_never_leaves_the_target_country_holding_one_variant_sku_twice(): void
    {
        $this->trackCountries();
        $source = $this->sourceProduct(extra: ['variation' => json_encode([
            ['type' => 'Red', 'price' => 199, 'sku' => 'V-1', 'qty' => 12],
            ['type' => 'Blue', 'price' => 199, 'sku' => 'V-FREE', 'qty' => 7],
        ])]);
        $kuwaiti = $this->insertCodedProduct(code: 'KW-OTHER', country: 'KW', extra: [
            'name' => 'Serum KW',
            'variation' => json_encode([['type' => 'Blue', 'price' => 10, 'sku' => 'V-1', 'qty' => 3]]),
        ]);

        $copy = $this->copier->copy(source: $source, targetCountry: 'KW')->product;

        $variantSku = app(ProductVariantSku::class);
        $this->assertSame([], $variantSku->refusals(request: $this->skuForm(['V-1']), country: 'KW', ignoreProductId: $kuwaiti), 'the Kuwaiti product must still save');
        $this->assertSame(['V-FREE'], $variantSku->skusOf($copy->getAttributes()['variation'])->all(), 'only the free SKU crosses the border');
        $this->assertSame([], $variantSku->refusals(request: $this->skuForm(['V-FREE']), country: 'KW', ignoreProductId: (int) $copy->id));
    }

    public function test_a_till_scan_in_the_target_country_still_names_one_product_after_a_copy(): void
    {
        $this->trackCountries();
        $source = $this->sourceProduct(extra: ['variation' => json_encode([['type' => 'Red', 'price' => 199, 'sku' => 'V-1', 'qty' => 12]])]);
        $this->insertCodedProduct(code: 'KW-OTHER', country: 'KW', extra: [
            'name' => 'Serum KW',
            'variation' => json_encode([['type' => 'Blue', 'price' => 10, 'sku' => 'V-1', 'qty' => 3]]),
        ]);

        $this->copier->copy(source: $source, targetCountry: 'KW');

        $scanned = app(ProductVariantSku::class)->scan(ownedProducts: Product::query(), code: 'V-1', country: 'KW');
        $this->assertCount(1, $scanned, 'two products of one country answering one scan is the 409 the till shows');
    }

    public function test_a_variant_sku_free_in_the_target_country_crosses_the_border(): void
    {
        $this->trackCountries();
        $source = $this->sourceProduct(extra: ['variation' => json_encode([['type' => 'Red', 'price' => 199, 'sku' => 'V-1', 'qty' => 12]])]);
        $this->insertCodedProduct(code: 'SA-OTHER', country: 'SA', extra: [
            'name' => 'Another Saudi serum',
            'variation' => json_encode([['type' => 'Blue', 'price' => 10, 'sku' => 'V-1', 'qty' => 3]]),
        ]);

        $made = $this->copier->copy(source: $source, targetCountry: 'KW');

        $this->assertSame('V-1', json_decode($made->product->getAttributes()['variation'], true)[0]['sku'], 'the SKU is held in another country, which is what the switch allows');
        $this->assertSame([], $made->variantSkusNotKept);
    }

    public function test_the_audit_line_says_which_variant_skus_could_not_be_kept(): void
    {
        $this->trackCountries();
        $source = $this->sourceProduct(extra: ['variation' => json_encode([['type' => 'Red', 'price' => 199, 'sku' => 'V-1', 'qty' => 12]])]);
        $this->insertCodedProduct(code: 'KW-OTHER', country: 'KW', extra: [
            'name' => 'Serum KW',
            'variation' => json_encode([['type' => 'Blue', 'price' => 10, 'sku' => 'V-1', 'qty' => 3]]),
        ]);

        $this->copier->copy(source: $source, targetCountry: 'KW');

        $this->assertSame(['V-1'], $this->auditContext()['variant_skus_not_kept']);
    }

    public function test_editing_the_source_after_the_copy_does_not_touch_the_copy(): void
    {
        $this->trackCountries();
        $source = $this->sourceProduct(extra: ['current_stock' => 10, 'unit_price' => 50]);
        $copy = $this->copier->copy(source: $source, targetCountry: 'KW')->product;

        DB::table('products')->where('id', $source->id)->update(['current_stock' => 999, 'unit_price' => 777]);

        $copy->refresh();
        $this->assertSame(0, (int) $copy->current_stock);
        $this->assertSame(0.0, (float) $copy->unit_price);
    }

    public function test_the_copy_points_at_nothing_that_belongs_to_the_source_country(): void
    {
        $this->trackCountries();
        $source = $this->sourceProduct(extra: ['fulfillment_provider' => 'torod_point', 'bought_together_ids' => '[4,5]']);

        $copy = $this->copier->copy(source: $source, targetCountry: 'KW')->product;

        $this->assertNull($copy->getAttributes()['fulfillment_provider'], 'a warehouse holds the boxes of one country');
        $this->assertNull($copy->getAttributes()['bought_together_ids'], 'the products offered beside it are the source country\'s rows');
    }

    // ---- the copy's image files are its own --------------------------------------------------------------------------------------

    public function test_the_copy_does_not_share_an_image_file_with_its_source(): void
    {
        $this->trackCountries();
        Storage::disk('public')->put('product/thumbnail/source-thumb.webp', 'the bytes');
        Storage::disk('public')->put('product/gallery-one.webp', 'the gallery bytes');
        $source = $this->sourceProduct(extra: [
            'thumbnail' => 'source-thumb.webp',
            'images' => json_encode([['image_name' => 'gallery-one.webp', 'storage' => 'public']]),
        ]);

        $copy = $this->copier->copy(source: $source, targetCountry: 'KW')->product;

        $this->assertNotSame('source-thumb.webp', $copy->getAttributes()['thumbnail']);
        $this->assertTrue(Storage::disk('public')->exists('product/thumbnail/' . $copy->getAttributes()['thumbnail']));
        $this->assertSame('the bytes', Storage::disk('public')->get('product/thumbnail/' . $copy->getAttributes()['thumbnail']));

        $copiedGallery = json_decode($copy->getAttributes()['images'], true);
        $this->assertNotSame('gallery-one.webp', $copiedGallery[0]['image_name']);
        $this->assertSame('the gallery bytes', Storage::disk('public')->get('product/' . $copiedGallery[0]['image_name']));
    }

    public function test_deleting_the_sources_image_leaves_the_copys_image_alone(): void
    {
        $this->trackCountries();
        Storage::disk('public')->put('product/thumbnail/source-thumb.webp', 'the bytes');
        $source = $this->sourceProduct(extra: ['thumbnail' => 'source-thumb.webp']);
        $copy = $this->copier->copy(source: $source, targetCountry: 'KW')->product;

        Storage::disk('public')->delete('product/thumbnail/source-thumb.webp');

        $this->assertTrue(Storage::disk('public')->exists('product/thumbnail/' . $copy->getAttributes()['thumbnail']));
    }

    public function test_the_disk_a_file_was_written_to_is_recorded_for_the_copy_as_well(): void
    {
        $this->trackCountries();
        Storage::disk('public')->put('product/thumbnail/source-thumb.webp', 'the bytes');
        $source = $this->sourceProduct(extra: ['thumbnail' => 'source-thumb.webp', 'thumbnail_storage_type' => 'public']);

        $copy = $this->copier->copy(source: $source, targetCountry: 'KW')->product;

        $this->assertSame('public', $copy->getAttributes()['thumbnail_storage_type']);
    }

    /**
     * The real-world configuration: this application never sets `filesystems.disks.default` (it sets `filesystems.default` and
     * `filesystems.disks.<type>`), so the probe that reads `disks.default == 's3'` is never true. Before this was fixed, a product whose
     * images were written to s3 was copied with thumbnail NULL, storage NULL and images [], and nothing said so.
     *
     * **This test asserted `public` as the copy's destination until 2026-11-25, and it was right to.** `copyStoredFile()` writes the copy
     * "where a new upload is written", and while `FileManagerTrait` asked the unset `filesystems.disks.default` for that, a new upload on an
     * s3 installation went to the LOCAL public disk -- so `public` was a true statement about the platform. The unset key is now read as
     * `filesystems.default`, an upload lands on the disk the shop configured, and the sentence about the copy following a new upload gives
     * `s3` here. The assertion follows the rule, not the old number.
     */
    public function test_a_source_image_on_the_disk_the_record_names_is_copied_and_not_lost(): void
    {
        $this->trackCountries();
        $this->storeOn(disk: 's3');
        Storage::disk('s3')->put('product/thumbnail/source-thumb.webp', 'the bytes');
        Storage::disk('s3')->put('product/gallery-one.webp', 'the gallery bytes');
        $source = $this->sourceProduct(extra: [
            'thumbnail' => 'source-thumb.webp',
            'thumbnail_storage_type' => 's3',
            'images' => json_encode([['image_name' => 'gallery-one.webp', 'storage' => 's3']]),
        ]);

        $made = $this->copier->copy(source: $source, targetCountry: 'KW');

        $this->assertSame([], $made->imagesNotCopied);
        $copiedThumbnail = $made->product->getAttributes()['thumbnail'];
        $this->assertNotNull($copiedThumbnail);
        $this->assertNotSame('source-thumb.webp', $copiedThumbnail);
        $this->assertSame('the bytes', Storage::disk('s3')->get('product/thumbnail/' . $copiedThumbnail));
        $this->assertSame('s3', $made->product->getAttributes()['thumbnail_storage_type'], 'the copy is written where a new upload is written');
        $this->assertFalse(Storage::disk('public')->exists('product/thumbnail/' . $copiedThumbnail), 'and not on the local disk the shop moved off');

        $copiedGallery = json_decode($made->product->getAttributes()['images'], true);
        $this->assertSame('the gallery bytes', Storage::disk('s3')->get('product/' . $copiedGallery[0]['image_name']));
        $this->assertSame('s3', $copiedGallery[0]['storage']);
    }

    public function test_a_source_image_on_the_installations_own_disk_is_copied_although_the_record_names_none(): void
    {
        $this->trackCountries();
        $this->storeOn(disk: 's3');
        Storage::disk('s3')->put('product/gallery-one.webp', 'the gallery bytes');
        $source = $this->sourceProduct(extra: ['images' => json_encode([['image_name' => 'gallery-one.webp']])]);

        $made = $this->copier->copy(source: $source, targetCountry: 'KW');

        $this->assertSame([], $made->imagesNotCopied, 'an entry that names no disk: the one this installation stores on answers');
        $copied = json_decode($made->product->getAttributes()['images'], true);
        $this->assertSame('the gallery bytes', Storage::disk('s3')->get('product/' . $copied[0]['image_name']));
    }

    public function test_a_source_image_that_cannot_be_read_is_recorded_as_not_copied_and_never_shared(): void
    {
        $this->trackCountries();
        $source = $this->sourceProduct(extra: ['thumbnail' => 'gone.webp']);

        $made = $this->copier->copy(source: $source, targetCountry: 'KW');

        $this->assertNull($made->product->getAttributes()['thumbnail'], 'a copy never points at a file it could not copy');
        $this->assertContains('thumbnail', $this->auditContext()['images_not_copied']);
        // The seam the admin screen gates its warning on. A copy that lost an image and reports that it carried
        // everything is a copy whose missing picture nobody is told about, which is how this was found in review.
        $this->assertFalse($made->carriedEverythingItCould(), 'a copy that lost an image said it carried everything');
    }

    /** The happy path of the same seam, so the assertion above cannot be passing because the seam always says no. */
    public function test_a_copy_that_carried_every_image_says_so(): void
    {
        $this->trackCountries();
        Storage::disk('public')->put('product/thumbnail/source-thumb.webp', 'the bytes');
        $source = $this->sourceProduct(extra: ['thumbnail' => 'source-thumb.webp']);

        $this->assertTrue($this->copier->copy(source: $source, targetCountry: 'KW')->carriedEverythingItCould());
    }

    /**
     * And the screen acts on it. Asserted from the source because this codebase has no toast collector, and because what was wrong
     * before the review was precisely that the list existed and never reached the redirect: a copy on an s3 installation produced a
     * product with NO images at all and the admin was told nothing.
     */
    public function test_the_admin_screen_warns_when_an_image_could_not_be_copied(): void
    {
        $controller = (string) file_get_contents(base_path('app/Http/Controllers/Admin/Product/ProductController.php'));

        $this->assertStringContainsString('if (!$made->carriedEverythingItCould()) {', $controller);
        $this->assertStringContainsString('ToastMagic::warning($this->whatTheCopyCouldNotCarry(made: $made));', $controller);
        $this->assertStringContainsString("translate('an_image_file_could_not_be_read_and_was_not_copied') . ': ' . implode(', ', \$made->imagesNotCopied)", $controller);
    }

    // ---- the copy is audited -----------------------------------------------------------------------------------------------------

    public function test_a_copy_writes_an_audit_line_naming_both_countries_and_the_source(): void
    {
        $this->trackCountries();
        $source = $this->sourceProduct(code: 'SKU100', country: 'SA');

        $copy = $this->copier->copy(source: $source, targetCountry: 'KW')->product;

        $line = DB::table('audit_logs')->where('action', 'catalog.product.copied_to_country')->first();
        $this->assertNotNull($line);
        $this->assertSame((string) $copy->id, (string) $line->subject_id);

        $context = json_decode($line->context, true);
        $this->assertSame((int) $source->id, $context['source_product_id']);
        $this->assertSame('SA', $context['source_country']);
        $this->assertSame('KW', $context['target_country']);
        $this->assertTrue($context['code_kept']);
        $this->assertFalse($context['stock_and_price_carried']);
    }

    public function test_the_audit_line_says_when_the_code_could_not_be_kept(): void
    {
        $this->trackCountries();
        $source = $this->sourceProduct(code: 'SKU100');
        $this->insertCodedProduct(code: 'SKU100', country: 'KW');

        $this->copier->copy(source: $source, targetCountry: 'KW');

        $this->assertFalse($this->auditContext()['code_kept']);
    }

    public function test_a_copy_whose_audit_line_cannot_be_written_creates_no_product(): void
    {
        $this->trackCountries();
        $source = $this->sourceProduct();
        Schema::dropIfExists('audit_logs');

        try {
            $this->copier->copy(source: $source, targetCountry: 'KW');
            $this->fail('a copy was made with no record of it');
        } catch (\RuntimeException) {
            $this->assertSame(1, Product::query()->count(), 'a copy nobody can see a record of must not exist');
        }
    }

    // ---- helpers -----------------------------------------------------------------------------------------------------------------

    /**
     * The form a product save posts its variant SKUs on: one `sku_<variant>` field each, which is what the gate reads.
     *
     * @param list<string> $skus
     */
    private function skuForm(array $skus): Request
    {
        $fields = [];
        foreach ($skus as $index => $sku) {
            $fields['sku_' . $index] = $sku;
        }

        return Request::create('/', 'POST', $fields);
    }

    /** @return array<string, mixed> */
    private function auditContext(): array
    {
        $line = DB::table('audit_logs')->where('action', 'catalog.product.copied_to_country')->first();

        return json_decode($line->context, true);
    }

    /** The configuration of an installation that stores on another disk: `filesystems.default` names it, `filesystems.disks.default` is unset. */
    private function storeOn(string $disk): void
    {
        config(['filesystems.disks.default' => null, 'filesystems.default' => $disk]);
        Storage::fake($disk);
    }

    private function trackCountries(): void
    {
        $this->scopeCodesByCountry();
        config(['gcc.storefronts.enabled' => true]);
        StorefrontCatalog::flush();
    }

    /** @param array<string, mixed> $extra */
    private function sourceProduct(string $code = 'SKU100', string $country = 'SA', ?string $barcode = null, array $extra = []): Product
    {
        $id = $this->insertCodedProduct(code: $code, country: $country, barcode: $barcode, extra: ['slug' => 'serum-' . strtolower($code)] + $extra);

        return Product::query()->findOrFail($id);
    }

    // ---- the selling company does not cross the border either -------------------------------------------------------------------

    /**
     * D1-03 and B-07 together: a copy names NO selling company, although the product it was copied from named one.
     *
     * **Measured before it was repaired.** A Saudi product whose `legal_entity_id` was 7, copied into Kuwait, answered a selling scope of
     * `{storefront_country: KW, legal_entity_id: 7}` -- a Kuwaiti product claiming to be sold by the Saudi company. The column was the one
     * thing `NOT_CARRIED` had no entry for, and `forceFill` carries every column the source row has.
     *
     * The quieter consequence is the worse one. `legal_entity_id` is what {@see \App\Services\Storefront\InvoiceNumberAllocator} numbers
     * invoices per and what {@see \App\Services\Storefront\LedgerAttribution} attributes money by, so an order of that copy would be
     * invoiced and attributed to the Saudi company although the sale is Kuwaiti.
     *
     * The column is added here the way its own migration adds it, not with a `Schema::table()` of this file's own: a test that invents the
     * column it then measures is measuring itself.
     */
    public function test_the_copy_names_no_selling_company_although_its_source_named_one(): void
    {
        $this->trackCountries();
        $this->nameTheSellingCompanyColumn();
        $source = $this->sourceProductOfCompany(company: 7);

        $copy = $this->copier->copy(source: $source, targetCountry: 'KW')->product;

        $this->assertNull($copy->{StorefrontCatalog::ENTITY_COLUMN}, 'a copy of another country names no selling company');
        $this->assertSame(7, (int) Product::query()->findOrFail($source->id)->{StorefrontCatalog::ENTITY_COLUMN}, 'and the source keeps its own');
        $this->assertSame(
            [StorefrontCatalog::COLUMN => 'KW'],
            StorefrontCatalog::sellingScopeOf(product: Product::query()->findOrFail($copy->id)),
            'so the copy sells in Kuwait and claims no company, which is the state every product is in before one is registered',
        );
    }

    public function test_the_audit_line_says_the_selling_company_did_not_cross_the_border(): void
    {
        $this->trackCountries();
        $this->nameTheSellingCompanyColumn();

        $this->copier->copy(source: $this->sourceProductOfCompany(company: 7), targetCountry: 'KW');

        $this->assertFalse($this->auditContext()['selling_company_carried'], 'what did not cross the border is what the line has to say');
    }

    /**
     * The false refusal the carried company would have caused, and it is inside ONE market.
     *
     * Two products of two source countries copied into Kuwait would each have carried their own source's company, so two Kuwaiti rows would
     * have named two different selling companies -- and {@see OneSellingCompanyPerOrder} refuses an order whose rows disagree. A Kuwaiti
     * shopper buying two Kuwaiti products would have been refused at order time for a disagreement neither product's own country has.
     *
     * This is the case that goes red without the repair, which is why it is here rather than a case asserting the copy against a NATIVE
     * Kuwaiti row: a native row names no company, a null neither agrees nor disagrees, and that case passes whether the company is carried
     * or not.
     */
    public function test_two_copies_made_from_two_countries_do_not_refuse_one_markets_order(): void
    {
        $this->trackCountries();
        $this->nameTheSellingCompanyColumn();

        $fromSaudi = $this->copier->copy(
            source: $this->sourceProductOfCompany(company: 7, code: 'SKU100', country: 'SA'),
            targetCountry: 'KW',
        )->product;
        $fromEmirates = $this->copier->copy(
            source: $this->sourceProductOfCompany(company: 8, code: 'SKU200', country: 'AE'),
            targetCountry: 'KW',
        )->product;

        $this->assertFalse(
            OneSellingCompanyPerOrder::productsSpanMoreThanOne(products: [$fromSaudi, $fromEmirates]),
            'two Kuwaiti rows are one selling scope, whatever the countries they were copied from sell under',
        );
    }

    /**
     * D1-02 observed on the schema the migrations build, with the second country's row written by the application.
     *
     * The criterion is that rows spanning two countries are refused at order time, and the suites that drive the checkout and the three
     * tills make the second country by hand -- `DB::table('products')->update(['storefront_country' => 'AE'])` -- which is the one thing
     * the tracker card says is not enough: a refusal measured against a column a test filled is a refusal measured against the test. Here
     * the column comes from `2026_11_25_100000_add_storefront_country_to_products` and the second country's product is written by
     * {@see ProductCopyToCountry}, which is the application's own path into another country's catalogue, through its own switch.
     *
     * What this does NOT claim: the refusal is read at the rule the order writers call, not through an HTTP route -- the routes are driven
     * by {@see \Tests\Feature\Storefront\StorefrontCheckoutSingleCompanyTest} and {@see \Tests\Feature\Storefront\PosSingleCompanyTest},
     * whose world has a cart and a checkout and this one does not. `assertProductsBelongToOne()` is the entry point the three tills call
     * with the products they have already loaded, so it is the same question, asked of the same rows.
     */
    public function test_an_order_of_the_copy_and_its_source_is_refused_on_the_schema_the_migration_builds(): void
    {
        $this->trackCountries();
        $source = $this->sourceProduct(code: 'SKU100', country: 'SA');

        $copy = $this->copier->copy(source: $source, targetCountry: 'KW')->product;

        $this->assertTrue(
            OneSellingCompanyPerOrder::productsSpanMoreThanOne(products: [$source, $copy]),
            'the application has now put two countries in one catalogue, which is what makes the refusal observable at all',
        );

        $this->expectException(OrderMixesSellingCompaniesException::class);
        try {
            OneSellingCompanyPerOrder::assertProductsBelongToOne(products: [$source, $copy]);
        } catch (OrderMixesSellingCompaniesException $refusal) {
            $this->assertStringContainsString(StorefrontCatalog::COLUMN . '=SA', $refusal->getMessage());
            $this->assertStringContainsString(StorefrontCatalog::COLUMN . '=KW', $refusal->getMessage(), 'an operator reading the log needs both scopes');

            throw $refusal;
        }
    }

    /** Adds the selling-company column the way its own migration adds it. */
    private function nameTheSellingCompanyColumn(): void
    {
        (require database_path('migrations/2026_11_27_100200_add_legal_entity_to_products_table.php'))->up();
        StorefrontCatalog::flush();
    }

    private function sourceProductOfCompany(int $company, string $code = 'SKU100', string $country = 'SA'): Product
    {
        $source = $this->sourceProduct(code: $code, country: $country);
        DB::table('products')->where('id', $source->id)->update([StorefrontCatalog::ENTITY_COLUMN => $company]);

        return Product::query()->findOrFail($source->id);
    }

    private function buildAuditLogTable(): void
    {
        $this->refuseToDropTablesOutsideATestDatabase();
        Schema::dropIfExists('audit_logs');
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->string('actor_type')->nullable();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('actor_name')->nullable();
            $table->string('action');
            $table->string('subject_type')->nullable();
            $table->string('subject_id')->nullable();
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->json('context')->nullable();
            $table->string('ip_address')->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamps();
        });
    }
}
