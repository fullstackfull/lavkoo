<?php

namespace Tests\Support;

use App\Models\ReturnShipment;
use App\Services\AuditLogger;
use App\Services\Marketplace\SellerMarketScope;
use App\Services\Storefront\StorefrontCatalog;
use App\Utils\OrderManager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The grant of markets, on top of the seller world that already signs a caller in behind the real seller API (K-09).
 *
 * The grant table is built by its own real migration, not by hand, so a test proves the shape that ships. The rows are written
 * straight into it because that is the only way a grant is ever created: no route writes one, which is the property under test.
 *
 * The products table of the seller world is the two columns the order tests needed; the stock screens read a few more, and the
 * product's own market column comes from the real catalogue migration.
 */
trait GrantsSellerMarkets
{
    use BuildsTheCommissionLedger;

    /** The one saved address of the customer every order of this world was placed by. */
    private const CUSTOMER_ADDRESS = 7;

    /** A market no test grants, so a request for it is always a request outside the grant. */
    protected const UNGRANTED_MARKET = 'QA';

    /** The tables the seller-centre screens read, built and dropped together. */
    private const SELLER_CENTRE_TABLES = [
        'return_shipments', 'seller_bulk_jobs', 'seller_automation_rules', 'seller_automation_runs', 'audit_logs', 'categories',
        'refund_requests', 'refund_statuses', 'restock_products', 'restock_product_customers',
    ];

    protected function createTheMarketGrantTable(): void
    {
        Schema::dropIfExists(SellerMarketScope::TABLE);

        (require database_path('migrations/2026_12_10_100000_create_seller_market_scopes_table.php'))->up();
    }

    /** Grants a market to a shop's own account, or to one of its staff, optionally with the role that applies in that market. */
    protected function grantMarket(int $sellerId, string $market, ?int $staffId = null, ?int $roleId = null): void
    {
        DB::table(SellerMarketScope::TABLE)->insert([
            'seller_id' => $sellerId,
            'staff_id' => $staffId ?? SellerMarketScope::OWNER_STAFF_ID,
            'country' => $market,
            'seller_role_id' => $roleId,
            'created_at' => '2026-11-01 09:00:00',
            'updated_at' => '2026-11-01 09:00:00',
        ]);
    }

    /** Markets are enforced, and every market the platform knows serves a storefront, so a test is not about which one is open. */
    protected function switchMarketScopesOn(): void
    {
        config([SellerMarketScope::SWITCH => true]);
        $this->switchStorefrontsOn();
    }

    /**
     * The columns the stock screens read and the seller app's own product insert writes, and the product's market from the real
     * catalogue migration. The list is the insert of `POST v3/seller/products/add` as the controller builds it, so the real route
     * completes and the row it wrote can be read back.
     */
    protected function giveProductsTheirStockColumns(bool $withTheMarketColumn = true): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('added_by')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('shop_id')->nullable();
            $table->integer('current_stock')->default(0);
            $table->decimal('unit_price', 40, 20)->default(0);
            $table->decimal('purchase_price', 40, 20)->default(0);
            $table->string('discount')->default(0);
            $table->decimal('shipping_cost', 40, 20)->default(0);
            $table->unsignedTinyInteger('status')->default(1);
            $table->unsignedTinyInteger('request_status')->default(1);
            $table->unsignedTinyInteger('multiply_qty')->default(0);
            $table->unsignedInteger('minimum_order_qty')->default(1);
            $table->string('category_id')->nullable();
            $table->string('sub_category_id')->nullable();
            $table->string('sub_sub_category_id')->nullable();
            $table->unsignedBigInteger('brand_id')->nullable();

            foreach ([
                'slug', 'category_ids', 'unit', 'product_type', 'digital_product_type', 'code', 'details', 'images', 'color_image',
                'thumbnail', 'thumbnail_storage_type', 'colors', 'choice_options', 'variation', 'discount_type', 'attributes',
                'video_provider', 'video_url', 'digital_product_file_types', 'digital_product_extensions', 'preview_file',
                'preview_file_storage_type', 'digital_file_ready', 'digital_file_ready_storage_type',
            ] as $column) {
                $table->text($column)->nullable();
            }

