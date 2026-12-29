<?php

namespace Tests\Feature\Storefront;

use App\Models\Product;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\FindsNoMoneyOfAnotherMarket;
use Tests\Support\SellsOneProductInTwoMarkets;
use Tests\TestCase;

/**
 * b:363 -- a fixed-amount deal or clearance discount states its unit per country.
 *
 * A fixed discount is typed, judged, stored and printed in the money of the product it is taken off, on the three screens that write one: the
 * operator's, the seller's and the seller app's. One screen posts the products of several markets at once, so every case here has a Kuwaiti
 * product beside a Saudi one. A flash deal has no amount of its own: what it takes off is its product's discount, in its product's money.
 */
class AFixedDealOrClearanceDiscountStatesItsUnitPerCountryTest extends TestCase
{
    use FindsNoMoneyOfAnotherMarket;
    use SellsOneProductInTwoMarkets;

    /** One product in each of the six markets, and the unit its amounts have to be in. */
    private const MORE_THAN_THE_PRICE = 'Discount_amount_can_not_be_greater_than_unit_price';
    private const MORE_THAN_THE_CHEAPEST_KIND = 'Discount_amount_can_not_be_greater_than_any_variation_product_unit_price';

    private const THE_SIX_MARKETS = [
        'SA' => ['id' => self::IN_SAUDI_ARABIA, 'symbol' => 'SAR', 'currency' => null, 'decimals' => null],
        'KW' => ['id' => self::IN_KUWAIT, 'symbol' => 'KD', 'currency' => 'KWD', 'decimals' => 3],
        'AE' => ['id' => 9103, 'symbol' => 'AED', 'currency' => 'AED', 'decimals' => 2],
        'QA' => ['id' => 9104, 'symbol' => 'QR', 'currency' => 'QAR', 'decimals' => 2],
        'BH' => ['id' => 9105, 'symbol' => 'BD', 'currency' => 'BHD', 'decimals' => 3],
        'OM' => ['id' => 9106, 'symbol' => 'RO', 'currency' => 'OMR', 'decimals' => 3],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->sellOneProductInTwoMarkets();
        $this->giveTheListsWhatTheyRead();
    }

    protected function tearDown(): void
    {
        foreach (['flash_deal_products', 'flash_deals', 'seo_meta_info', 'admins'] as $table) {
            Schema::dropIfExists($table);
        }
        $this->dropTheTwoMarkets();

        parent::tearDown();
    }

    /** @return array<string, array{string}> */
    public static function everyScreenThatWritesADiscount(): array
    {
        return ['the operator\'s screen' => ['operator'], 'the seller\'s screen' => ['seller'], 'the seller app' => ['app']];
    }

    /** @return array<string, array{string, bool}> */
    public static function everyWriteOfADiscount(): array
    {
        return collect(self::everyScreenThatWritesADiscount())->flatMap(static fn (array $screen, string $name): array => [
            $name . ', added' => [$screen[0], false], $name . ', typed again' => [$screen[0], true],
        ])->all();
    }

    // ---- typed and stored -------------------------------------------------------------------------------------------------------------

    #[DataProvider('everyWriteOfADiscount')]
    public function test_a_fixed_discount_is_stored_in_the_money_of_the_product_it_is_taken_off(string $screen, bool $typedAgain): void
    {
        $this->openTheSale($screen);

        $this->type($screen, [self::IN_KUWAIT => '1.2346', self::IN_SAUDI_ARABIA => '3.75'], typedAgain: $typedAgain);

        $this->assertStoredAmount(1.235, $this->discountOf(self::IN_KUWAIT), $screen . ' was typed 1.2346 dinars, which is 1.235');
        $this->assertStoredAmount(1, $this->discountOf(self::IN_SAUDI_ARABIA), $screen . ' was typed 3.75 riyals, one of the platform\'s base');
        $this->assertSame(['flat', 'flat'], DB::table('stock_clearance_products')->pluck('discount_type')->all());
    }

    #[DataProvider('everyWriteOfADiscount')]
    public function test_a_percentage_is_the_same_figure_in_every_market(string $screen, bool $typedAgain): void
    {
        $this->openTheSale($screen);

        $this->type($screen, [self::IN_KUWAIT => '12.5', self::IN_SAUDI_ARABIA => '12.5'], type: 'percentage', typedAgain: $typedAgain);

        $this->assertStoredAmount(12.5, $this->discountOf(self::IN_KUWAIT), $screen . ' was typed 12.5 percent off a Kuwaiti product');
        $this->assertStoredAmount(12.5, $this->discountOf(self::IN_SAUDI_ARABIA), $screen . ' was typed 12.5 percent off a Saudi product');
    }

