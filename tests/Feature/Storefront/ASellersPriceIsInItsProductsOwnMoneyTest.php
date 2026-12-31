<?php

namespace Tests\Feature\Storefront;

use App\Services\Storefront\StorefrontResolver;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\FindsNoMoneyOfAnotherMarket;
use Tests\Support\SellsOneProductInTwoMarkets;
use Tests\Support\TeachesSqliteTheDateFunctionsOfMysql;
use Tests\TestCase;

/**
 * A price is typed, stored and shown in the money of the market its product is sold in, whichever form it is typed on.
 *
 * Each storefront has a catalogue, prices and a currency of its own and nothing is converted from another one (docs/gcc/DECISIONS.md), so a
 * product of a market with its own currency stores the figure that was typed, to that currency's decimals. Every other product stores what the
 * platform has always stored: the typed figure at the platform's own rate. The operator's form kept that rule first; the seller's form, the
 * seller app and its older API keep the same one here, asked at their real routes.
 */
class ASellersPriceIsInItsProductsOwnMoneyTest extends TestCase
{
    use FindsNoMoneyOfAnotherMarket;
    use SellsOneProductInTwoMarkets;
    use TeachesSqliteTheDateFunctionsOfMysql;

    protected function setUp(): void
    {
        parent::setUp();
        // The year of the orders of this world: the seller's report is read for "this year".
        $this->travelTo(now()->setDate(2026, 12, 3));
        $this->teachSqliteTheDateFunctionsOfMysql();

        $this->sellOneProductInTwoMarkets();
    }

    protected function tearDown(): void
    {
        $this->dropTheTablesOfThePages();
        $this->dropTheTwoMarkets();

        parent::tearDown();
    }

    /** @return array<string, array{string}> */
    public static function everyFormThatEditsAProduct(): array
    {
        return [
            'the operator\'s form' => ['admin'], 'the seller\'s form' => ['vendor'], 'the seller app' => ['v3'], 'the older seller app' => ['v2'],
        ];
    }

    /** @return array<string, array{string}> the older API has no digital variants */
    public static function everyFormThatPricesADigitalVariant(): array
    {
        return array_diff_key(self::everyFormThatEditsAProduct(), ['the older seller app' => true]);
    }

    // ---- editing ----------------------------------------------------------------------------------------------------------------

    #[DataProvider('everyFormThatEditsAProduct')]
    public function test_an_amount_typed_for_a_kuwaiti_product_is_stored_in_dinars_as_it_was_typed(string $form): void
    {
        $this->editThrough($form, self::IN_KUWAIT, ['unit_price' => '3.505', 'discount' => '1.25', 'shipping_cost' => '0.5']);

        $stored = $this->stored(self::IN_KUWAIT);
        $this->assertStoredAmount(3.505, $stored->unit_price, $form . ' was typed 3.505 dinars');
        $this->assertStoredAmount(1.25, $stored->discount, $form . ' was typed a discount of 1.25 dinars');
        $this->assertStoredAmount(0.5, $stored->shipping_cost, $form . ' was typed a shipping cost of 0.5 dinars');

        $this->editThrough($form, self::IN_KUWAIT, ['unit_price' => '1.255', 'discount' => '0.005']);

        $this->assertStoredAmount(1.255, $this->stored(self::IN_KUWAIT)->unit_price, $form . ' was typed 1.255 dinars where the operator typed two decimals');
        $this->assertStoredAmount(0.005, $this->stored(self::IN_KUWAIT)->discount, $form . ' was typed a discount of five fils');
    }

    #[DataProvider('everyFormThatEditsAProduct')]
    public function test_an_amount_typed_for_a_saudi_product_is_stored_as_it_always_was(string $form): void
    {
        $this->editThrough($form, self::IN_SAUDI_ARABIA, ['unit_price' => '75.015', 'discount' => '7.5', 'shipping_cost' => '3.75']);

        $stored = $this->stored(self::IN_SAUDI_ARABIA);
        $this->assertStoredAmount(75.015 / self::RIYALS_TO_THE_BASE, $stored->unit_price, $form . ' was typed 75.015 riyals');
        $this->assertStoredAmount(7.5 / self::RIYALS_TO_THE_BASE, $stored->discount, $form . ' was typed a discount of 7.5 riyals');
        $this->assertStoredAmount(3.75 / self::RIYALS_TO_THE_BASE, $stored->shipping_cost, $form . ' was typed a shipping cost of 3.75 riyals');
    }

    #[DataProvider('everyFormThatEditsAProduct')]
    public function test_a_typed_figure_is_stored_to_the_decimals_its_market_prints(string $form): void
    {
        $this->editThrough($form, self::IN_KUWAIT, ['unit_price' => '3.5059']);

        $this->assertStoredAmount(3.506, $this->stored(self::IN_KUWAIT)->unit_price, $form . ' was typed a price finer than one fils');
    }

