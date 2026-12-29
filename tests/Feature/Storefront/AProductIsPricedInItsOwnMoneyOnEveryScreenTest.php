<?php

namespace Tests\Feature\Storefront;

use App\Models\Product;
use App\Services\ProductBarcodeSheetService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\AssertsNarrowedOrderReads;
use Tests\Support\BuildsPanelOrderEditTables;
use Tests\Support\BuildsReportScreenSales;
use Tests\Support\BuildsTheRestockRequestTables;
use Tests\Support\ReadsPdfText;

/**
 * The screens of the two panels that print an amount OF A PRODUCT: its price, its variation's, its delivery, what is taken off it and what was sold.
 *
 * A storefront prices its catalogue in its own money and nothing is converted between storefronts (GCC-05), so a Kuwaiti product costs 12.128 dinars
 * wherever a person reads it. The admin's list of products, the exports and the customer's shop said so; the low stock list, the restock requests,
 * the gallery, the offers, the seller's own screens and the label printed for the shelf read the same figure at the operator's rate, 45.48SAR.
 *
 * Two products with the SAME figures are put in one shop, one for each country, and every screen is read off the page its real route serves.
 */
class AProductIsPricedInItsOwnMoneyOnEveryScreenTest extends ApiAddressTestCase
{
    use AssertsNarrowedOrderReads;
    use BuildsPanelOrderEditTables;
    use BuildsReportScreenSales;
    use BuildsTheRestockRequestTables;
    use ReadsPdfText;

    private const SAUDI = 31;

    private const KUWAITI = 32;

    /** What the products hold, by what it is, as Kuwait's is printed and as the default storefront's is: at 3.75, the operator's own rate. */
    private const PRINTED = [
        'price' => [self::KUWAITI => '12.128KD', self::SAUDI => '45.48SAR'],
        'variation' => [self::KUWAITI => '11.904KD', self::SAUDI => '44.64SAR'],
        'delivery' => [self::KUWAITI => '0.512KD', self::SAUDI => '1.92SAR'],
        'delivery asked for' => [self::KUWAITI => '0.768KD', self::SAUDI => '2.88SAR'],
        'what delivery would rise by' => [self::KUWAITI => '0.256KD', self::SAUDI => '0.96SAR'],
        'discount' => [self::KUWAITI => '1.024KD', self::SAUDI => '3.84SAR'],
        'offer' => [self::KUWAITI => '0.256KD', self::SAUDI => '0.96SAR'],
        'price in the offer' => [self::KUWAITI => '11.872KD', self::SAUDI => '44.52SAR'],
        'sold' => [self::KUWAITI => '11.104KD', self::SAUDI => '41.64SAR'],
    ];

    /** What the page of one product prints of it, from the top. */
    private const ONE_PRODUCT = ['price in the offer', 'price', 'offer', 'variation', 'sold', 'delivery', 'discount'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildReportScreenWorld();
        $this->buildTheTablesOfAProductScreen();
        Schema::hasColumn('sellers', 'stock_limit') || Schema::table('sellers', static fn (Blueprint $table) => $table->integer('stock_limit')->default(0));
        DB::table('products')->delete();

        $this->stock(product: self::SAUDI, market: 'SA');
        $this->stock(product: self::KUWAITI, market: 'KW');
        $this->sell(101, 12.128, self::NOTHING_RECORDED, line: ['product_id' => self::SAUDI, 'discount' => 1.024]);
        $this->sell(102, 12.128, self::DINARS, line: ['product_id' => self::KUWAITI, 'discount' => 1.024]);
    }

    /** Every screen that lists the two products together, and what it prints of each. */
    public static function screens(): array
    {
        return [
            'the low stock list of the platform' => ['/admin/products/stock-limit-list/vendor', ['price']],
            'the delivery costs a vendor asks for' => ['/admin/products/updated-product-list/seller', ['delivery', 'delivery asked for', 'what delivery would rise by']],
            'the search an offer is filled from' => ['/admin/products/search-all-product?searchValue=serum', ['price']],
            'the products chosen for an offer' => ['/admin/products/multiple-product-details?productIds[]=31&productIds[]=32', ['price']],
            'the products of a flash deal' => ['/admin/deal/add-product/1', ['price']],
            'the gallery of the platform' => ['/admin/products/product-gallery', ['price', 'delivery', 'offer', 'variation']],
            'the products of a vendor' => ['/admin/vendors/view/1/product', ['price']],
            'the clearance sale of a vendor' => ['/admin/vendors/view/1/clearance_sale', ['price', 'offer', 'price in the offer']],
            'the product report of the platform' => ['/admin/report/all-product', ['price', 'price', 'price']],
            "a seller's products" => ['/vendor/products/list/all', ['price', 'price in the offer']],
            "a seller's low stock list" => ['/vendor/products/stock-limit-list', ['price']],
            "a seller's restock requests" => ['/vendor/products/request-restock-list', ['price']],
            "a seller's gallery" => ['/vendor/products/product-gallery', ['price', 'delivery', 'offer', 'variation']],
            "a seller's product report" => ['/vendor/report/all-product', ['price', 'price', 'price']],
        ];
    }