    #[DataProvider('everyWriteOfADiscount')]
    public function test_with_the_markets_money_switched_off_a_fixed_discount_is_in_the_platforms_money(string $screen, bool $typedAgain): void
    {
        config(['gcc.storefronts.currency.enabled' => false]);
        $this->openTheSale($screen);

        $this->type($screen, [self::IN_KUWAIT => '3.75'], typedAgain: $typedAgain);

        $this->assertStoredAmount(1, $this->discountOf(self::IN_KUWAIT), $screen . ' has no market money to use');
    }

    // ---- judged -----------------------------------------------------------------------------------------------------------------------

    /**
     * The Kuwaiti product costs 7.5 dinars and its cheapest variant 3; the Saudi one 75 riyals and 11.25. Each figure is one smallest unit
     * above the price it is taken off, and read at the platform's rate each of the dinar amounts is well below it.
     *
     * @return array<string, array{string, bool, bool, int, string}>
     */
    public static function everyDiscountAboveThePrice(): array
    {
        return collect(self::everyWriteOfADiscount())->flatMap(static fn (array $write, string $name): array => [
            $name . ', a Kuwaiti product' => [...$write, false, self::IN_KUWAIT, '7.501'],
            $name . ', the variant of a Kuwaiti product' => [...$write, true, self::IN_KUWAIT, '3.001'],
            $name . ', a Saudi product' => [...$write, false, self::IN_SAUDI_ARABIA, '75.01'],
            $name . ', the variant of a Saudi product' => [...$write, true, self::IN_SAUDI_ARABIA, '11.26'],
        ])->all();
    }

    #[DataProvider('everyDiscountAboveThePrice')]
    public function test_a_discount_above_the_price_is_refused_and_nothing_is_written(
        string $screen,
        bool $typedAgain,
        bool $byVariant,
        int $productId,
        string $amount,
    ): void {
        $this->giveEachProductACheaperVariant(when: $byVariant);
        $this->openTheSale($screen);
        if ($typedAgain) {
            $this->putOnSale($screen, [$productId => 1]);
        }

        $answer = $this->postDiscounts($screen, [$productId => $amount], type: 'flat', typedAgain: $typedAgain);

        $this->assertSame(translate($byVariant ? self::MORE_THAN_THE_CHEAPEST_KIND : self::MORE_THAN_THE_PRICE), $answer->json('message'), $screen . ' took ' . $amount . ' off a price below it');
        $this->assertSame($typedAgain ? [1.0] : [], DB::table('stock_clearance_products')->pluck('discount_amount')->map(floatval(...))->all());
    }

    /** The largest discount a price can carry is the price itself, in each market's own money: the judge compares the figure that is stored. */
    #[DataProvider('everyWriteOfADiscount')]
    public function test_a_discount_up_to_the_cheapest_variant_is_taken_in_both_markets(string $screen, bool $typedAgain): void
    {
        $this->giveEachProductACheaperVariant(when: true);
        $this->openTheSale($screen);

        $this->type($screen, [self::IN_KUWAIT => '3', self::IN_SAUDI_ARABIA => '11.25'], typedAgain: $typedAgain);

        $this->assertStoredAmount(3, $this->discountOf(self::IN_KUWAIT), $screen . ' was typed 3 dinars');
        $this->assertStoredAmount(3, $this->discountOf(self::IN_SAUDI_ARABIA), $screen . ' was typed 11.25 riyals');
    }

    /** A digital product is sold by the file, each at a price of its own, and the sale takes its discount off that. */
    #[DataProvider('everyWriteOfADiscount')]
    public function test_the_discount_of_a_digital_product_is_judged_by_its_cheapest_file(string $screen, bool $typedAgain): void
    {
        $this->sellEachProductByTheFile(cheapest: 2);
        $this->openTheSale($screen);

        foreach ([self::IN_KUWAIT => ['2.001', '2'], self::IN_SAUDI_ARABIA => ['7.51', '7.5']] as $productId => [$above, $upTo]) {
            if ($typedAgain) {
                $this->putOnSale($screen, [$productId => 1]);
            }

            $refused = $this->postDiscounts($screen, [$productId => $above], type: 'flat', typedAgain: $typedAgain);
            $this->assertSame(translate(self::MORE_THAN_THE_CHEAPEST_KIND), $refused->json('message'), $screen . ' took ' . $above . ' off a file of ' . $upTo);
            $this->assertSame($typedAgain ? 1.0 : 0.0, (float) $this->discountOf($productId));

            $this->assertSaved($this->postDiscounts($screen, [$productId => $upTo], type: 'flat', typedAgain: $typedAgain), by: $screen);
            $this->assertStoredAmount(2, $this->discountOf($productId), $screen . ' was typed ' . $upTo);
        }
    }