    #[DataProvider('everyFormThatEditsAProduct')]
    public function test_with_the_markets_money_switched_off_every_product_is_priced_in_the_platforms_money(string $form): void
    {
        config(['gcc.storefronts.currency.enabled' => false]);

        $this->editThrough($form, self::IN_KUWAIT, ['unit_price' => '3.505']);

        $this->assertStoredAmount(3.505 / self::RIYALS_TO_THE_BASE, $this->stored(self::IN_KUWAIT)->unit_price, $form . ' has no market money to use');
    }

    #[DataProvider('everyFormThatEditsAProduct')]
    public function test_the_variants_of_a_product_are_priced_in_its_own_market(string $form): void
    {
        $this->editThrough($form, self::IN_KUWAIT, $this->oneSize('2.5056'));
        $this->editThrough($form, self::IN_SAUDI_ARABIA, $this->oneSize('37.5'));

        $this->assertStoredAmount(2.506, $this->storedVariantPrice(self::IN_KUWAIT), $form . ' was typed 2.5056 dinars for one size');
        $this->assertStoredAmount(10, $this->storedVariantPrice(self::IN_SAUDI_ARABIA), $form . ' was typed 37.5 riyals for one size');
    }

    #[DataProvider('everyFormThatPricesADigitalVariant')]
    public function test_the_files_of_a_digital_product_are_priced_in_its_own_market(string $form): void
    {
        $this->editThrough($form, self::IN_KUWAIT, $this->oneDigitalFile('1.2506'));
        $added = $this->digitalPrice(self::IN_KUWAIT);
        $this->editThrough($form, self::IN_KUWAIT, $this->oneDigitalFile('2.5056'));

        $this->assertStoredAmount(1.251, $added, $form . ' was typed 1.2506 dinars for a new file');
        $this->assertStoredAmount(2.506, $this->digitalPrice(self::IN_KUWAIT), $form . ' was typed 2.5056 dinars for a file the product had');
    }

    // ---- adding -----------------------------------------------------------------------------------------------------------------

    /** @return array<string, array{string}> */
    public static function everySellersFormThatAddsAProductToAMarket(): array
    {
        return ['the seller\'s form' => ['vendor'], 'the seller app' => ['v3']];
    }

    #[DataProvider('everySellersFormThatAddsAProductToAMarket')]
    public function test_a_new_product_is_priced_in_the_market_the_shop_works_in(string $form): void
    {
        $this->theShopWorksIn('KW');

        $typed = ['unit_price' => '3.505', 'discount' => '1.25', 'shipping_cost' => '0.5', 'currency' => 'KWD'];
        $added = $this->addThrough($form, $typed + $this->oneSize('2.505'));

        $this->assertSame('KW', $added->storefront_country, $form . ' put the product in another market than the one its price was typed for');
        $this->assertStoredAmount(3.505, $added->unit_price, $form . ' was typed 3.505 dinars');
        $this->assertStoredAmount(1.25, $added->discount, $form . ' was typed a discount of 1.25 dinars');
        $this->assertStoredAmount(0.5, $added->shipping_cost, $form . ' was typed a shipping cost of 0.5 dinars');
        $this->assertStoredAmount(2.505, $this->storedVariantPrice($added->id), $form . ' was typed 2.505 dinars for one size');
    }

    #[DataProvider('everySellersFormThatAddsAProductToAMarket')]
    public function test_the_files_of_a_new_digital_product_are_priced_in_the_market_the_shop_works_in(string $form): void
    {
        $this->theShopWorksIn('KW');

        $added = $this->addThrough($form, ['currency' => 'KWD'] + $this->oneDigitalFile('2.505'));

        $this->assertStoredAmount(2.505, $this->digitalPrice($added->id), $form . ' was typed 2.505 dinars for a file');
    }

    #[DataProvider('everySellersFormThatAddsAProductToAMarket')]
    public function test_a_new_product_of_a_shop_that_holds_no_market_is_priced_as_it_always_was(string $form): void
    {
        $added = $this->addThrough($form, ['unit_price' => '75']);

        $this->assertSame('SA', $added->storefront_country);
        $this->assertStoredAmount(75 / self::RIYALS_TO_THE_BASE, $added->unit_price, $form . ' was typed 75 riyals');
    }

    /** The older API names no market and saves in the default storefront, so its price is that storefront's for a shop that holds every one. */
    public function test_a_new_product_of_the_older_seller_app_is_priced_in_the_default_storefronts_money(): void
    {
        $this->theShopWorksIn(...StorefrontResolver::fromConfig()->configuredCountries());

        $added = $this->addThrough('v2', ['unit_price' => '75']);

        $this->assertSame('SA', $added->storefront_country);
        $this->assertStoredAmount(75 / self::RIYALS_TO_THE_BASE, $added->unit_price, 'the older app was typed 75 riyals');
    }