            // THE NINETEEN COLUMNS THE MODEL DECLARES AND NO RECORDED SHAPE CARRIED. `ProductController::list()` answers
            // `response()->json($products)` over `Product::with(...)->withCount('reviews')->where(...)->get()` -- no API resource and no
            // `select()` -- so every column of `products` except the two in `$hidden` is a key the seller app is sent, and four recorded
            // answers nest this object. Measured the same way the shop was: what `Product` DECLARES (`@property` + `$fillable` +
            // `$appends`, less `$hidden`) is 68 keys; the shapes carried 55.
            //
            // Each type below is the repository's own evidence, never a guess. Ten come from a migration. Eight are on the table only
            // because the installation dump put them there, and for those the type is `Product::$casts` -- which is better evidence
            // than a migration anyway, because a cast is what decides the type the device is SERVED. The nineteenth has neither, and
            // says so on its own line.
            $table->string('barcode', 191)->nullable();                 // 2022_xx add_..._to_products
            $table->text('denied_note')->nullable();                    // 2021_08_22_184834 made it a string, 2024_03_21_134659 a text
            $table->boolean('is_shipping_cost_updated')->nullable();    // 2022_03_14_074413 (its dropColumn is in down(), not up())
            $table->string('meta_title')->nullable();                   // migration
            $table->string('meta_description')->nullable();             // migration
            $table->string('meta_image')->nullable();                   // migration
            $table->string('tax')->nullable();                          // migration, as ->change(); cast `float`
            $table->string('tax_type')->nullable();                     // migration, as ->change(); cast `string`
            $table->string('tax_model', 20)->default('exclude');        // migration, with this default
            // Not float, though `@property` and the cast both say float: 2026_05_07_000001 modifies this column to
            // DECIMAL(40,20) NULL DEFAULT NULL, and the money-column guard reads the latest migration, not the cast.
            $table->decimal('temp_shipping_cost', 40, 20)->nullable();  // 2026_05_07_000001
            $table->unsignedBigInteger('seller_id')->nullable();        // dump; `@property int` and cast `integer`
            $table->integer('featured')->nullable();                    // dump; cast `integer`
            $table->integer('featured_status')->nullable();             // dump; cast `integer`
            $table->integer('flash_deal')->nullable();                  // dump; cast `integer`
            $table->integer('free_shipping')->nullable();               // dump; cast `integer`
            $table->integer('min_qty')->nullable();                     // dump; cast `integer`
            $table->integer('published')->nullable();                   // dump; cast `integer`
            $table->integer('refundable')->nullable();                  // dump; cast `integer`
            // The one column with NO type evidence anywhere: no migration, no `@property`, no cast. `$fillable` names it and
            // `BoughtTogetherService` reads it as `$product->bought_together_ids ?? ''`, so it is text that holds a list. Declared as
            // text for that reason alone, and the uncertainty is the reason it is left unset below rather than given an invented format.
            $table->text('bought_together_ids')->nullable();
            // A column the MODEL does not declare at all and the catalogue still carries: `variant_product` is in neither `$fillable`,
            // the `@property` block nor `$casts`, so the nineteen above do not include it -- and `ProductController::list()` answers the
            // whole row, so a device IS served it. `InventoryIntegrityPanel::catalogueSample()` selects it from the live catalogue and
            // reads it as `(int) ($row->variant_product ?? 0) === 1`, which is the only type evidence in this repository: an integer
            // flag of the same family as `status`, `published` and `request_status`. Whether the dump holds `tinyint(1)` or a wider
            // integer cannot be settled from here, and for the contract it does not matter: with no cast on the column, both are
            // served to a device as a JSON number, so the leaf this records is the same either way. The seller app parses it --
            // `int.parse(json['variant_product'].toString())` in `refund_model.dart`'s `Product` -- which is what made its absence
            // visible: the recorded answer could not say whether a key the app reads was answered at all.
            $table->integer('variant_product')->nullable();
        });

        if ($withTheMarketColumn) {
            (require database_path('migrations/2026_11_25_100000_add_storefront_country_to_products.php'))->up();
        }
    }

    /** The two tables the Add Product route clears for a product it has just written, and nothing of the digital catalogue beside. */
    protected function createTheDigitalCatalogueTables(): void
    {
        // `digital_product_variations` has an owner of its own now, so it leaves the shared closure rather than be built from the
        // union of eighteen tables' columns. It is the one table of this list the union got wrong: the closure declared its price
        // `decimal(24, 8)`, which was its create migration's precision and has not been production's since the 2026-05-07 sweep
        // widened every money column to `decimal(40, 20)`. Dropped first, exactly as the loop would have, so a world that builds
        // this twice still gets a table built from nothing.
        Schema::dropIfExists('digital_product_variations');
        DigitalProductVariationsTable::createOnceAndWiden();

        foreach ([
            'digital_product_authors', 'digital_product_publishing_houses', 'product_seos', 'product_tag', 'tags', 'translations',
            'system_tax_setups', 'product_vat_taxes', 'reviews', 'review_replies', 'vendor_payout_requests', 'stock_clearance_products', 'stock_clearance_setups',
            'publishing_houses', 'authors', 'brands', 'taxables', 'taxes',
        ] as $table) {
            Schema::dropIfExists($table);

            Schema::create($table, function (Blueprint $blueprint) {
                $blueprint->id();
                $blueprint->unsignedBigInteger('product_id');
                $blueprint->unsignedBigInteger('author_id')->nullable();
                $blueprint->unsignedBigInteger('publishing_house_id')->nullable();
                $blueprint->unsignedBigInteger('tag_id')->nullable();
                $blueprint->unsignedBigInteger('setup_id')->nullable();
                $blueprint->unsignedBigInteger('translationable_id')->nullable();
                $blueprint->string('translationable_type')->nullable();
                $blueprint->string('locale')->nullable();
                $blueprint->string('key')->nullable();
                $blueprint->text('value')->nullable();
                $blueprint->string('name')->nullable();
                $blueprint->string('slug')->nullable();
                $blueprint->text('title')->nullable();
                $blueprint->text('description')->nullable();
                $blueprint->text('keywords')->nullable();
                $blueprint->text('image')->nullable();
                $blueprint->text('index')->nullable();
                $blueprint->text('no_follow')->nullable();
                $blueprint->text('no_image_index')->nullable();
                $blueprint->text('no_archive')->nullable();
                $blueprint->text('no_snippet')->nullable();
                $blueprint->text('max_snippet')->nullable();
                $blueprint->text('max_video_preview')->nullable();
                $blueprint->text('max_image_preview')->nullable();
                $blueprint->text('max_snippet_value')->nullable();
                $blueprint->text('max_video_preview_value')->nullable();
                $blueprint->text('max_image_preview_value')->nullable();
                $blueprint->unsignedBigInteger('seller_id')->nullable();
                $blueprint->string('added_by')->nullable();
                $blueprint->decimal('discount_amount', 40, 20)->default(0);
                $blueprint->string('discount_type')->nullable();
                $blueprint->unsignedBigInteger('customer_id')->nullable();
                $blueprint->unsignedBigInteger('delivery_man_id')->nullable();
                $blueprint->unsignedTinyInteger('rating')->default(0);
                $blueprint->decimal('amount', 24, 3)->default(0);
                $blueprint->string('status')->nullable();
                $blueprint->string('reference')->nullable();
                // A payout request as the seller-facing screens read it, and a clearance sale's window. These are the columns a
                // strict engine refuses a SELECT without: on SQLite the screens answered, on MySQL and MariaDB they did not.
                $blueprint->string('seller_is')->nullable();
                $blueprint->unsignedBigInteger('reserve_entry_id')->nullable();
                $blueprint->unsignedBigInteger('payout_entry_id')->nullable();
                $blueprint->string('currency')->nullable();
                $blueprint->string('method')->nullable();
                $blueprint->text('method_details')->nullable();
                $blueprint->unsignedBigInteger('reviewed_by')->nullable();
                $blueprint->timestamp('reviewed_at')->nullable();
                $blueprint->text('review_note')->nullable();
                $blueprint->timestamp('paid_at')->nullable();
                $blueprint->string('payment_reference')->nullable();
                $blueprint->string('payout_currency')->nullable();
                $blueprint->decimal('payout_amount', 24, 3)->nullable();
                $blueprint->decimal('exchange_rate', 24, 6)->nullable();
                // A clearance sale's window, every column StockClearanceProduct::scopeCheckConfig() asks of its setup. The
                // product list eager-loads the active clearance sale, so a missing one of these answered a 500 on a strict engine.
                $blueprint->timestamp('duration_start_date')->nullable();
                $blueprint->timestamp('duration_end_date')->nullable();
                $blueprint->string('offer_active_time')->nullable();
                $blueprint->time('offer_active_range_start')->nullable();
                $blueprint->time('offer_active_range_end')->nullable();
                $blueprint->string('setup_by')->nullable();
                $blueprint->unsignedBigInteger('user_id')->nullable();
                $blueprint->unsignedBigInteger('shop_id')->nullable();
                $blueprint->unsignedTinyInteger('show_in_homepage')->default(0);
                $blueprint->unsignedTinyInteger('show_in_homepage_once')->default(0);
                $blueprint->unsignedTinyInteger('show_in_shop')->default(0);
                $blueprint->unsignedTinyInteger('is_active')->default(0);
                $blueprint->unsignedTinyInteger('is_default')->default(0);
                $blueprint->unsignedBigInteger('tax_id')->nullable();
                $blueprint->unsignedBigInteger('taxable_id')->nullable();
                $blueprint->string('taxable_type')->nullable();
                $blueprint->string('tax_for')->nullable();
                $blueprint->timestamps();
            });
        }
    }

    /**
     * The body the seller app's Add Product screen sends, with every list as the JSON text the controller decodes.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function addProductBody(array $overrides = []): array
    {
        return $overrides + [
            'name' => json_encode(['A product from the app']),
            'lang' => json_encode(['en']),
            'description' => json_encode(['Added from the seller app']),
            'colors' => json_encode([]),
            'color_image' => json_encode([]),
            'tags' => json_encode([]),
            'choice' => json_encode([]),
            'choice_no' => json_encode([]),
            'choice_attributes' => json_encode([]),
            'images' => json_encode(['product.webp']),
            'thumbnail' => 'product.webp',
            'slug' => 'a-product-from-the-app',
            'category_id' => 1,
            'product_type' => 'physical',
            'unit' => 'pc',
            'discount_type' => 'flat',
            'unit_price' => 10,
            'discount' => 0,
            'shipping_cost' => 0,
            'code' => 'FROMAPP01',
            'minimum_order_qty' => 1,
            'current_stock' => 5,
        ];
    }

    protected function insertSellerProduct(int $id, int $sellerId, ?string $market, int $stock, float $unitPrice): void
    {
        $market = $market === null || !Schema::hasColumn('products', 'storefront_country') ? [] : ['storefront_country' => $market];

        DB::table('products')->insert([
            'id' => $id, 'name' => 'Product ' . $id, 'added_by' => 'seller', 'user_id' => $sellerId,
            'current_stock' => $stock, 'unit_price' => $unitPrice, 'status' => 1,
            // Physical: the stock report and every automation trigger read the shelf, and a product with no type is on no shelf.
            'product_type' => 'physical', 'request_status' => 1, 'slug' => 'product-' . $id, 'code' => 'CODE' . $id,
            // The JSON text columns the product form writes. Left null they decode to null, and the detail and edit screens
            // answer a 500 on an unencodable response rather than the product — which is no way to test what a screen shows.
            'images' => json_encode([]), 'color_image' => json_encode([]), 'colors' => json_encode([]),
            'choice_options' => json_encode([]), 'variation' => json_encode([]), 'attributes' => json_encode([]),
            'category_ids' => json_encode([]), 'discount_type' => 'flat', 'unit' => 'pc',
            // The twelve of the nineteen that EVERY production row carries, so they record their type instead of a bare `null`.
            //
            // `tax` is worth a sentence, because the shape it produces is NOT the type its cast names. The column is a string, the cast
            // is `float`, and the value here is 0 -- so the cast makes it 0.0, `json_encode` writes a whole-number float as `0`, and the
            // recording reads `int`. That is genuinely what a device is served for this row, and a zero rate is the common production
            // case, so it is recorded rather than engineered around. What it still catches: drop the cast and the raw string arrives as
            // `"0"` -> `string`, red; change the cast to string, same. What it cannot catch is float being swapped for int, because at
            // this value they are the same four bytes on the wire. Seeding a fractional rate instead would close that, and would also
            // change a number that order and price arithmetic reads across the sixteen files sharing this world -- a behavioural change
            // dressed as a fixture change, which is not worth it for one bit of type resolution.
            'seller_id' => $sellerId, 'published' => 1, 'refundable' => 1, 'free_shipping' => 0, 'min_qty' => 1,
            'featured' => 0, 'featured_status' => 0, 'flash_deal' => 0, 'is_shipping_cost_updated' => 0,
            'tax' => 0, 'tax_type' => 'percent', 'tax_model' => 'exclude',
            // The three category ids, seeded 2026-12-05 for a reason worth stating, because the FIXTURE's column type was just
            // corrected under them. `2023_04_30_165642` declares all three `string` -- not an integer, which is what twenty-one
            // fixture declarations built them as until that commit -- while `Product::$casts` names all three `'integer'` and the
            // `@property` block says `int`. So the DB keeps a varchar and the model hands PHP and the device an int, which is the
            // same shape `orders.is_pause` and `verification_status` have: the fixture states the COLUMN and the recording shows
            // the CAST winning at the edge. Unseeded they recorded a bare `null`, so the contract could say nothing about them --
            // the correction to their type was invisible from the shape side, which is the whole structural lesson of this round
            // over again. Seeded they record `int`, and what that pins is worth having: drop the cast and a device is served
            // `"4"` -> `string`, red in the commit that does it.
            'category_id' => 4, 'sub_category_id' => 5, 'sub_sub_category_id' => 6,
            // 0 and not null: every product of this world has one price and no variants, which is what a product with no choice
            // options is in production too, and an unseeded column records a `null` that says nothing about the type.
            'variant_product' => 0,
            // The other seven stay unset, each for its own reason: `barcode` and `denied_note` belong to products that have one and to
            // ones that were refused, neither of which this world is about; `meta_title`, `meta_description` and `meta_image` are
            // optional, and `meta_image` feeds an already-recorded `meta_image_full_url` sub-shape that a filename would rewrite;
            // `temp_shipping_cost` is the shipping cost BEFORE an update, and `is_shipping_cost_updated` is 0 here, so a value would be
            // a state production does not hold; and `bought_together_ids` has no type evidence to invent a value against.
            'created_at' => '2026-11-01 10:00:00', 'updated_at' => '2026-11-01 10:00:00',
        ] + $market);
    }

    /**
     * The customer's address book, and the copy of it that every order keeps.
     *
     * `shipping_addresses` has no migration for its own creation -- the installation dump owns it -- so the columns are the ones
     * `tests/Support/BuildsAddressSchema` builds from that dump, declared identically here on purpose. The ORDER's copy is not
     * written by hand: `OrderManager::getOrderAddressSnapshot()` builds it, which is the function the checkout itself calls, so
     * the recorded shape is the snapshot production writes and not one a fixture invented. With the unified address mode dormant
     * -- which is how it ships, and the state of this world -- that snapshot is the address row's own `toArray()`, timestamps
     * included, and the seller app's `BillingAddressData` reads thirteen of its keys.
     *
     * WHAT SEEDING THIS MEASURED, and it is not a thing to tidy. Both `orders.shipping_address` and `orders.billing_address` hold
     * the id of a row of this table, and the answer carries the first as the STRING "7" and the second as the NUMBER 7: `Order`
     * casts `shipping_address` to `string` and declares no cast for `billing_address` at all. The seller app's own fields mirror
     * that exactly -- `VatReportModel` declares `String? shippingAddress` beside `int? billingAddress`, each assigned from an
     * untyped `json[...]` read -- so an installed app would throw on the day either cast was made to match the other. The
     * recorded shapes now hold both types, which is what makes the asymmetry a pinned fact rather than a surprise; whether the
     * answer should be changed is an owner's call about an API contract, not a fixture's.
     */
    protected function giveTheOrdersTheirAddressCopies(): void
    {
        Schema::dropIfExists('shipping_addresses');

        Schema::create('shipping_addresses', function (Blueprint $table) {
            $table->id();
            $table->string('customer_id')->nullable();
            $table->boolean('is_guest')->default(false);
            $table->string('contact_person_name')->nullable();
            $table->string('email')->nullable();
            $table->string('address_type')->default('home');
            $table->string('address')->nullable();
            $table->string('city')->nullable();
            $table->string('zip')->nullable();
            $table->string('phone')->nullable();
            $table->string('state')->nullable();
            $table->string('country')->nullable();
            $table->string('latitude')->nullable();
            $table->string('longitude')->nullable();
            $table->boolean('is_billing')->default(false);
            $table->timestamps();
        });

        // An address as the old forms saved it -- a free-text city, a ZIP, no region and no National Address -- which is what the
        // orders of this world carry: it is the Saudi state that predates the unified address work and the one a seller reading an
        // order placed before it still sees. The same values as `BuildsPanelAddressSchema::makeLegacyAddress()`, so two worlds do
        // not disagree about what an old address looks like.
        DB::table('shipping_addresses')->insert([
            'id' => self::CUSTOMER_ADDRESS, 'customer_id' => '1', 'is_guest' => 0, 'contact_person_name' => 'Sara Alharbi',
            'email' => 'sara@example.test', 'address_type' => 'home', 'address' => 'King Fahd Rd 12', 'city' => 'الرياض',
            'zip' => '12211', 'phone' => '0551234567', 'state' => null, 'country' => 'Saudi Arabia',
            'latitude' => '24.7', 'longitude' => '46.6', 'is_billing' => 0,
            'created_at' => '2026-10-20 09:00:00', 'updated_at' => '2026-10-20 09:00:00',
        ]);

        $snapshot = OrderManager::getOrderAddressSnapshot(addressId: self::CUSTOMER_ADDRESS);

        DB::table('orders')->update([
            'shipping_address' => self::CUSTOMER_ADDRESS, 'billing_address' => self::CUSTOMER_ADDRESS,
            'shipping_address_data' => $snapshot, 'billing_address_data' => $snapshot,
        ]);
    }

    /**
     * The offline payment an order was paid with, which is the only row the seller's order answers nest besides the customer and
     * the courier (`OrderController::details()` eager-loads `order.offlinePayments`).
     *
     * `payment_info` is a JSON OBJECT and its keys are only partly a contract: `RestAPI/v1/OrderController` writes `method_id`
     * and `method_name` itself and then copies in whatever `customer_input` fields the admin gave that payment method, so the
     * rest of the object is the shop's own configuration. The seller app reads it generically for that reason --
     * `OfflinePayments.fromJson` turns it into a list of keys and a list of values -- so what this fixture pins is that
     * `payment_info` is an OBJECT and not the string a refund's column of the same name holds.
     */
    protected function payTheOrderOffline(int $orderId): void
    {
        DB::table('offline_payments')->insert([
            'order_id' => $orderId,
            'payment_info' => json_encode([
                'method_id' => '1',
                'method_name' => 'Bank transfer',
                'transaction_id' => 'TRF-99812',
                'account_holder_name' => 'Sara Alharbi',
            ], JSON_UNESCAPED_UNICODE),
            'created_at' => '2026-11-01 10:10:00', 'updated_at' => '2026-11-01 10:10:00',
        ]);
    }

    /** The seller ledger the statement and one order's breakdown read: the columns those two and the balances ask for, and nothing else. */
    protected function createTheSellerLedger(): void
    {
        Schema::dropIfExists('vendor_ledger_entries');

        Schema::create('vendor_ledger_entries', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('seller_id');
            $table->string('seller_is')->default('seller');
            $table->string('entry_type');
            $table->string('status');
            $table->decimal('credit', 24, 3)->default(0);
            $table->decimal('debit', 24, 3)->default(0);
            $table->decimal('balance_after', 24, 3)->default(0);
            $table->string('currency')->nullable();
            $table->string('reference_type')->nullable();
            // `string(100)`, as the two fixtures written by the money tracks declare it
            // (BuildsWalletAndVendorLedgerSchema, BuildsSellerLedgerWorld) -- NOT an integer. `PayoutService` reserves a payout against
            // a reference of its own making, `'pending-' . uniqid()`, which is the only non-numeric reference any writer in this tree
            // passes; against an integer column a strict server refuses the insert (error 1366) and the whole payout request 500s, which
            // is four failures of this suite in CI run 698. Which type PRODUCTION has is an open question for the owner -- one read-only
            // `SHOW COLUMNS FROM vendor_ledger_entries` settles it, and it is written up in
            // docs/gcc/OPEN-VENDOR-LEDGER-REFERENCE-ID-TYPE.md -- because if production holds an integer then that one line is a live
            // defect: the reserve's reference silently becomes 0, and idempotency, which asks for the reference of the event, then reads
            // every reserve as the same event.
            $table->string('reference_id', 100)->nullable();
            // The line a seller reads on one order's breakdown: `SellerOrderBreakdownService::ledgerEntries()` answers it beside the
            // entry's type, money, status and `available_at`, and the seller app prints it (`OrderBreakdownModel`'s `description`).
            // `VendorLedgerEntry` makes it fillable; without it here the breakdown's ledger list was empty and the five keys a row
            // carries were measured against nothing.
            //
            // TEXT, and the choice is not free. Four fixtures of this one table declare this column and they do not agree:
            // `BuildsWalletAndVendorLedgerSchema` and `BuildsSellerLedgerWorld` say `string`, `BuildsLedgerWorld` and the payout
            // reserve of `SellerWorkContinuesWhileAMarketIsStoppedTest` say `text`. Production is not knowable from this tree --
            // the table has no migration and the installation dump it came from is not in the repository, which the docblock of
            // `2026_11_27_100300_add_legal_entity_to_vendor_ledger_entries_table` says in as many words -- so the wider of the two
            // is taken, because a writer that is given more room than production has fails nothing, and one given less truncates.
            $table->text('description')->nullable();
            $table->timestamp('available_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * The frozen commission of one order line, which is the record that says what a sale actually earned.
     *
     * `order_item_commissions` has NO migration in this repository -- the live table came from the installation dump, which is not in
     * the tree -- so the columns are the ones `OrderItemCommission` makes fillable and `CommissionEngine` writes, declared exactly as
     * `BuildsSellerLedgerWorld::createSellerLedgerTables()` declares them, deliberately and not by coincidence: two fixtures of one
     * table that drift apart are two different worlds, and a test green in one of them says nothing about the other.
     *
     * Built here because `SellerOrderBreakdownService` prefers this table over `order_transactions` and over saying nothing
     * (`commissionFrom()`), and with no table at all the breakdown answered `source: not_recorded` with every figure null -- so the
     * four money keys of the answer and the seven a rule carries had no type recorded at all.
     */
    protected function createTheCommissionLedger(): void
    {
        $this->createTheCommissionLedgerTable();
    }

    /**
     * What one line of one order was charged, the way the engine records a percentage rule.
     *
     * Every column is filled on purpose: a column left to its default is a column whose type the recorded contract reads as the
     * default's and not as the value's, and `fixed_amount` on a percentage rule is 0 in production too -- which is a figure and not
     * an absence, so it is written rather than skipped.
     */
    protected function insertCommissionLine(
        int $orderId,
        int $lineId,
        int $productId,
        int $sellerId,
        string $currency,
        float $commissionableAmount,
        float $percentage,
    ): void {
        DB::table('order_item_commissions')->insert([
            'order_id' => $orderId, 'order_details_id' => $lineId, 'product_id' => $productId, 'seller_id' => $sellerId,
            'seller_is' => 'seller', 'commission_rule_id' => 1, 'rule_scope_type' => 'category', 'rule_label' => 'Medicines, Saudi Arabia',
            'rate_type' => 'percentage', 'percentage' => $percentage, 'fixed_amount' => 0,
            'commissionable_amount' => $commissionableAmount,
            'commission_amount' => round($commissionableAmount * $percentage / 100, 4),
            'seller_net_amount' => round($commissionableAmount - ($commissionableAmount * $percentage / 100), 4),
            'currency' => $currency, 'reversed_amount' => 0,
            'created_at' => '2026-11-01 10:00:00', 'updated_at' => '2026-11-01 10:00:00',
        ]);
    }

    /**
     * A row of the seller's ledger. `$referenceType` and `$referenceId` are what tie an entry to the thing that caused it: the
     * breakdown of one order reads only the entries whose reference is one of that order's own LINES, so an entry inserted without
     * them is an entry no order's breakdown can find.
     */
    protected function insertLedgerEntry(
        int $sellerId,
        string $currency,
        float $credit,
        float $debit,
        string $status = 'available',
        ?string $referenceType = null,
        int|string|null $referenceId = null,
        ?string $description = null,
        ?string $availableAt = null,
    ): void {
        DB::table('vendor_ledger_entries')->insert([
            'seller_id' => $sellerId, 'seller_is' => 'seller', 'entry_type' => 'order_earning', 'status' => $status,
            'credit' => $credit, 'debit' => $debit, 'balance_after' => $credit - $debit, 'currency' => $currency,
            'reference_type' => $referenceType, 'reference_id' => $referenceId === null ? null : (string) $referenceId,
            'description' => $description, 'available_at' => $availableAt,
            'created_at' => '2026-11-01 10:00:00', 'updated_at' => '2026-11-01 10:00:00',
        ]);
    }

    /** A sale in a market whose money is not the store's own: the earning, and the record of its commission, by which the ledger believes the label. */
    protected function insertASaleOnTheLedger(int $sellerId, string $currency, float $credit): void
    {
        $this->createTheCommissionLedgerTable(fresh: false);
        $this->recordTheCommissionOf(sellerId: $sellerId, orderId: 0, orderLine: 0, currency: $currency, sale: $credit, commission: 0);
        $this->insertLedgerEntry(sellerId: $sellerId, currency: $currency, credit: $credit, debit: 0);
    }

    /**
     * The review tables, as production declares them.
     *
     * `reviews` hangs off a product and carries NO market and no seller of its own, so the three review endpoints of
     * `SellerController` have to reach the product to answer whose market a review is in -- which is why they are driven here and
     * not left to the source census. `review_replies` is exactly
     * {@see database/migrations/2024_05_20_133216_create_review_replies_table.php}, `added_by` and `added_by_id` included:
     * `shopProductReviewReply` writes both, and the copy of this table in `BuildsProductCatalog` declares neither, so a reply
     * driven against that one would fail on the column rather than on the bound.
     */
    protected function createTheReviewTables(): void
    {
        Schema::dropIfExists('reviews');
        Schema::dropIfExists('review_replies');

        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->unsignedBigInteger('delivery_man_id')->nullable();
            $table->unsignedBigInteger('order_id')->nullable();
            $table->text('comment')->nullable();
            $table->json('attachment')->nullable();
            $table->integer('rating')->default(5);
            $table->boolean('status')->default(true);
            $table->boolean('is_saved')->default(false);
            $table->timestamps();
        });

        Schema::create('review_replies', function (Blueprint $table) {
            $table->id();
            $table->integer('review_id');
            $table->integer('added_by_id')->nullable();
            $table->string('added_by');
            $table->text('reply_text')->nullable();
            $table->timestamps();
        });
    }

    /**
     * The clearance-sale tables, as production declares them after the money widening.
     *
     * A clearance row carries NO market and no product owner of its own: it names a `product_id` and the shop that added it, so
     * which market a clearance row belongs to is the market of its product, and every one of the five product reaches of
     * `ClearanceSaleController` has to ask the grant to answer whose row it is (K-09).
     *
     * `added_by` and `setup_by` are NOT NULL, as `2024_11_02_075931_create_stock_clearance_products_table` and
     * `2024_11_02_075917_create_stock_clearance_setups_table` declare them, and both `discount_amount` columns are
     * DECIMAL(40,20): `2026_05_07_000001_update_all_decimal_columns_to_40_20.php` widened them from the 18,12 those migrations
     * created, so a fixture at 18,12 would measure a precision the installation no longer has.
     */
    protected function createTheClearanceTables(): void
    {
        Schema::dropIfExists('stock_clearance_products');
        Schema::dropIfExists('stock_clearance_setups');

        Schema::create('stock_clearance_products', function (Blueprint $table) {
            $table->id();
            $table->string('added_by');
            $table->integer('product_id')->nullable();
            $table->integer('setup_id')->nullable();
            $table->integer('user_id')->nullable();
            $table->integer('shop_id')->nullable();
            $table->boolean('is_active')->default(0);
            $table->string('discount_type')->default('percentage')->nullable();
            $table->decimal('discount_amount', 40, 20)->default(0);
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent();
        });

        Schema::create('stock_clearance_setups', function (Blueprint $table) {
            $table->id();
            $table->string('setup_by');
            $table->integer('user_id')->nullable();
            $table->integer('shop_id')->nullable();
            $table->boolean('is_active')->default(0);
            $table->string('discount_type')->default('percentage')->nullable();
            $table->decimal('discount_amount', 40, 20)->default(0);
            $table->string('offer_active_time')->nullable();
            $table->time('offer_active_range_start')->nullable();
            $table->time('offer_active_range_end')->nullable();
            $table->boolean('show_in_homepage')->default(0);
            $table->boolean('show_in_homepage_once')->default(0);
            $table->boolean('show_in_shop')->default(1);
            $table->timestamp('duration_start_date')->nullable();
            $table->timestamp('duration_end_date')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent();
        });
    }

    /**
     * The tables the seller-centre screens read, which the installation dump owns and this repository does not.
     *
     * Built because a controller that answers 500 on a missing table cannot prove anything about narrowing: a refusal matrix over
     * surfaces that throw before they reach a query stays green whether the narrowing is there or not. These are the columns the
     * controllers and the models actually read, so each screen runs to its answer and the rows in it can be counted.
     */
    protected function createTheSellerCentreTables(): void
    {
        foreach (self::SELLER_CENTRE_TABLES as $table) {
            Schema::dropIfExists($table);
        }

        $this->createTheRefundTables();

        // restock_products carries no seller and no market of its own: a restock request belongs to the shop and to the market
        // its product does, which is why the three restock endpoints have to reach the product to answer whose it is. Exactly
        // production's columns ({@see database/migrations/2024_10_01_131352_create_restock_products_table.php}), so a test that
        // narrows the restock screens narrows them against the shape the installation has.
        Schema::create('restock_products', function (Blueprint $table) {
            $table->id();
            $table->integer('product_id');
            $table->string('variant')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent();
        });

        Schema::create('restock_product_customers', function (Blueprint $table) {
            $table->id();
            $table->integer('restock_product_id');
            $table->integer('customer_id')->nullable();
            $table->string('variant')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent();
        });

        Schema::create('return_shipments', function (Blueprint $table) {
            $table->id();
            $table->string('reference')->nullable();
            $table->unsignedBigInteger('order_id')->nullable();
            $table->unsignedBigInteger('order_details_id')->nullable();
            $table->unsignedBigInteger('refund_request_id')->nullable();
            $table->unsignedBigInteger('product_id')->nullable();
            $table->unsignedBigInteger('seller_id')->nullable();
            $table->integer('qty')->default(1);
            $table->string('reason')->nullable();
            $table->string('status')->default(ReturnShipment::STATUS_AUTHORIZED);
            $table->boolean('restock')->default(false);
            $table->string('carrier')->nullable();
            $table->string('tracking_number')->nullable();
            $table->timestamp('received_at')->nullable();
            $table->text('note')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->string('created_by_type')->nullable();
            $table->timestamps();
        });

        Schema::create('seller_bulk_jobs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('seller_id');
            $table->unsignedBigInteger('created_by_staff_id')->nullable();
            $table->unsignedBigInteger('created_by_api_key_id')->nullable();
            $table->string('type');
            $table->string('status')->default('queued');
            $table->integer('total')->default(0);
            $table->integer('processed')->default(0);
            $table->integer('succeeded')->default(0);
            $table->integer('failed')->default(0);
            $table->longText('failures')->nullable();
            $table->longText('input')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });

        Schema::create('seller_automation_rules', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('seller_id');
            $table->unsignedBigInteger('created_by_staff_id')->nullable();
            $table->unsignedBigInteger('created_by_api_key_id')->nullable();
            $table->string('name');
            $table->string('trigger');
            $table->string('action');
            $table->longText('trigger_settings')->nullable();
            $table->longText('action_settings')->nullable();
            $table->longText('scope')->nullable();
            $table->string('status')->default('active');
            $table->integer('max_actions_per_run')->default(25);
            $table->integer('cooldown_minutes')->default(0);
            $table->integer('run_count')->default(0);
            $table->integer('applied_count')->default(0);
            $table->integer('consecutive_failures')->default(0);
            $table->timestamp('last_run_at')->nullable();
            $table->timestamp('last_fired_at')->nullable();
            $table->timestamp('suspended_at')->nullable();
            $table->string('suspension_reason')->nullable();
            $table->string('suspended_by')->nullable();
            $table->timestamps();
        });

        Schema::create('seller_automation_runs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('rule_id');
            $table->unsignedBigInteger('seller_id')->nullable();
            $table->string('outcome')->nullable();
            $table->integer('matched_count')->default(0);
            $table->integer('applied_count')->default(0);
            $table->integer('skipped_count')->default(0);
            $table->integer('failed_count')->default(0);
            $table->boolean('dry_run')->default(false);
            $table->text('message')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->string('actor_type')->nullable();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('actor_name')->nullable();
            $table->string('action')->nullable();
            $table->string('subject_type')->nullable();
            // A string, as the platform's own migration declares it (2026_12_29_100000, `$table->string('subject_id')`): a subject is not
            // always a row id. A storefront's lifecycle decision names the MARKET it concerns -- `subject_id` 'AE' -- and this fixture
            // declared the column an integer, so a strict server refused the line with error 1366, the trail write failed inside the
            // decision's transaction, and rolling that transaction back then failed with "SAVEPOINT trans2 does not exist" -- 39 errors in
            // CI run 698, none of them visible on SQLite, which stores 'AE' in an integer column without complaint.
            $table->string('subject_id')->nullable();
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->json('context')->nullable();
            $table->string('ip_address')->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamps();
        });
        // The two columns that say which market and which company a line concerns, added by the platform's OWN migration rather
        // than typed in here: that migration creates the trail where there is none and otherwise only adds the columns, so a world
        // that builds the table by hand (the installation dump is not in this repository) still gets the shape production has.
        (require database_path('migrations/2026_12_29_100000_create_audit_logs_and_name_the_market_each_line_concerns.php'))->up();
        AuditLogger::forget();

        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->integer('position')->default(0);
            $table->unsignedBigInteger('parent_id')->default(0);
            $table->timestamps();
        });
    }

    /**
     * The refund tables. A refund request carries no market of its own either — the order it reverses does, which is why the
     * refund family is bound by its order and not by a column.
     */
    private function createTheRefundTables(): void
    {
        Schema::create('refund_requests', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_details_id')->nullable();
            $table->unsignedBigInteger('order_id')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->unsignedBigInteger('product_id')->nullable();
            $table->string('status')->default('pending');
            $table->tinyInteger('approved_count')->default(0);
            $table->tinyInteger('denied_count')->default(0);
            $table->decimal('amount', 40, 20)->default(0);
            $table->longText('refund_reason')->nullable();
            $table->text('images')->nullable();
            $table->longText('approved_note')->nullable();
            $table->longText('rejected_note')->nullable();
            $table->longText('payment_info')->nullable();
            $table->string('change_by')->nullable();
            $table->timestamps();
        });
        (require database_path('migrations/2027_05_05_100000_tell_a_return_by_its_pieces.php'))->up();

        Schema::create('refund_statuses', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('refund_request_id');
            $table->string('change_by')->nullable();
            $table->unsignedBigInteger('change_by_id')->nullable();
            $table->string('status')->nullable();
            $table->longText('message')->nullable();
            $table->timestamps();
        });
    }

    /**
     * A customer's refund request against one line of one order, which is the only thing that places it in a market.
     *
     * `$paymentInfo` is how the refund was paid back, and it belongs to ONE state: `RefundStatusService` writes
     * `$refundData['payment_info']` only in the `refunded` branch, beside `change_by = 'admin'`, and leaves it untouched in the
     * pending, approved and rejected ones. So a request still pending carries null there, which is why a pending row alone cannot
     * say what type the column serves -- the seller app reads the key (`refund_model.dart`) and a recorded `null` tells it nothing.
     * Passed, the status is set to `refunded` with it, because a payment note on a request nobody has paid is a state production
     * does not hold.
     */
    protected function insertRefundRequest(
        int $id,
        int $orderId,
        int $productId,
        float $amount,
        string $status = 'pending',
        ?string $paymentInfo = null,
    ): int {
        $lineId = (int) DB::table('order_details')->where('order_id', $orderId)->value('id');

        $paid = $paymentInfo === null ? [] : [
            'status' => 'refunded', 'payment_info' => $paymentInfo, 'change_by' => 'admin',
            'approved_note' => 'Auto approved before refund', 'approved_count' => 1,
        ];

        // `$paid` first: `+` keeps the LEFT operand's keys, and the `status` it carries is the one that must win.
        DB::table('refund_requests')->insert($paid + [
            'id' => $id, 'order_id' => $orderId, 'order_details_id' => $lineId, 'customer_id' => 1, 'product_id' => $productId,
            'status' => $status, 'approved_count' => 0, 'denied_count' => 0, 'amount' => $amount,
            'refund_reason' => 'refund-reason-' . $id, 'images' => json_encode([]),
            'created_at' => '2026-11-01 12:00:00', 'updated_at' => '2026-11-01 12:00:00',
        ]);

        return $lineId;
    }

    /** A return of one order line, which carries no market of its own: the sale it reverses does. */
    protected function insertReturnShipment(int $id, int $sellerId, int $orderId, int $productId): void
    {
        DB::table('return_shipments')->insert([
            'id' => $id, 'reference' => 'RMA-' . $id, 'order_id' => $orderId, 'order_details_id' => null,
            'product_id' => $productId, 'seller_id' => $sellerId, 'qty' => 1, 'reason' => 'damaged',
            'status' => ReturnShipment::STATUS_AUTHORIZED, 'restock' => 0,
            'created_at' => '2026-11-01 11:00:00', 'updated_at' => '2026-11-01 11:00:00',
        ]);
    }

    /** A bulk job's receipt, whose input names the products it was queued against. */
    protected function insertBulkJob(int $id, int $sellerId, array $productIds): void
    {
        DB::table('seller_bulk_jobs')->insert([
            'id' => $id, 'seller_id' => $sellerId, 'type' => 'price_update', 'status' => 'completed',
            'total' => count($productIds), 'processed' => count($productIds), 'succeeded' => count($productIds), 'failed' => 0,
            'failures' => json_encode([]), 'input' => json_encode(['product_ids' => $productIds, 'settings' => ['mode' => 'set', 'value' => 5]]),
            'created_at' => '2026-11-01 11:00:00', 'updated_at' => '2026-11-01 11:00:00',
        ]);
    }

    /** A rule pointed at named products, so the market of what it may touch is decidable. */
    protected function insertAutomationRule(int $id, int $sellerId, array $productIds): void
    {
        DB::table('seller_automation_rules')->insert([
            'id' => $id, 'seller_id' => $sellerId, 'name' => 'Rule ' . $id, 'trigger' => 'low_stock', 'action' => 'hide_listing',
            // A threshold every product in the fixture is under, so the trigger matches both and only the market bound can
            // tell them apart: a test whose trigger already excluded the other market's product would prove nothing.
            'trigger_settings' => json_encode(['threshold' => 1000]), 'action_settings' => json_encode([]),
            'scope' => json_encode(['product_ids' => $productIds]), 'status' => 'active', 'max_actions_per_run' => 25,
            'created_at' => '2026-11-01 11:00:00', 'updated_at' => '2026-11-01 11:00:00',
        ]);
    }

    /**
     * One line of the shop's own trail. A line of no market is a shop-wide one, which is what every line was before the trail
     * carried a market and what the panel and the console still write.
     */
    protected function insertAuditLine(int $sellerId, string $action, ?string $market = null): void
    {
        DB::table('audit_logs')->insert([
            'actor_type' => 'seller', 'actor_id' => $sellerId, 'actor_name' => 'Seller ' . $sellerId, 'action' => $action,
            'subject_type' => 'seller', 'subject_id' => $sellerId, 'before' => json_encode([]), 'after' => json_encode([]),
            'context' => json_encode(['seller_id' => $sellerId]), 'ip_address' => '127.0.0.1',
            StorefrontCatalog::COLUMN => $market,
            'created_at' => '2026-11-01 11:00:00', 'updated_at' => '2026-11-01 11:00:00',
        ]);
    }

    protected function dropTheSellerCentreTables(): void
    {
        foreach (self::SELLER_CENTRE_TABLES as $table) {
            Schema::dropIfExists($table);
        }
    }

    /** Only the grant table, so a test can be the database that never ran its migration without losing the rest of the world. */
    protected function dropOnlyTheMarketGrantTable(): void
    {
        Schema::dropIfExists(SellerMarketScope::TABLE);
    }

    protected function dropTheMarketGrantTable(): void
    {
        Schema::dropIfExists(SellerMarketScope::TABLE);
        Schema::dropIfExists('vendor_ledger_entries');
        Schema::dropIfExists('order_item_commissions');
        foreach ([
            'digital_product_authors', 'digital_product_publishing_houses', 'product_seos', 'product_tag', 'tags', 'translations',
            'system_tax_setups', 'product_vat_taxes', 'reviews', 'review_replies', 'vendor_payout_requests', 'stock_clearance_products', 'stock_clearance_setups',
            'digital_product_variations', 'publishing_houses', 'authors', 'brands', 'taxables', 'taxes',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }
}