    #[DataProvider('everyScreenThatWritesADiscount')]
    public function test_the_discount_of_a_digital_product_with_no_files_of_its_own_is_judged_by_its_price(string $screen): void
    {
        DB::table('products')->update(['product_type' => 'digital']);
        $this->openTheSale($screen);

        $refused = $this->postDiscounts($screen, [self::IN_KUWAIT => '7.501'], type: 'flat', typedAgain: false);
        $this->assertSame(translate(self::MORE_THAN_THE_PRICE), $refused->json('message'));

        $this->type($screen, [self::IN_KUWAIT => '7.5']);
        $this->assertStoredAmount(7.5, $this->discountOf(self::IN_KUWAIT), $screen . ' was typed 7.5 dinars');
    }

    // ---- the money the app says it sends ----------------------------------------------------------------------------------------------

    /** @return array<string, array{bool}> */
    public static function eitherWriteOfTheApp(): array
    {
        return ['added' => [false], 'typed again' => [true]];
    }

    /** A build that names no currency writes a dinar at the platform's rate, so what it sends is not an amount of a Kuwaiti product. */
    #[DataProvider('eitherWriteOfTheApp')]
    public function test_a_fixed_discount_the_app_sends_in_another_currency_than_its_products_is_refused(bool $typedAgain): void
    {
        $this->openTheSale('app');
        if ($typedAgain) {
            $this->putOnSale('app', [self::IN_KUWAIT => 1, self::IN_SAUDI_ARABIA => 1]);
        }
        $stored = fn (): array => DB::table('stock_clearance_products')->orderBy('id')->pluck('discount_amount')->map(floatval(...))->all();
        $before = $stored();

        // The app adds several products in one post: one amount in another currency refuses them all.
        $first = $typedAgain ? [] : [self::IN_SAUDI_ARABIA => '1.5'];
        $refused = [[$first + [self::IN_KUWAIT => '1.5'], ''], [[self::IN_KUWAIT => '1.5'], 'SAR'], [[self::IN_SAUDI_ARABIA => '1.5'], 'KWD']];
        foreach ($refused as [$typed, $currency]) {
            $answer = $this->postDiscounts('app', $typed, type: 'flat', typedAgain: $typedAgain, currency: $currency);

            $this->assertSame(['currency'], array_column($answer->assertForbidden()->json('errors'), 'code'));
            $this->assertStringStartsWith('This product is priced in the currency of its own country', $answer->json('errors.0.message'));
            $this->assertSame($before, $stored());
        }

        // A percentage is in no currency, and the platform's products are taken from a build that names none.
        $this->assertSaved($this->postDiscounts('app', [self::IN_KUWAIT => '12.5'], type: 'percentage', typedAgain: $typedAgain, currency: ''), by: 'the app');
        $this->assertSaved($this->postDiscounts('app', [self::IN_SAUDI_ARABIA => '3.75'], type: 'flat', typedAgain: $typedAgain, currency: ''), by: 'the app');
        $this->assertStoredAmount(12.5, $this->discountOf(self::IN_KUWAIT), 'the app was typed 12.5 percent');
        $this->assertStoredAmount(1, $this->discountOf(self::IN_SAUDI_ARABIA), 'the app was typed 3.75 riyals');
    }

    // ---- printed ----------------------------------------------------------------------------------------------------------------------

    /** @return array<string, array{string}> */
    public static function theTwoPanels(): array
    {
        return ['the operator\'s panel' => ['operator'], 'the seller\'s panel' => ['seller']];
    }