    public function test_the_older_seller_app_adds_nothing_for_a_shop_that_holds_some_markets_and_not_others(): void
    {
        $this->theShopWorksIn('KW');
        $before = DB::table('products')->count();

        $this->postAddThrough('v2', ['unit_price' => '75'])->assertForbidden();

        $this->assertSame($before, DB::table('products')->count());
    }

    /** @param array<string, mixed> $fields as the panel posts them */
    private function addThrough(string $form, array $fields): object
    {
        return $this->productAddedBy(write: fn () => $this->assertSaved(answer: $this->postAddThrough($form, $fields), by: $form));
    }

    /** @param array<string, mixed> $fields as the panel posts them */
    private function postAddThrough(string $form, array $fields): TestResponse
    {
        return match ($form) {
            'vendor' => $this->vendorPanel('post', 'products/add', $this->panelForm($fields + ['existing_images' => ['product.webp']])),
            'v3' => $this->sellerApi('post', 'products/add', $this->addProductBody($this->asTheAppPosts($fields))),
            'v2' => $this->legacySellerApi('post', 'products/add', $this->legacyAppForm($fields)),
        };
    }

    // ---- the money an app says it posts -----------------------------------------------------------------------------------------------

    private const IN_ANOTHER_CURRENCY = 'This product is priced in the currency of its own country, and the app sent its amounts in another one. '
        . 'Update the app, choose that country in it, and save again';

    /** @return array<string, array{string}> */
    public static function eitherSellerApp(): array
    {
        return ['the seller app' => ['v3'], 'the older seller app' => ['v2']];
    }

    /** An app that names no currency reads a price at the platform's rate, so what it posts is not an amount of a Kuwaiti product. */
    #[DataProvider('eitherSellerApp')]
    public function test_amounts_an_app_sends_in_another_currency_than_the_products_are_refused_and_nothing_is_written(string $form): void
    {
        $before = $this->stored(self::IN_KUWAIT);

        foreach (['', 'SAR', 'USD', ['KWD']] as $currency) {
            $answer = $this->postEditThrough($form, self::IN_KUWAIT, ['unit_price' => '28.13', 'currency' => $currency]);

            $this->assertContains(['code' => 'currency', 'message' => self::IN_ANOTHER_CURRENCY], $answer->json('errors'));
            $this->assertEquals($before, $this->stored(self::IN_KUWAIT));
        }

        $this->editThrough($form, self::IN_KUWAIT, ['unit_price' => '7.505', 'currency' => 'kwd']);
        $this->assertStoredAmount(7.505, $this->stored(self::IN_KUWAIT)->unit_price, $form . ' names the currency it was told');
    }

    #[DataProvider('eitherSellerApp')]
    public function test_amounts_of_a_product_the_platform_prices_are_taken_from_an_app_that_names_no_currency_or_the_platforms(string $form): void
    {
        foreach (['75' => '', '78.75' => 'SAR'] as $typed => $currency) {
            $this->editThrough($form, self::IN_SAUDI_ARABIA, ['unit_price' => (string) $typed, 'currency' => $currency]);
            $this->assertStoredAmount($typed / self::RIYALS_TO_THE_BASE, $this->stored(self::IN_SAUDI_ARABIA)->unit_price, $form . ' was typed ' . $typed);
        }

        $refused = $this->postEditThrough($form, self::IN_SAUDI_ARABIA, ['unit_price' => '7.505', 'currency' => 'KWD']);

        $this->assertContains(['code' => 'currency', 'message' => self::IN_ANOTHER_CURRENCY], $refused->json('errors'));
        $this->assertStoredAmount(21, $this->stored(self::IN_SAUDI_ARABIA)->unit_price, $form . ' named dinars for a Saudi product');
    }

    public function test_a_new_product_of_a_kuwaiti_shop_is_refused_from_an_app_that_does_not_name_its_currency(): void
    {
        $this->theShopWorksIn('KW');
        $products = DB::table('products')->count();

        $answer = $this->postAddThrough('v3', ['unit_price' => '28.13']);

        $this->assertContains(['code' => 'currency', 'message' => self::IN_ANOTHER_CURRENCY], $answer->assertForbidden()->json('errors'));
        $this->assertSame($products, DB::table('products')->count());
    }