    #[DataProvider('screens')]
    public function test_each_product_of_a_list_is_priced_in_the_money_of_its_own_country(string $url, array $figures): void
    {
        $this->openThePanel(of: explode('/', $url)[1]);

        $this->assertEqualsCanonicalizing(
            [...$this->printed(self::KUWAITI, $figures), ...$this->printed(self::SAUDI, $figures)],
            $this->amountsOf($url),
        );
    }

    /** The platform is asked for its own goods here, so the two products are the platform's for this one screen. */
    public function test_the_restock_requests_of_the_platform_are_priced_in_the_money_of_each_product(): void
    {
        DB::table('products')->update(['added_by' => 'admin']);
        $this->openThePanel(of: 'admin');

        $this->assertEqualsCanonicalizing(array_values(self::PRINTED['price']), $this->amountsOf('/admin/products/request-restock-list'));
    }

    /**
     * The search a clearance sale is filled from states what a product costs today and what it cost before its discount. It rounds as the shop does,
     * and does not cut: 15% off 12.128 is 10.3088, which the shop sells at 10.309 dinars, or 38.66 riyals at the operator's rate.
     */
    public function test_the_search_a_clearance_sale_is_filled_from_prices_each_product_in_its_own_money(): void
    {
        DB::table('stock_clearance_products')->delete();
        DB::table('products')->update(['discount' => 15, 'discount_type' => 'percent']);

        foreach (['vendor' => '/vendor/clearance-sale', 'admin' => '/admin/deal/clearance-sale'] as $panel => $sale) {
            DB::table('products')->update(['added_by' => $panel === 'admin' ? 'admin' : 'seller']);
            $this->openThePanel(of: $panel);
            $search = $sale . '/search?searchValue=serum';

            config(['gcc.storefronts.currency.enabled' => true]);
            $this->assertSame(['10.309KD', '12.128KD', '38.66SAR', '45.48SAR'], $this->amountsOf($search), $panel);

            config(['gcc.storefronts.currency.enabled' => false]);
            $this->assertSame(['38.66SAR', '45.48SAR', '38.66SAR', '45.48SAR'], $this->amountsOf($search), $panel);
        }
    }

    /**
     * Each amount puts the market of its product in force and takes it out again. The rows of `currencies` that takes are read for the page, and not
     * for the amount: a list of a hundred products asks the database about money as often as a list of two.
     */
    #[DataProvider('screens')]
    public function test_a_longer_list_does_not_read_the_currencies_more_often(string $url, array $figures): void
    {
        $this->openThePanel(of: explode('/', $url)[1]);
        $readsOfTheMoney = function () use (&$url): array {
            // As a request of its own, and the first of its session: nothing has left the platform's own money there yet.
            $this->app->forgetScopedInstances();
            cache()->forget('active_currency_list');
            session()->forget(['system_default_currency_info', 'currency_code', 'currency_symbol', 'currency_exchange_rate', 'usd', 'default']);

            return array_values(preg_grep('/from \W?currencies/', $this->statementsOf(fn (): array => $this->amountsOf($url))));
        };

        // What the first request of all has to find out is not a cost of the list.
        $readsOfTheMoney();
        $forTwo = $readsOfTheMoney();
        foreach (range(41, 48) as $product) {
            $this->stock(product: $product, market: $product % 2 === 0 ? 'KW' : 'SA');
            $this->sell(100 + $product, 12.128, self::NOTHING_RECORDED, line: ['product_id' => $product]);
        }
        $url .= str_contains($url, 'productIds') ? '&productIds[]=' . implode('&productIds[]=', range(41, 48)) : '';

        $forTen = $readsOfTheMoney();

        $this->assertNotSame([], $forTwo);
        $this->assertEqualsCanonicalizing($forTwo, $forTen);
    }