    #[DataProvider('theTwoPanels')]
    public function test_each_product_that_is_added_has_its_own_unit_beside_its_box(string $screen): void
    {
        $this->openTheSale($screen);

        $bothProducts = ['productIds' => [self::IN_KUWAIT, self::IN_SAUDI_ARABIA]];
        $boxes = $this->panel($screen, 'get', 'multiple-product-details', $bothProducts)->assertOk()->json('result');

        foreach ([self::IN_KUWAIT => ['KD', "KD\u{00A0}7.500"], self::IN_SAUDI_ARABIA => ['SAR', "SAR\u{00A0}75.00"]] as $productId => [$unit, $price]) {
            $this->assertMatchesRegularExpression('~>' . $price . '<.*name="discount_type\[' . $productId . '\]"~s', $boxes);
            $this->assertSame(1, preg_match('~name="discount_type\[' . $productId . '\]".*?<option value="flat">(.*?)</option>~s', $boxes, $flat));
            $this->assertSame($unit, $flat[1], 'the box of product ' . $productId . ' names another market\'s unit');
        }
    }

    #[DataProvider('theTwoPanels')]
    public function test_the_products_found_for_the_sale_are_priced_in_their_own_money(string $screen): void
    {
        $this->openTheSale($screen);
        DB::table('products')->where('id', self::IN_KUWAIT)->update(['discount' => 0.5]);

        $found = $this->panel($screen, 'get', 'search', ['searchValue' => 'Product'])->assertOk()->json('result');

        foreach (["KD\u{00A0}7.000", "KD\u{00A0}7.500", "SAR\u{00A0}75.00"] as $price) {
            $this->assertStringContainsString($price, $found);
        }
    }

    /** @return array<string, array{string, string}> the operator reads a shop's own clearance list on the page of that shop */
    public static function everyListOfTheSale(): array
    {
        return [
            'the operator\'s list' => ['operator', ''],
            'the seller\'s list' => ['seller', ''],
            'the operator\'s page of one shop' => ['seller', 'vendors/view/' . self::SELLER . '/clearance_sale'],
        ];
    }

    #[DataProvider('everyListOfTheSale')]
    public function test_the_list_of_the_sale_prints_each_row_in_its_products_own_money(string $screen, string $pageOfOneShop): void
    {
        $this->openTheSale($screen);
        $this->putOnSale($screen, [self::IN_KUWAIT => 0.5, self::IN_SAUDI_ARABIA => 1]);

        $page = $this->listOf($screen, $pageOfOneShop);
        $ofKuwait = $this->rowOf($page, self::IN_KUWAIT);
        $ofSaudiArabia = $this->rowOf($page, self::IN_SAUDI_ARABIA);

        $this->assertEqualsCanonicalizing([7.5, 0.5, 7.0], $this->figuresIn($ofKuwait, 'KD'));
        $this->assertEqualsCanonicalizing([75.0, 3.75, 71.25], $this->figuresIn($ofSaudiArabia, 'SAR'));
        $this->assertStringContainsString("KD\u{00A0}7.500", $ofKuwait, 'dinars are not written to the fils');
        $this->assertStringNotContainsString('SAR', $ofKuwait);
        $this->assertPrintsNoMoneyIn('KD', $ofSaudiArabia);
        $this->assertStringNotContainsString('(SAR)', $page, 'one unit was named for a column that has two');
        $this->assertStringNotContainsString('(KD)', $page, 'one unit was named for a column that has two');
    }

    /** The head of a column over products of one market names their unit, or leaves it to each amount, and never names another market's. */
    #[DataProvider('everyListOfTheSale')]
    public function test_the_head_of_a_column_names_no_unit_but_the_one_its_rows_share(string $screen, string $pageOfOneShop): void
    {
        $this->openTheSale($screen);
        $this->putOnSale($screen, [self::IN_KUWAIT => 0.5]);

        $page = $this->listOf($screen, $pageOfOneShop);
        $this->assertEqualsCanonicalizing([7.5, 0.5, 7.0], $this->figuresIn($this->rowOf($page, self::IN_KUWAIT), 'KD'));
        $this->assertStringNotContainsString('(SAR)', $page);

        $this->assertStringNotContainsString('Product ' . self::IN_KUWAIT, $this->listOf($screen, $pageOfOneShop, ['searchValue' => 'no such product']));
    }