    /**
     * The two copies as every door of the app that opens the edit form answers them: the form shows the amounts in the money that is named
     * beside them, and posts that name back.
     */
    public function test_every_answer_an_app_opens_the_edit_form_from_names_the_products_currency(): void
    {
        $this->giveOrdersTheColumnsItsWritersWrite();
        DB::table('products')->update(['current_stock' => 1, 'request_status' => 1]);
        DB::table('reviews')->insert(array_map(
            static fn (int $id): array => ['product_id' => $id, 'customer_id' => 1, 'rating' => 5, 'status' => 1],
            [self::IN_KUWAIT, self::IN_SAUDI_ARABIA],
        ));
        DB::table('restock_products')->insert([['product_id' => self::IN_KUWAIT, 'variant' => 'S'], ['product_id' => self::IN_SAUDI_ARABIA, 'variant' => 'S']]);
        DB::table('order_details')->insert(array_map(
            static fn (int $id): array => ['order_id' => 1, 'product_id' => $id, 'qty' => 1, 'delivery_status' => 'delivered'],
            [self::IN_KUWAIT, self::IN_SAUDI_ARABIA],
        ));

        foreach ([self::IN_KUWAIT => ['KWD', 3], self::IN_SAUDI_ARABIA => [null, null]] as $id => $unit) {
            $answers = [
                'the form' => $this->sellerApi('get', 'products/edit/' . $id)->assertOk()->json(),
                'the older app\'s form' => $this->legacySellerApi('get', 'products/edit/' . $id)->assertOk()->json(),
                'the details' => $this->sellerApi('get', 'products/details/' . $id)->assertOk()->json(),
                'the products that run out' => $this->productIn('products/stock-out-list?limit=10&offset=1', 'products', $id),
                'the most sold' => $this->productIn('products/top-selling-product?limit=10&offset=1', 'products.*.product', $id),
                'the best rated' => $this->productIn('products/most-popular-product?limit=10&offset=1', 'products', $id),
                'the restock requests' => $this->productIn('products/restock-request-list', 'data.*.product', $id, method: 'post'),
            ];

            foreach ($answers as $answer => $product) {
                $this->assertSame($unit, [$product['currency'], $product['currency_decimals']], $answer . ' of product ' . $id);
                $this->assertStoredAmount((float) $this->stored($id)->unit_price, $product['unit_price'], $answer);
            }
        }
    }

    /** @return array<string, mixed> */
    private function productIn(string $uri, string $at, int $id, string $method = 'get'): array
    {
        $listed = collect(data_get($this->sellerApi($method, $uri)->assertOk()->json(), $at))->firstWhere('id', $id);
        $this->assertNotNull($listed, $uri . ' does not list product ' . $id);

        return $listed;
    }

    /** What an app was answered is what it posts back: opened and saved as it stands, no amount moves by a fils. */
    #[DataProvider('eitherSellerApp')]
    public function test_a_kuwaiti_product_an_app_opens_and_saves_as_it_stands_keeps_every_amount(string $form): void
    {
        $size = json_encode([['type' => 'S', 'price' => 2.505, 'sku' => 'SKU-S', 'qty' => 5]]);
        DB::table('products')->where('id', self::IN_KUWAIT)
            ->update(['unit_price' => 7.505, 'discount' => 1.255, 'discount_type' => 'flat', 'shipping_cost' => 0.505, 'variation' => $size]);
        $answered = ($form === 'v3' ? $this->sellerApi(...) : $this->legacySellerApi(...))('get', 'products/edit/' . self::IN_KUWAIT)->assertOk()->json();

        $this->editThrough($form, self::IN_KUWAIT, [
            'unit_price' => (string) $answered['unit_price'], 'discount' => (string) $answered['discount'], 'currency' => $answered['currency'],
            'shipping_cost' => (string) $answered['shipping_cost'],
        ] + $this->oneSize((string) $answered['variation'][0]['price']));

        $after = $this->stored(self::IN_KUWAIT);
        $this->assertStoredAmount(7.505, $after->unit_price, 'the price moved');
        $this->assertStoredAmount(1.255, $after->discount, 'the discount moved');
        $this->assertStoredAmount(0.505, $after->shipping_cost, 'the shipping cost moved');
        $this->assertStoredAmount(2.505, $this->storedVariantPrice(self::IN_KUWAIT), 'the price of the size moved');
    }

    // ---- a discount above the price of a size or a file -------------------------------------------------------------------------------

    /**
     * The form and the door, the product, the parts it is sold in, and the discount that leaves nothing of the cheapest one.
     *
     * @return array<string, array{string, string, int, string, string, string}>
     */
    public static function everyPartADiscountIsJudgedBy(): array
    {
        $cases = [];
        foreach (['v3' => ['size', 'file'], 'v2' => ['size']] as $form => $parts) {
            foreach ($parts as $part) {
                foreach (['add', 'edit'] as $door) {
                    $cases[$form . ', ' . $door . ', a saudi ' . $part] = [$form, $door, self::IN_SAUDI_ARABIA, $part, '37.5', '37.49'];
                    // The older app adds a product to the default storefront, whatever the shop holds.
                    if ($form === 'v3' || $door === 'edit') {
                        $cases[$form . ', ' . $door . ', a kuwaiti ' . $part] = [$form, $door, self::IN_KUWAIT, $part, '2.505', '2.504'];
                    }
                }
            }
        }

        return $cases;
    }