    /** The page of one product, the sheet of labels its seller prints, and the same sheet asked for from the seller's phone. */
    public function test_the_pages_of_one_product_are_in_its_own_money_from_the_sales_down_to_the_label(): void
    {
        $this->openThePanel(of: 'vendor');

        foreach ([self::KUWAITI, self::SAUDI] as $product) {
            $this->assertSame($this->printed($product, self::ONE_PRODUCT), $this->amountsOf("/vendor/products/view/{$product}"));
            $this->assertSame($this->printed($product, array_fill(0, 4, 'price')), $this->amountsOf("/vendor/products/barcode/{$product}"));
            $this->assertSame($this->printed($product, ['price', 'price']), $this->amountsOnTheSheetAskedForFromThePhone($product, labels: 2));
        }
    }

    /** The window a product is added to a sale from: as it opens, and as it is drawn again when another variation is picked. */
    public static function windowsAProductIsAddedFrom(): array
    {
        return [
            'the platform opens it' => ['admin', 'edit-order-product-modal-view', 'htmlView'],
            'the platform picks a variation' => ['admin', 'edit-order-product-variant-price', 'product_quick_view_details'],
            'a seller opens it' => ['vendor', 'edit-order-product-modal-view', 'htmlView'],
            'a seller picks a variation' => ['vendor', 'edit-order-product-variant-price', 'product_quick_view_details'],
        ];
    }

    /**
     * Everything in that window is a figure of the SALE, and its prices were printed so. What is taken off the product stands in a badge above them
     * and was read at the operator's rate: a discount in riyals over a price in dinars.
     */
    #[DataProvider('windowsAProductIsAddedFrom')]
    public function test_what_is_taken_off_a_product_added_to_a_sale_is_in_the_money_of_that_sale(string $panel, string $window, string $markup): void
    {
        $this->openTheSalesForAnEdit();
        $this->openThePanel(of: $panel);

        $amountsOf = fn (int $order, int $product): array => $this->amountsIn((string) $this->post(
            "/{$panel}/orders/{$window}",
            ['order_id' => $order, 'product_id' => $product],
        )->assertOk()->json($markup));

        $this->assertEqualsCanonicalizing(['-0.256KD', '11.904KD', '11.648KD', '11.648KD'], $amountsOf(102, self::KUWAITI));
        $this->assertEqualsCanonicalizing(['-0.96SAR', '44.64SAR', '43.68SAR', '43.68SAR'], $amountsOf(101, self::SAUDI));
    }

    /** A platform whose storefronts have no money of their own prints both products at the operator's rate, which is what every screen printed. */
    public function test_where_no_storefront_has_a_currency_every_screen_prints_what_it_printed(): void
    {
        config(['gcc.storefronts.currency.enabled' => false]);

        foreach (['admin', 'vendor'] as $panel) {
            $this->openThePanel(of: $panel);

            foreach (self::screens() as $screen => [$url, $figures]) {
                if (str_starts_with($url, "/{$panel}/")) {
                    $this->assertEqualsCanonicalizing($this->printed(self::SAUDI, [...$figures, ...$figures]), $this->amountsOf($url), $screen);
                }
            }
        }

        $this->assertSame($this->printed(self::SAUDI, self::ONE_PRODUCT), $this->amountsOf('/vendor/products/view/' . self::KUWAITI));
    }