    /** The one window a list has takes the figure and the unit of the product it is opened for, off that product's button. */
    #[DataProvider('theTwoPanels')]
    public function test_the_window_that_changes_a_discount_opens_in_its_products_own_money(string $screen): void
    {
        $this->openTheSale($screen);
        $this->putOnSale($screen, [self::IN_KUWAIT => 0.5, self::IN_SAUDI_ARABIA => 1]);

        $page = $this->listOf($screen);

        $opensWith = [self::IN_KUWAIT => ['0.5', 'KD', "KD\u{00A0}7.500"], self::IN_SAUDI_ARABIA => ['3.75', 'SAR', "SAR\u{00A0}75.00"]];
        foreach ($opensWith as $productId => [$amount, $unit, $price]) {
            $row = $this->rowOf($page, $productId);
            $this->assertStringContainsString('data-discount-amount="' . $amount . '"', $row);
            $this->assertStringContainsString('data-currency-symbol="' . $unit . '"', $row);
            $this->assertStringContainsString('data-unit-price="' . $price . '"', $row);
        }
        $panel = $screen === 'operator' ? 'admin' : 'vendor';
        foreach (['public', 'resources'] as $copy) {
            $script = file_get_contents(base_path($copy . '/assets/backend/' . $panel . '/js/promotion/offers-and-deals.js'));
            $this->assertStringContainsString('let currencySymbol = $(this).data("currency-symbol")', $script);
            $this->assertStringContainsString('$("#dynamic-currency-symbol").val(currencySymbol);', $script);
            $this->assertStringContainsString('option[value="flat"]\').text(currencySymbol);', $script);
        }
    }

    public function test_every_one_of_the_six_markets_has_its_own_unit_on_the_screens_and_in_the_app(): void
    {
        $this->sellOneProductInEveryMarket();
        $this->openTheSale('seller');

        $this->type('seller', array_fill_keys(array_column(self::THE_SIX_MARKETS, 'id'), '1.2346'));
        $page = $this->listOf('seller') . $this->listOf('seller', query: ['page' => 2]);
        $answeredToTheApp = $this->discountsAnsweredToTheApp();

        foreach (self::THE_SIX_MARKETS as $market => ['id' => $id, 'symbol' => $symbol, 'currency' => $currency, 'decimals' => $decimals]) {
            $stored = $currency === null ? 1.2346 / self::RIYALS_TO_THE_BASE : round(1.2346, $decimals);
            $printed = $currency === null ? 1.23 : $stored;
            $row = $answeredToTheApp[$id];

            $this->assertStoredAmount($stored, $this->discountOf($id), 'a discount of 1.2346 was typed for ' . $market);
            $this->assertContains($printed, $this->figuresIn($this->rowOf($page, $id), $symbol), 'the discount for ' . $market . ' is not in ' . $symbol);
            $this->assertSame([$currency, $decimals], [$row['currency'], $row['currency_decimals']], $market);
            $this->assertStoredAmount($stored, $row['discount_amount'], 'the app is answered the amount that is stored for ' . $market);
        }
    }

    public function test_the_app_is_told_the_currency_beside_the_amount_and_keeps_every_key_it_reads(): void
    {
        $this->openTheSale('app');
        $this->putOnSale('app', [self::IN_KUWAIT => 0.5, self::IN_SAUDI_ARABIA => 1]);

        $answer = $this->sellerApi('get', 'clearance-sale/product-list?limit=10&offset=1')->assertOk()->json();
        $keysOfARow = [
            'id', 'added_by', 'product_id', 'setup_id', 'user_id', 'shop_id', 'is_active', 'discount_type', 'discount_amount', 'created_at', 'updated_at',
            'product',
        ];

        $this->assertSame(['total_size', 'limit', 'offset', 'products'], array_keys($answer));
        foreach ($answer['products'] as $row) {
            $this->assertSame([], array_diff($keysOfARow, array_keys($row)));
        }
        $rows = $this->discountsAnsweredToTheApp();
        $this->assertSame([7.5, 'KWD', 3], $this->amountAndUnit($rows[self::IN_KUWAIT]['product'], amount: 'unit_price'));
        $this->assertSame([20, null, null], $this->amountAndUnit($rows[self::IN_SAUDI_ARABIA]['product'], amount: 'unit_price'));
        $this->assertSame([0.5, 'KWD', 3], $this->amountAndUnit($rows[self::IN_KUWAIT], amount: 'discount_amount'));
        // The platform prices this one, so its amount is the platform's base and the app shows it by its own configuration, as it always has.
        $this->assertSame([1, null, null], $this->amountAndUnit($rows[self::IN_SAUDI_ARABIA], amount: 'discount_amount'));
    }