    #[DataProvider('everyPartADiscountIsJudgedBy')]
    public function test_a_fixed_discount_that_leaves_nothing_of_a_size_or_a_file_is_refused(
        string $form,
        string $door,
        int $productId,
        string $part,
        string $tooMuch,
        string $below,
    ): void {
        $ofKuwait = $productId === self::IN_KUWAIT;
        if ($ofKuwait && $door === 'add') {
            $this->theShopWorksIn('KW');
        }
        // An app posts a size in the money it is typed in, and a file as the figure its row holds.
        $priced = $part === 'size' ? $this->oneSize($tooMuch) : $this->oneDigitalFile($ofKuwait ? $tooMuch : '10');
        $fields = ['unit_price' => '100'] + ($ofKuwait ? ['currency' => 'KWD'] : []) + $priced;
        $post = fn (string $discount): TestResponse => $door === 'add'
            ? $this->postAddThrough($form, ['discount' => $discount] + $fields)
            : $this->postEditThrough($form, $productId, ['discount' => $discount] + $fields);
        $before = DB::table('products')->orderBy('id')->get();

        $refused = $post($tooMuch);

        $sentence = $part === 'size'
            ? 'Discount can not be more or equal to the variation price!'
            : 'Discount can not be more or equal to the digital variation price!';
        $this->assertContains(['code' => 'variation_price', 'message' => $sentence], $refused->json('errors') ?? []);
        $this->assertEquals($before, DB::table('products')->orderBy('id')->get(), 'a refused form wrote a product');
        $this->assertSaved(answer: $post($below), by: $form);
    }

    #[DataProvider('eitherSellerApp')]
    public function test_a_percentage_off_a_size_is_judged_by_itself_and_a_size_needs_a_price(string $form): void
    {
        $post = fn (string $discount, string $price): array => $this->postEditThrough($form, self::IN_KUWAIT, [
            'discount' => $discount, 'discount_type' => 'percent',
        ] + $this->oneSize($price))->json('errors') ?? [];

        $this->assertSame([], $post('50', '0.505'));
        $this->assertContains(['code' => 'variation_price', 'message' => 'Discount can not be more or equal to the variation price!'], $post('100', '0.505'));
        $this->assertContains(['code' => 'variation_price', 'message' => 'Variation price are required!'], $post('0', '0'));
    }

    // ---- importing --------------------------------------------------------------------------------------------------------------

    public function test_a_sellers_sheet_is_priced_in_the_market_the_shop_works_in(): void
    {
        $this->theShopWorksIn('KW');

        $imported = $this->importThrough('vendorPanel', ['unit_price' => 3.505, 'discount' => 1.25]);

        $this->assertSame('KW', $imported->storefront_country, 'the sheet landed in another market than the form of the same shop');
        $this->assertStoredAmount(3.505, $imported->unit_price, 'the sheet says 3.505 dinars');
        $this->assertStoredAmount(1.25, $imported->discount, 'the sheet says a discount of 1.25 dinars');
    }

    /** The import screen of a seller has no country to choose, so one that is posted is nobody's choice. */
    public function test_the_sheet_of_a_shop_that_holds_no_market_is_priced_as_it_always_was(): void
    {
        $imported = $this->importThrough('vendorPanel', ['unit_price' => 75, 'discount' => 7.5], fields: ['storefront_country' => 'KW']);

        $this->assertSame('SA', $imported->storefront_country);
        $this->assertStoredAmount(75 / self::RIYALS_TO_THE_BASE, $imported->unit_price, 'the sheet says 75 riyals');
        $this->assertStoredAmount(7.5 / self::RIYALS_TO_THE_BASE, $imported->discount, 'the sheet says a discount of 7.5 riyals');
    }

    public function test_an_operators_sheet_is_priced_in_the_country_it_is_imported_for(): void
    {
        $forKuwait = $this->importThrough('adminPanel', ['unit_price' => 3.505, 'discount' => 1.25], fields: ['storefront_country' => 'KW']);
        $forNobodyInParticular = $this->importThrough('adminPanel', ['unit_price' => 75]);

        $this->assertSame(['KW', 'SA'], [$forKuwait->storefront_country, $forNobodyInParticular->storefront_country]);
        $this->assertStoredAmount(3.505, $forKuwait->unit_price, 'the sheet says 3.505 dinars');
        $this->assertStoredAmount(1.25, $forKuwait->discount, 'the sheet says a discount of 1.25 dinars');
        $this->assertStoredAmount(75 / self::RIYALS_TO_THE_BASE, $forNobodyInParticular->unit_price, 'the sheet says 75 riyals');
    }