    /**
     * The same screens counted at source, because a count is what a cell added later cannot pass: so many figures of a product, and not one converted
     * at the rate of whichever currency is in force for the reader. Each is read whole above but the sheet of labels, which is read as the PDF it is.
     */
    public function test_no_screen_of_a_product_converts_a_figure_of_it_at_the_readers_own_rate(): void
    {
        $screens = [
            'admin-views/deal/add-product' => 1,
            'admin-views/partials/_search-product' => 1,
            'admin-views/partials/_select-product' => 1,
            'admin-views/product/partials/file/_facts' => 1,
            'admin-views/product/partials/file/_files' => 1,
            'admin-views/product/partials/file/_kinds' => 1,
            'admin-views/product/partials/file/_thing' => 2,
            'admin-views/product/partials/offcanvas/_product-gallery-details-offcanvas' => 2,
            'admin-views/product/request-restock-list' => 1,
            'admin-views/product/stock-limit-list' => 1,
            'admin-views/product/updated-product-list' => 3,
            'admin-views/report/partials/_goods-lines' => 3,
            'admin-views/vendor/view/clearance_sale' => 4,
            'admin-views/vendor/view/product' => 1,
            'vendor-views/product/barcode' => 1,
            'vendor-views/product/barcode-pdf' => 1,
            'vendor-views/product/partials/_glance' => 1,
            'vendor-views/product/partials/file/_counter' => 3,
            'vendor-views/product/partials/file/_facts' => 2,
            'vendor-views/product/partials/file/_sells' => 1,
            'vendor-views/product/partials/list/_row' => 1,
            'vendor-views/product/partials/offcanvas/_product-gallery-details-offcanvas' => 2,
            'vendor-views/product/partials/_update-stock' => 1,
            'vendor-views/product/request-restock-list' => 1,
            'vendor-views/product/stock-limit-list' => 1,
            'vendor-views/report/partials/_race' => 3,
        ];

        foreach ($screens as $screen => $figures) {
            $document = (string) file_get_contents(resource_path("views/{$screen}.blade.php"));

            $this->assertSame($figures, substr_count($document, 'productMoney('), "{$screen} prints each figure in the money of its product");
            $this->assertSame(
                0,
                preg_match_all('/usdToDefaultCurrency\(|setCurrencySymbol\(|webCurrencyConverter\(/', $document),
                "{$screen} converts a figure of ONE product at the rate of whichever currency is in force",
            );
        }

        // The search of a clearance sale rounds as the shop does, so its two figures keep the shop's converter, each inside the market of its product.
        $inItsMarket = '/withinTheMarketOfProduct\(\s*product: \$product,\s*callback: fn \(\) => webCurrencyConverter\(/';
        foreach (['admin-views/deal', 'vendor-views/promotion'] as $panel) {
            $search = (string) file_get_contents(resource_path("views/{$panel}/clearance-sale/partials/_search-product.blade.php"));

            $this->assertSame(2, preg_match_all($inItsMarket, $search), "{$panel}: the search prints each figure in the money of its product");
            $this->assertSame(2, preg_match_all('/usdToDefaultCurrency\(|setCurrencySymbol\(|webCurrencyConverter\(/', $search), $panel);
        }
    }

    /** @return list<string> */
    private function printed(int $product, array $figures): array
    {
        return array_map(static fn (string $figure): string => self::PRINTED[$figure][$product], $figures);
    }

    /**
     * Every amount the screen prints of its products, in the order a reader meets them, repeats and all. The two product reports carry one more above
     * their table, which is a total over all of them and is counted where totals are.
     *
     * @return list<string>
     */
    private function amountsOf(string $url): array
    {
        $response = $this->get($url)->assertOk();
        $html = $response->headers->get('Content-Type') === 'application/json' ? $response->json('result') : $response->getContent();

        return $this->amountsIn(str_contains($url, '/report/') ? strstr($html, '<tbody') : $html);
    }

    /** @return list<string> */
    private function amountsOnTheSheetAskedForFromThePhone(int $product, int $labels): array
    {
        $link = app(ProductBarcodeSheetService::class)->getLink(product: Product::withoutGlobalScopes()->findOrFail($product), quantity: $labels);

        return $this->amountsIn($this->textOfPdf((string) $this->get($link)->assertOk()->getContent()));
    }

    /** @return list<string> the amounts of a text without the space a panel keeps between an amount and its currency */
    private function amountsIn(string $text): array
    {
        preg_match_all('/-?[\d,]+\.\d{2,3}(?:SAR|KD)/', str_replace("\u{00A0}", '', $text), $amounts);

        return $amounts[0];
    }