    public function test_the_products_the_app_adds_to_the_sale_name_their_currency(): void
    {
        $this->openTheSale('app');

        $answer = $this->sellerApi('get', 'products/' . self::SELLER . '/all-products?limit=10&offset=1&offer_type=clearance_sale&search=Product');
        $products = collect($answer->assertOk()->json('products'))->keyBy('id');

        $this->assertSame([7.5, 'KWD', 3], $this->amountAndUnit($products[self::IN_KUWAIT], amount: 'unit_price'));
        $this->assertSame([20, null, null], $this->amountAndUnit($products[self::IN_SAUDI_ARABIA], amount: 'unit_price'));
    }

    // ---- charged ----------------------------------------------------------------------------------------------------------------------

    #[DataProvider('everyScreenThatWritesADiscount')]
    public function test_a_customer_is_shown_and_charged_the_discount_that_was_typed(string $screen): void
    {
        $this->openTheSale($screen);
        $this->type($screen, [self::IN_KUWAIT => '0.505', self::IN_SAUDI_ARABIA => '3.75']);

        $this->assertSame(['KD0.505', 'KD6.995'], $this->discountAndPriceShownIn('KW', self::IN_KUWAIT), $screen . ' typed it for Kuwait');
        $this->assertSame(['SAR3.75', 'SAR71.25'], $this->discountAndPriceShownIn('SA', self::IN_SAUDI_ARABIA), $screen . ' typed it for Saudi Arabia');
    }

    // ---- a deal -----------------------------------------------------------------------------------------------------------------------

    public function test_a_flash_deal_has_no_amount_of_its_own_and_its_products_are_priced_in_their_own_money(): void
    {
        $this->createTheDealTables();
        DB::table('products')->where('id', self::IN_KUWAIT)->update(['discount' => 0.5]);
        DB::table('products')->where('id', self::IN_SAUDI_ARABIA)->update(['discount' => 1]);

        $this->assertSaved($this->adminPanel('post', 'deal/add-product/1', ['product_id' => [self::IN_KUWAIT, self::IN_SAUDI_ARABIA]]), by: 'the deal');
        $page = $this->adminPanel('get', 'deal/add-product/1')->assertOk()->getContent();

        $this->assertStringContainsString("KD\u{00A0}7.500", $this->rowOf($page, self::IN_KUWAIT));
        $this->assertStringNotContainsString('SAR', $this->rowOf($page, self::IN_KUWAIT));
        $this->assertStringContainsString("SAR\u{00A0}75.00", $this->rowOf($page, self::IN_SAUDI_ARABIA));
        $amountsOfTheDeal = DB::table('flash_deal_products')->pluck('discount')->map(floatval(...))->all();
        $this->assertSame([0.0, 0.0], $amountsOfTheDeal, 'a deal has an amount of its own, and nothing says its unit');
        $this->assertSame(['KD0.500', 'KD7.000'], $this->discountAndPriceShownIn('KW', self::IN_KUWAIT));
        $this->assertSame(['SAR3.75', 'SAR71.25'], $this->discountAndPriceShownIn('SA', self::IN_SAUDI_ARABIA));
    }

    // ---- the doors --------------------------------------------------------------------------------------------------------------------

    /** Opens the sale of the shop whose screen this is. On the operator's screen both products are the house's own. */
    private function openTheSale(string $screen): void
    {
        $ofTheHouse = $screen === 'operator';
        if ($ofTheHouse) {
            DB::table('products')->update(['added_by' => 'admin', 'user_id' => 1]);
        }

        DB::table('stock_clearance_setups')->insert([
            'id' => 1, 'setup_by' => $ofTheHouse ? 'admin' : 'vendor', 'user_id' => $ofTheHouse ? null : self::SELLER, 'shop_id' => $ofTheHouse ? 0 : 1,
            'is_active' => 1, 'discount_type' => 'product_wise', 'offer_active_time' => 'always',
            'duration_start_date' => now()->subDay(), 'duration_end_date' => now()->addDay(),
        ]);
    }

    /** @param array<int, string> $discounts by product */
    private function type(string $screen, array $discounts, string $type = 'flat', bool $typedAgain = false): void
    {
        if ($typedAgain) {
            $this->putOnSale($screen, array_map(static fn (): int => 2, $discounts));
        }

        $this->assertSaved($this->postDiscounts($screen, $discounts, $type, $typedAgain), by: $screen);
    }