    // ---- what a page shows ------------------------------------------------------------------------------------------------------

    /** @return array<string, array{string}> */
    public static function theTwoPanels(): array
    {
        return ['the operator\'s panel' => ['adminPanel'], 'the seller\'s panel' => ['vendorPanel']];
    }

    /** The two copies with the amounts, the variant and the file a form shows: 7.5 dinars here, 20 of the base (75 riyals) there. */
    private function giveBothCopiesSomethingToShow(): void
    {
        foreach ([self::IN_KUWAIT => [1.25, 0.5, 7.505, 2.505], self::IN_SAUDI_ARABIA => [2, 1, 10, 4]] as $id => [$discount, $shipping, $variant, $file]) {
            DB::table('products')->where('id', $id)->update([
                'discount' => $discount, 'shipping_cost' => $shipping, 'temp_shipping_cost' => $shipping, 'is_shipping_cost_updated' => 0,
                'attributes' => json_encode(['1']), 'choice_options' => json_encode([['name' => 'choice_1', 'title' => 'Size', 'options' => ['S']]]),
                'variation' => json_encode([['type' => 'S', 'price' => $variant, 'sku' => 'SKU-S', 'qty' => 5]]),
            ]);
            DB::table('digital_product_variations')->insert(['product_id' => $id, 'variant_key' => 'pdf-Large', 'sku' => 'SKU-PDF', 'price' => $file]);
        }
        foreach (glob(base_path('Modules/AI/database/migrations/*ai_setting*.php')) as $migration) {
            (require $migration)->up();
        }
        Schema::create('attributes', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->nullable();
            $table->timestamps();
        });
        View::getFinder()->prependLocation(base_path('tests/Support/panel-views'));
    }

    private function dropTheTablesOfThePages(): void
    {
        foreach (['attributes', 'ai_settings', 'ai_setting_logs'] as $table) {
            Schema::dropIfExists($table);
        }
    }

    private function boxOn(string $page, string $name): string
    {
        preg_match_all('/<input[^>]*>/s', $page, $boxes);
        $box = collect($boxes[0])->first(fn (string $input): bool => str_contains($input, 'name="' . $name . '"'));
        $this->assertNotNull($box, 'the page has no box called ' . $name);
        preg_match('/value="?([^"\s>]*)/', $box, $value);

        return $value[1] ?? '';
    }

    #[DataProvider('theTwoPanels')]
    public function test_a_form_that_is_opened_and_saved_as_it_stands_leaves_every_amount_where_it_was(string $panel): void
    {
        $this->giveBothCopiesSomethingToShow();

        foreach ([self::IN_KUWAIT => ['7.5', '1.25', '0.5', '7.505'], self::IN_SAUDI_ARABIA => ['75', '7.5', '3.75', '37.5']] as $id => $shown) {
            $before = $this->stored($id);
            $page = $this->{$panel}('get', 'products/update/' . $id)->assertOk()->getContent();
            $boxes = [];
            foreach (['unit_price', 'discount', 'shipping_cost', 'price_S'] as $name) {
                $boxes[$name] = $this->boxOn($page, $name);
            }
            $this->assertSame($shown, array_values($boxes), 'the form of product ' . $id . ' shows its amounts in another market\'s money');

            $asItStands = $this->panelForm($boxes + ['code' => $before->code] + $this->oneSize($boxes['price_S']));
            $answer = $this->{$panel}('post', 'products/update/' . $id, $asItStands);

            $this->assertSaved(answer: $answer, by: $panel);
            $after = $this->stored($id);
            $this->assertStoredAmount((float) $before->unit_price, $after->unit_price, 'the price moved');
            $this->assertStoredAmount((float) $before->discount, $after->discount, 'the discount moved');
            $this->assertStoredAmount((float) $before->shipping_cost, $after->shipping_cost, 'the shipping cost moved');
            $this->assertStoredAmount((float) json_decode($before->variation)[0]->price, $this->storedVariantPrice($id), 'the variant\'s price moved');
        }
    }

    #[DataProvider('theTwoPanels')]
    public function test_the_stock_window_saves_back_the_price_it_showed(string $panel): void
    {
        $this->giveBothCopiesSomethingToShow();
        $save = fn (int $id, string $price) => $this->{$panel}('post', 'products/update-quantity', [
            'product_id' => $id, 'current_stock' => 9, 'type' => ['S'], 'price_S' => $price, 'sku_S' => 'SKU-S', 'qty_S' => 9,
        ])->assertRedirect();
        $shownAndStored = [self::IN_KUWAIT => ['7.505', 7.505, "KD\u{00A0}7.500"], self::IN_SAUDI_ARABIA => ['37.5', 10.0, "SAR\u{00A0}75.00"]];

        foreach ($shownAndStored as $id => [$shown, $stored, $printed]) {
            $window = $this->{$panel}('get', 'products/get-variations', ['id' => $id])->assertOk()->json('view');
            $this->assertStringContainsString($printed, $window);
            $this->assertSame($shown, $this->boxOn($window, 'price_S'));

            $save($id, $shown);

            $this->assertSame(9, (int) $this->stored($id)->current_stock, 'the window saved nothing');
            $this->assertStoredAmount($stored, $this->storedVariantPrice($id), 'changing the stock of a size moved its price');
        }

        $save(self::IN_KUWAIT, '2.5056');
        $this->assertStoredAmount(2.506, $this->storedVariantPrice(self::IN_KUWAIT), 'the window was typed a price finer than one fils');
    }

    #[DataProvider('theTwoPanels')]
    public function test_the_boxes_of_a_variant_are_filled_in_the_products_own_money(string $panel): void
    {
        $this->giveBothCopiesSomethingToShow();

        foreach ([self::IN_KUWAIT => ['7.505', '2.505'], self::IN_SAUDI_ARABIA => ['37.5', '15']] as $id => [$ofTheSize, $ofTheFile]) {
            $sizes = $this->boxesOf($panel, 'sku-combination', $id, $this->oneSize('1'));
            $files = $this->boxesOf($panel, 'digital-variation-combination', $id, $this->oneDigitalFile('1'));

            $this->assertSame($ofTheSize, $this->boxOn($sizes, 'price_S'));
            $this->assertSame($ofTheFile, $this->boxOn($files, 'digital_product_price[pdf_large]'));
        }
    }

    /** @return array<string, array{string, string}> */
    public static function everySellersPageOfOneProduct(): array
    {
        return ['the product\'s page' => ['products/view/'], 'its barcode sheet' => ['products/barcode/']];
    }

    #[DataProvider('everySellersPageOfOneProduct')]
    public function test_a_page_of_one_product_prints_that_products_own_money(string $page): void
    {
        $this->giveBothCopiesSomethingToShow();

        $ofKuwait = $this->vendorPanel('get', $page . self::IN_KUWAIT)->assertOk()->getContent();
        $ofSaudiArabia = $this->vendorPanel('get', $page . self::IN_SAUDI_ARABIA)->assertOk()->getContent();

        $this->assertStringContainsString("KD\u{00A0}7.500", $ofKuwait);
        $this->assertStringNotContainsString('SAR', $ofKuwait);
        $this->assertStringContainsString("SAR\u{00A0}75.00", $ofSaudiArabia);
        $this->assertPrintsNoMoneyIn('KD', $ofSaudiArabia);
    }

    /** @return array<string, array{string, string, array<string, mixed>}> */
    public static function everyListOverSeveralMarkets(): array
    {
        return [
            'the seller\'s products' => ['vendorPanel', 'products/list/all', []],
            'the seller\'s low stock' => ['vendorPanel', 'products/stock-limit-list', []],
            'the seller\'s gallery' => ['vendorPanel', 'products/product-gallery', []],
            'the seller\'s restock requests' => ['vendorPanel', 'products/request-restock-list', []],
            'the seller\'s product report' => ['vendorPanel', 'report/all-product', []],
            'the operator\'s low stock' => ['adminPanel', 'products/stock-limit-list/vendor', []],
            'the operator\'s gallery' => ['adminPanel', 'products/product-gallery', []],
            'the operator\'s page of one shop' => ['adminPanel', 'vendors/view/' . self::SELLER . '/product', []],
            'the products picked for a deal' => [
                'adminPanel', 'products/multiple-product-details', ['productIds' => [self::IN_KUWAIT, self::IN_SAUDI_ARABIA]],
            ],
            'the products found for a deal' => ['adminPanel', 'products/search-all-product', ['searchValue' => 'Product']],
        ];
    }

    #[DataProvider('everyListOverSeveralMarkets')]
    public function test_a_list_over_several_markets_prints_each_price_in_its_products_own_money(string $panel, string $list, array $query): void
    {
        $this->giveBothCopiesSomethingToShow();
        foreach ([self::IN_KUWAIT, self::IN_SAUDI_ARABIA] as $id) {
            $request = DB::table('restock_products')->insertGetId(['product_id' => $id, 'variant' => 'S']);
            DB::table('restock_product_customers')->insert(['restock_product_id' => $request, 'customer_id' => 1, 'variant' => 'S']);
        }

        $answer = $this->{$panel}('get', $list, $query)->assertOk();
        $page = (string) ($answer->baseResponse instanceof JsonResponse ? implode(' ', array_filter($answer->json(), 'is_string')) : $answer->getContent());

        $this->assertStringContainsString("KD\u{00A0}7.500", $page, 'the Kuwaiti copy is not priced in dinars');
        $this->assertStringContainsString("SAR\u{00A0}75.00", $page, 'the Saudi copy is not priced as it was');
        $this->assertStringNotContainsString("SAR\u{00A0}28.1", $page, '7.5 dinars are printed as riyals at the platform\'s rate');
    }

    public function test_the_shipping_costs_a_seller_asks_for_are_printed_in_each_products_own_money(): void
    {
        $this->giveBothCopiesSomethingToShow();

        $page = $this->adminPanel('get', 'products/updated-product-list/vendor')->assertOk()->getContent();

        $this->assertStringContainsString("KD\u{00A0}0.500", $page);
        $this->assertStringContainsString("SAR\u{00A0}3.75", $page);
    }

    public function test_a_copy_from_the_gallery_carries_its_sources_figures_only_into_the_same_market(): void
    {
        $this->giveBothCopiesSomethingToShow();
        $copyOf = function (int $source): array {
            $page = $this->vendorPanel('get', 'products/update/' . $source, ['product-gallery' => 1])->assertOk()->getContent();

            return [$this->unitOfTheBoxesOn($page), $this->boxOn($page, 'unit_price'), $this->boxOn($page, 'price_S')];
        };

        // A shop that holds no market adds in the default storefront, so what is copied there is a Saudi product's figures and nobody else's.
        $this->assertSame(['SAR', '75', '37.5'], $copyOf(self::IN_SAUDI_ARABIA));
        $this->assertSame(['SAR', '0', '0'], $copyOf(self::IN_KUWAIT), 'dinars were carried into a riyal product');

        $this->theShopWorksIn('KW');
        $this->assertSame(['KD', '7.5', '7.505'], $copyOf(self::IN_KUWAIT));
    }

    /** The variant boxes of a copy are asked for by the page, at the addresses it carries: a source of another market prices none of them. */
    #[DataProvider('theTwoPanels')]
    public function test_the_variant_boxes_of_a_copy_carry_no_price_of_another_market(string $panel): void
    {
        $this->giveBothCopiesSomethingToShow();
        $page = $this->{$panel}('get', 'products/update/' . self::IN_KUWAIT, ['product-gallery' => 1])->assertOk()->getContent();
        $variants = [
            'sku-combination' => ['price_S', $this->oneSize('1')],
            'digital-variation-combination' => ['digital_product_price[pdf_large]', $this->oneDigitalFile('1')],
        ];

        foreach ($variants as $address => [$box, $options]) {
            $this->assertSame(1, preg_match('~products/' . $address . '(\?[^"]*)?"~', $page, $asked), 'the page names no address for ' . $address);
            $boxes = $this->boxesOf($panel, $address . ($asked[1] ?? ''), self::IN_KUWAIT, $options);

            $this->assertSame('0', $this->boxOn($boxes, $box), $address . ' carried a price in dinars into a product of another market');
        }
    }

    // ---- every door ---------------------------------------------------------------------------------------------------------------

    /** A product route the rule does not reach is a door that converts a price at the platform's rate again, so the routes are counted here. */
    public function test_every_route_a_seller_prices_a_product_on_works_in_that_products_money(): void
    {
        $priced = collect(Route::getRoutes()->getRoutes())->filter(fn (RoutingRoute $route): bool => str_starts_with($route->uri(), 'vendor/products/')
            || in_array($route->uri(), ['api/v3/seller/products/add', 'api/v3/seller/products/update/{id}', 'api/v2/seller/products/update/{id}'], true));

        $this->assertGreaterThanOrEqual(33, $priced->count(), 'the seller\'s product routes were not found');
        foreach ($priced as $route) {
            $this->assertContains('money.market:seller-product', $route->gatherMiddleware(), implode('|', $route->methods()) . ' ' . $route->uri());
        }
    }

    /**
     * The boxes a page asks for, for the variants it is about to show.
     *
     * @param array<string, mixed> $options
     */
    private function boxesOf(string $panel, string $address, int $productId, array $options): string
    {
        return $this->{$panel}('post', 'products/' . $address, $this->panelForm(['product_id' => $productId] + $options))->assertOk()->json('view');
    }

    /** The currency a product form names beside its boxes. */
    private function unitOfTheBoxesOn(string $page): string
    {
        $this->assertSame(1, preg_match('~id="system-currency-code" data-value="([^"]*)"~', $page, $named), 'the form names no currency');

        return $named[1];
    }

    private function digitalPrice(int $productId): mixed
    {
        return DB::table('digital_product_variations')->where('product_id', $productId)->value('price');
    }
}