    private function stock(int $product, string $market): void
    {
        $when = ['created_at' => now(), 'updated_at' => now()];

        DB::table('products')->insert($when + [
            'id' => $product, 'name' => $market . ' serum', 'slug' => 'serum-' . $product, 'code' => 'SKU' . $product,
            'storefront_country' => $market, 'added_by' => 'seller', 'user_id' => self::FIRST_VENDOR, 'current_stock' => 1,
            'unit_price' => 12.128, 'discount' => 1.024, 'discount_type' => 'flat', 'shipping_cost' => 0.512, 'temp_shipping_cost' => 0.768,
            'variation' => json_encode([['type' => 'Red', 'price' => 11.904, 'sku' => 'RED' . $product, 'qty' => 1]]),
            'tax' => 0, 'tax_type' => 'percent', 'tax_model' => 'exclude', 'category_ids' => '[]', 'choice_options' => '[]', 'images' => '[]',
            'colors' => '[]', 'is_shipping_cost_updated' => 0,
        ]);
        DB::table('restock_products')->insert($when + ['id' => $product, 'product_id' => $product]);
        DB::table('restock_product_customers')->insert($when + ['restock_product_id' => $product, 'customer_id' => $this->buyer->id]);
        DB::table('flash_deal_products')->insert(['flash_deal_id' => 1, 'product_id' => $product]);
        DB::table('stock_clearance_products')->insert([
            'setup_id' => 1, 'product_id' => $product, 'added_by' => 'vendor', 'user_id' => self::FIRST_VENDOR, 'shop_id' => 1, 'is_active' => 1,
            'discount_type' => 'flat', 'discount_amount' => 0.256,
        ]);
    }

    /** What an edit reads besides: the product as its line recorded it, a colour by its code, and who wrote and published a digital product. */
    private function openTheSalesForAnEdit(): void
    {
        $this->createTheTablesTheOrderEditUses();
        foreach ([self::SAUDI, self::KUWAITI] as $product) {
            $recorded = json_encode(DB::table('products')->find($product));
            DB::table('order_details')->where('product_id', $product)->update(['product_details' => $recorded]);
        }
        foreach ([
            '2024_08_04_123805_create_authors_table', '2024_08_04_123845_create_publishing_houses_table',
            '2024_08_04_124023_create_digital_product_authors_table', '2024_08_04_124046_create_digital_product_publishing_houses_table',
        ] as $migration) {
            (require database_path("migrations/{$migration}.php"))->up();
        }
    }

    private function buildTheTablesOfAProductScreen(): void
    {
        $this->buildTheRestockRequestTables();
        foreach (['stock_clearance_products', 'stock_clearance_setups', 'categories'] as $anotherWorlds) {
            Schema::dropIfExists($anotherWorlds);
        }
        foreach ([
            '2024_05_26_152339_create_product_seos_table', '2024_11_02_075917_create_stock_clearance_setups_table',
            '2024_11_02_075931_create_stock_clearance_products_table',
        ] as $migration) {
            (require database_path("migrations/{$migration}.php"))->up();
        }
        Schema::create('categories', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->nullable();
            $table->unsignedBigInteger('parent_id')->default(0);
            $table->integer('position')->default(0);
            $table->boolean('home_status')->default(false);
            $table->timestamps();
        });
        Schema::create('brands', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->nullable();
            $table->boolean('status')->default(true);
            $table->timestamps();
        });
        Schema::create('tags', function (Blueprint $table): void {
            $table->id();
            $table->string('tag');
            $table->timestamps();
        });
        Schema::create('product_tag', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('tag_id');
            $table->timestamps();
        });
        Schema::create('flash_deals', function (Blueprint $table): void {
            $table->id();
            $table->string('title')->nullable();
            $table->string('deal_type')->nullable();
            $table->boolean('status')->default(true);
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->timestamps();
        });
        Schema::create('flash_deal_products', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('flash_deal_id');
            $table->unsignedBigInteger('product_id');
            $table->timestamps();
        });
        Schema::table('products', function (Blueprint $table): void {
            foreach (['colors', 'attributes'] as $column) {
                $table->text($column)->nullable();
            }
            foreach (['category_id', 'sub_category_id', 'sub_sub_category_id', 'unit', 'video_provider', 'video_url', 'barcode'] as $column) {
                $table->string($column)->nullable();
            }
            $table->longText('details')->nullable();
            $table->decimal('temp_shipping_cost', 40, 20)->nullable();
            $table->boolean('is_shipping_cost_updated')->nullable();
            $table->boolean('featured')->default(false);
        });

        $this->setSetting('stock_limit', '5');
        DB::table('flash_deals')->insert([
            'id' => 1, 'title' => 'Deal', 'deal_type' => 'flash_deal', 'start_date' => now(), 'end_date' => now()->addDay(),
        ]);
        DB::table('stock_clearance_setups')->insert([
            'id' => 1, 'setup_by' => 'vendor', 'user_id' => self::FIRST_VENDOR, 'shop_id' => 1, 'is_active' => 1, 'discount_type' => 'product_wise',
            'offer_active_time' => 'always', 'duration_start_date' => now()->subDay(), 'duration_end_date' => now()->addDay(),
        ]);
    }
}