    /**
     * Posts one screen of discounts: the screen that adds products posts them all at once, the window that changes a discount posts one.
     *
     * @param array<int, string> $discounts by product
     * @param string|null $currency what the app names, or null for the currency it was told of each product
     */
    private function postDiscounts(string $screen, array $discounts, string $type, bool $typedAgain, ?string $currency = null): TestResponse
    {
        if (!$typedAgain && $screen === 'app') {
            return $this->sellerApi('post', 'clearance-sale/product-add', ['products' => collect($discounts)->map(
                fn (string $amount, int $productId): array => [
                    'id' => $productId, 'discount_amount' => $amount, 'discount_type' => $type,
                ] + ($currency === null ? $this->theCurrencyAnAppNames($productId) : ['currency' => $currency]),
            )->values()->all()]);
        }

        if (!$typedAgain) {
            return $this->panel($screen, 'post', 'add-clearance-product', [
                'productIds' => array_keys($discounts),
                'discount_amount' => $discounts,
                'discount_type' => array_map(static fn (): string => $type, $discounts),
            ]);
        }

        foreach ($discounts as $productId => $amount) {
            $rowId = DB::table('stock_clearance_products')->where('product_id', $productId)->value('id');
            $fields = ['id' => $rowId, 'product_id' => $productId, 'discount_amount' => $amount, 'discount_type' => $type];
            $answer = $screen === 'app'
                ? $this->sellerApi('post', 'clearance-sale/product-discount-update', $fields + (
                    $currency === null ? $this->theCurrencyAnAppNames($productId) : ['currency' => $currency]
                ))
                : $this->panel($screen, 'post', 'update-discount', $fields);
        }

        return $answer;
    }

    private function panel(string $screen, string $method, string $action = '', array $fields = []): TestResponse
    {
        return $screen === 'operator'
            ? $this->adminPanel($method, rtrim('deal/clearance-sale/' . $action, '/'), $fields)
            : $this->vendorPanel($method, rtrim('clearance-sale/' . $action, '/'), $fields);
    }

    /** @param array<string, mixed> $query */
    private function listOf(string $screen, string $pageOfOneShop = '', array $query = []): string
    {
        $answer = $pageOfOneShop === '' ? $this->panel($screen, 'get', fields: $query) : $this->adminPanel('get', $pageOfOneShop, $query);

        return (string) $answer->assertOk()->getContent();
    }

    // ---- the rows ---------------------------------------------------------------------------------------------------------------------

    /** @param array<int, float|int> $discounts stored, by product */
    private function putOnSale(string $screen, array $discounts): void
    {
        foreach ($discounts as $productId => $stored) {
            DB::table('stock_clearance_products')->insert([
                'added_by' => $screen === 'operator' ? 'admin' : 'vendor', 'user_id' => $screen === 'operator' ? null : self::SELLER,
                'shop_id' => $screen === 'operator' ? 0 : 1, 'setup_id' => 1, 'product_id' => $productId, 'is_active' => 1,
                'discount_type' => 'flat', 'discount_amount' => $stored,
            ]);
        }
    }

    private function giveEachProductACheaperVariant(bool $when): void
    {
        DB::table('products')->update(['variation' => json_encode($when ? [
            ['type' => 'L', 'price' => 7, 'sku' => 'L', 'qty' => 2], ['type' => 'S', 'price' => 3, 'sku' => 'S', 'qty' => 3],
        ] : [])]);
    }

    private function sellEachProductByTheFile(int $cheapest): void
    {
        DB::table('products')->update(['product_type' => 'digital', 'digital_product_type' => 'ready_after_sell']);
        foreach ([self::IN_KUWAIT, self::IN_SAUDI_ARABIA] as $productId) {
            DB::table('digital_product_variations')->insert([
                ['product_id' => $productId, 'variant_key' => 'pdf-Large', 'sku' => 'PDF-L', 'price' => 6],
                ['product_id' => $productId, 'variant_key' => 'pdf-Small', 'sku' => 'PDF-S', 'price' => $cheapest],
            ]);
        }
    }

    private function sellOneProductInEveryMarket(): void
    {
        foreach (array_diff_key(self::THE_SIX_MARKETS, ['SA' => true, 'KW' => true]) as $market => ['id' => $id]) {
            $this->insertSellerProduct(id: $id, sellerId: self::SELLER, market: $market, stock: 5, unitPrice: 10);
        }
    }

    private function giveTheListsWhatTheyRead(): void
    {
        View::getFinder()->prependLocation(base_path('tests/Support/panel-views'));
        Schema::dropIfExists('seo_meta_info');
        (require database_path('migrations/2025_11_06_185319_create_seo_meta_table.php'))->up();
        // The house's page asks when its first operator was made, and nothing else of that table.
        Schema::dropIfExists('admins');
        Schema::create('admins', static function (Blueprint $table): void {
            $table->id();
            $table->timestamps();
        });
        DB::table('business_settings')->insert(['type' => 'vacation_add', 'value' => json_encode([
            'status' => 0, 'vacation_note' => '', 'vacation_start_date' => null, 'vacation_end_date' => null,
        ])]);
        clearWebConfigCacheKeys();
    }

    private function createTheDealTables(): void
    {
        foreach (['flash_deals', 'flash_deal_products'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::create('flash_deals', static function (Blueprint $table): void {
            $table->id();
            $table->string('title')->nullable();
            $table->string('deal_type')->nullable();
            $table->boolean('status')->default(true);
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->timestamps();
        });
        Schema::create('flash_deal_products', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('flash_deal_id');
            $table->unsignedBigInteger('product_id');
            $table->decimal('discount', 40, 20)->default(0);
            $table->string('discount_type')->default('flat');
            $table->timestamps();
        });
        DB::table('flash_deals')->insert([
            'id' => 1, 'title' => 'The deal', 'deal_type' => 'flash_deal', 'status' => 1, 'start_date' => now()->subDay(), 'end_date' => now()->addDay(),
        ]);
    }

    /** @return Collection<int, array<string, mixed>> the rows of the sale by product */
    private function discountsAnsweredToTheApp(): Collection
    {
        return collect($this->sellerApi('get', 'clearance-sale/product-list?limit=10&offset=1')->assertOk()->json('products'))->keyBy('product_id');
    }

    /** @return array{mixed, ?string, ?int} */
    private function amountAndUnit(array $row, string $amount): array
    {
        return [$row[$amount], $row['currency'], $row['currency_decimals']];
    }

    /** @return list<string> what a customer of the market reads beside the product: the discount and the price after it */
    private function discountAndPriceShownIn(string $market, int $productId): array
    {
        return $this->inStorefront($market, static function () use ($productId): array {
            $product = Product::query()->with(['clearanceSale' => static fn ($query) => $query->active()])->findOrFail($productId);

            return array_map(
                static fn (string $type): string => str_replace("\u{00A0}", '', getProductPriceByType(product: $product, type: $type, result: 'string')),
                ['discount', 'discounted_unit_price'],
            );
        });
    }

    private function discountOf(int $productId): mixed
    {
        return DB::table('stock_clearance_products')->where('product_id', $productId)->value('discount_amount');
    }

    /** What a page says of one product: a line of a table, a product on the shelf of the shop's window, or one that stands in a deal. */
    private function rowOf(string $page, int $productId): string
    {
        preg_match_all('~<tr\b.*?</tr>|<li class="k-(?:ware|niche)\b.*?</li>~s', $page, $rows);
        $ofTheProduct = array_values(array_filter($rows[0], static fn (string $row): bool => str_contains($row, 'Product ' . $productId)));
        $this->assertCount(1, $ofTheProduct, 'the page has no one row for product ' . $productId);

        // A form carries forty random letters, and once in some thousand pages three of them spell a currency.
        return (string) preg_replace('~name="_token" value="[^"]*"~', '', $ofTheProduct[0]);
    }

    /** @return list<float> the price, the discount and the price after it, of those a row prints in this unit */
    private function figuresIn(string $row, string $symbol): array
    {
        // The two lists with a window show the discount in a box, with its unit in a box of its own beside it.
        $row = preg_replace_callback(
            '~value="([0-9.]+)" readonly>\s*<div class="input-group-append">\s*<span[^>]*>\s*(.*?)\s*</span>~s',
            static fn (array $box): string => '>' . $box[2] . $box[1] . '<',
            preg_replace('~data-[a-z-]+="[^"]*"~', '', $row),
        );
        preg_match_all('~' . $symbol . '\x{00A0}?([0-9.]+)~u', (string) $row, $figures);

        return array_map(floatval(...), $figures[1]);
    }
}
