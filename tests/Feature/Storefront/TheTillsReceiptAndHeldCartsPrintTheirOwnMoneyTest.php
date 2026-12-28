<?php

namespace Tests\Feature\Storefront;

use App\Enums\SessionKey;
use App\Http\Controllers\Admin\POS\POSOrderController as AdminOrderWriter;
use App\Http\Controllers\Vendor\POS\POSOrderController as VendorOrderWriter;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\Storefront\OrderStorefrontSnapshot;
use App\Services\Storefront\StorefrontCatalog;
use App\Utils\OrderManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\ActivatesStorefront;
use Tests\Support\ApprovesStorefrontTax;
use Tests\Support\BuildsPosSaleWorld;
use Tests\Support\FindsNoMoneyOfAnotherMarket;
use Tests\Support\KeepsTranslateOffLanguageFiles;

/**
 * The paper the customer takes away, and the carts waiting on the shelf behind the counter.
 *
 * The cart screen now prices a counter sale in the market of its goods, and the order it writes records that market. Two surfaces of the same
 * till were still printing every figure through the platform's own currency:
 *
 * The RECEIPT (`pos/order/invoice.blade.php`, twelve money cells in each panel) composed each one as
 * `setCurrencySymbol(usdToDefaultCurrency(...))`. Those are per-ORDER figures -- the order's own lines and the summary
 * `OrderManager::getOrderTotalPriceSummary()` builds from it -- so each is now printed with `orderMoney()`, from the currency and rate the
 * order itself recorded. It is the one document the customer keeps, and it was naming a different sum of money from the cart they had just
 * paid against and from the invoice the panel would show the operator.
 *
 * The HELD-CART LIST (`_view-hold-orders.blade.php`, three cells in each panel) is the screen where this matters most, because it shows
 * SEVERAL carts at once and they need not belong to one market. A cashier holding a Kuwaiti cart and a Saudi cart was shown both in riyals.
 * Those are per-CART figures, so they are printed with `cartMoney()` -- which required the two `POSOrderController` copies of
 * `calculateCartItemsData()` to carry the market of their lines, as the four copies the cart screen uses already do. No page-wide currency
 * could have answered this screen; that is what the two-market test below pins.
 *
 * The QUICK VIEW's price block held a defect of its own. Its struck-through original price read the platform's money, while the discounted
 * price beneath it went through `getProductPriceByType(..., result: 'string')` with `from` left at its `'web'` default. Fixing only the first
 * would have printed the original in dinars and the discount in riyals, in the same block -- so the call was told it is a panel figure, the
 * way the grid tile beside it already does, and both now read the product's own money.
 *
 * Everything is driven by rendering: the receipt from an order placed through the real `placeOrder`, the held carts through the controller
 * action a cashier's browser calls. Nothing converts anything -- a market with its own currency holds its prices in it (GCC-05) -- and with
 * the switches off every figure here reads exactly as it reads today.
 */
final class TheTillsReceiptAndHeldCartsPrintTheirOwnMoneyTest extends ApiAddressTestCase
{
    use ActivatesStorefront;
    use ApprovesStorefrontTax;
    use BuildsPosSaleWorld;
    use FindsNoMoneyOfAnotherMarket;
    use KeepsTranslateOffLanguageFiles;

    private const SELLER_ID = 5;

    private const KUWAIT = 'KW';

    private const SAUDI_ARABIA = 'SA';

    /** Two of product 1 at 30 apiece, held in the dinar and printed at the dinar's three places. */
    private const KUWAITI_CART = '60.000KD';

    /** The same stored 60 on the default market, converted from the base unit at the platform's own rate of 3.75. */
    private const SAUDI_CART = '225.00SAR';

    /** The same stored 60 as the first held cart, on the platform's own money. */
    private const KUWAITI_CART_IN_RIYALS = self::SAUDI_CART;

    /** Two of product 2 at 20 apiece on the default market: the second held cart, whose figure no Kuwaiti cart can produce. */
    private const SECOND_CART_IN_RIYALS = '150.00SAR';

    /** The same second cart's goods were they Kuwaiti: 40 dinars, so the two markets' rows cannot be confused for one another. */
    private const SECOND_CART_IN_DINARS = '40.000KD';

    /** The quick view's struck-through original price and the discounted price beneath it, in the dinar's three places. */
    private const QUICK_VIEW_IN_DINARS = ['30.000KD', '25.000KD'];

    /** The same two prices on the default market, converted from the base unit at 3.75. */
    private const QUICK_VIEW_IN_RIYALS = ['112.50SAR', '93.75SAR'];

    private User $customer;

    private User $secondCustomer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->customer = $this->buildPosSaleWorld(sellerId: self::SELLER_ID);
        // A name of its own, because the held-cart list is read row by row and two rows named the same person name no row at all.
        $this->secondCustomer = $this->makeCustomer(['wallet_balance' => 100, 'f_name' => 'Noura', 'l_name' => 'Almutairi']);
        $this->keepTranslateOffLanguageFiles();
        $this->productsAndOrdersCanRecordTheirMarket();
        $this->quotePlatformRatesAgainstTheDollar();
    }

    protected function tearDown(): void
    {
        $this->assertLanguageFilesUntouched();

        parent::tearDown();
    }

    /** @see TheTillPricesItsCartInItsOwnMarketTest for why these two records are built by hand rather than by the migration set. */
    private function productsAndOrdersCanRecordTheirMarket(): void
    {
        if (!Schema::hasColumn('products', StorefrontCatalog::COLUMN)) {
            Schema::table('products', fn ($table) => $table->string(StorefrontCatalog::COLUMN, 2)->nullable());
        }
        if (!Schema::hasColumn('orders', OrderStorefrontSnapshot::COLUMN)) {
            (require database_path('migrations/2026_11_26_100000_add_storefront_snapshot_to_orders_table.php'))->up();
        }

        app()->forgetInstance(OrderStorefrontSnapshot::class);
        StorefrontCatalog::flush();
    }

    private function quotePlatformRatesAgainstTheDollar(): void
    {
        DB::table('currencies')->updateOrInsert(['code' => 'USD'], ['name' => 'US Dollar', 'symbol' => '$', 'exchange_rate' => 1, 'status' => 1]);
        DB::table('currencies')->updateOrInsert(['code' => 'SAR'], ['name' => 'Saudi Riyal', 'symbol' => 'SAR', 'exchange_rate' => 3.75, 'status' => 1]);
        DB::table('currencies')->updateOrInsert(['code' => 'KWD'], ['name' => 'Kuwaiti Dinar', 'symbol' => 'KD', 'exchange_rate' => 0.307, 'status' => 1]);
        cache()->forget('active_currency_list');

        $this->setPlatformSetting('currency_model', 'multi_currency');
        $this->setPlatformSetting('system_default_currency', (string) DB::table('currencies')->where('code', 'SAR')->value('id'));
        $this->setPlatformSetting('decimal_point_settings', '2');
        $this->setPlatformSetting('currency_symbol_position', 'right');
    }

    private function setPlatformSetting(string $type, string $value): void
    {
        DB::table('business_settings')->updateOrInsert(['type' => $type], ['value' => $value]);
        clearWebConfigCacheKeys();
    }

    private function sixMarketsAreServed(): void
    {
        config([
            'gcc.storefronts.enabled' => true,
            'gcc.storefronts.currency.enabled' => true,
            'gcc.storefronts.countries.KW.active' => true,
            'gcc.storefronts.legal.grandfathered' => [self::SAUDI_ARABIA, self::KUWAIT],
        ]);

        $this->approveNoTaxFor(self::KUWAIT);
        $this->activateStorefrontFor(self::KUWAIT);

        StorefrontCatalog::flush();
    }

    private function theProductsBelongTo(string $country): void
    {
        DB::table('products')->update([StorefrontCatalog::COLUMN => $country]);
    }

    /** @return array<string, array{0: class-string, 1: string}> */
    public static function tills(): array
    {
        return [
            'the admin till' => [AdminOrderWriter::class, 'admin-views.pos.order.invoice'],
            'the vendor till' => [VendorOrderWriter::class, 'vendor-views.pos.order.invoice'],
        ];
    }

    /** @return array<string, array{0: class-string}> */
    public static function tillOrderWriters(): array
    {
        return ['the admin till' => [AdminOrderWriter::class], 'the vendor till' => [VendorOrderWriter::class]];
    }

    /** @return array<string, array{0: string}> */
    public static function quickViews(): array
    {
        return ['the admin till' => ['admin-views.pos.partials._quick-view'], 'the vendor till' => ['vendor-views.pos.partials._quick-view']];
    }

    /**
     * One line in one customer's cart, shaped the way the till's own session rows are.
     *
     * The trailing timestamp is not decoration: `POSService::getCartNames()` and `getTotalHoldOrders()` both ignore a cart session of one
     * entry, and a real held cart carries the instant it was held as a second one.
     *
     * @return array<int, mixed>
     */
    private function heldCart(int $customerId, int $productId, float $price, float $discount = 0): array
    {
        return [
            [
                'id' => $productId, 'customerId' => $customerId, 'customerOnHold' => true, 'quantity' => 2, 'price' => $price,
                'name' => 'Product ' . $productId, 'productType' => 'physical', 'image' => null, 'discount' => $discount, 'variant' => '',
                'variations' => [],
            ],
            now(),
        ];
    }

    /** The counter sale a receipt is printed from: one cart of two of product 1, sold through the real place-order action, paid by card: Kuwait has no wallet here, and a till takes none for its goods. */
    private function aCounterSaleOf(string $writer): Order
    {
        $this->theCountersGoodsBelongToTheShopOf($writer);
        $cartId = 'saved-customer-' . $this->customer->id;
        session([
            SessionKey::CURRENT_USER => $cartId,
            SessionKey::CART_NAME => [$cartId],
            $cartId => $this->heldCart(customerId: $this->customer->id, productId: 1, price: 30),
        ]);

        app($writer)->placeOrder(Request::create('/pos/place-order', 'POST', ['amount' => 60, 'type' => 'card', 'fulfillment' => 'instant']));

        $order = Order::with(['customer', 'details.product'])->orderByDesc('id')->first();

        $this->assertNotNull($order, 'the counter sale did not go through, so there is no receipt to print');

        return $order;
    }

    /** The two held carts a cashier has on the shelf, rendered by the action their browser calls when they open the list. */
    private function theHeldCartListOf(string $writer, float $price = 30, float $discount = 0): string
    {
        $this->theCountersGoodsBelongToTheShopOf($writer);
        $first = 'saved-customer-' . $this->customer->id;
        $second = 'saved-customer-' . $this->secondCustomer->id;
        session([
            SessionKey::CURRENT_USER => $first,
            SessionKey::CART_NAME => [$first, $second],
            $first => $this->heldCart(customerId: $this->customer->id, productId: 1, price: $price, discount: $discount),
            $second => $this->heldCart(customerId: $this->secondCustomer->id, productId: 2, price: 20),
        ]);

        $answer = app($writer)->getAllHoldOrdersView(Request::create('/pos/hold-orders', 'GET'));

        return (string) ($answer->getData(true)['view'] ?? '');
    }

    /** @param class-string $writer */
    #[DataProvider('tills')]
    public function test_the_receipt_of_a_kuwaiti_counter_sale_is_printed_in_dinars(string $writer, string $receipt): void
    {
        $this->sixMarketsAreServed();
        $this->theProductsBelongTo(self::KUWAIT);

        $order = $this->aCounterSaleOf($writer);
        $printed = view($receipt, ['order' => $order])->render();

        $this->assertSame('KWD', $order->currency_code, 'the order was not written in the market of its lines, so this proves nothing about the receipt');
        $this->assertStringContainsString(self::KUWAITI_CART, $printed, 'the line on the receipt is not in the money the sale was written in');
        $this->assertStringNotContainsString('SAR', $printed, 'a figure on a Kuwaiti receipt is still in riyals');
    }

    /**
     * Every money cell on the receipt against the figure the order itself answers for, rather than the one total.
     *
     * The summary is the same `OrderManager::getOrderTotalPriceSummary()` the view builds, so each expectation is the order's own figure put
     * through `orderMoney()` -- which is the assertion that a cell converted at the platform's rate cannot pass.
     *
     * @param class-string $writer
     */
    #[DataProvider('tills')]
    public function test_every_summary_row_on_the_receipt_is_the_orders_own_money(string $writer, string $receipt): void
    {
        $this->sixMarketsAreServed();
        $this->theProductsBelongTo(self::KUWAIT);

        $order = $this->aCounterSaleOf($writer);
        $printed = view($receipt, ['order' => $order])->render();
        $summary = OrderManager::getOrderTotalPriceSummary(order: $order);

        foreach (['itemPrice', 'subTotal', 'totalAmount', 'paidAmount'] as $row) {
            $this->assertStringContainsString(
                orderMoney(order: $order, amount: $summary[$row]),
                $printed,
                $row . ' on the receipt is not the figure the order answers for',
            );
        }
    }

    /** @param class-string $writer */
    #[DataProvider('tills')]
    public function test_a_saudi_receipt_is_unchanged(string $writer, string $receipt): void
    {
        $this->sixMarketsAreServed();
        $this->theProductsBelongTo(self::SAUDI_ARABIA);

        $printed = view($receipt, ['order' => $this->aCounterSaleOf($writer)])->render();

        $this->assertStringContainsString(self::SAUDI_CART, $printed);
        $this->assertPrintsNoMoneyIn('KD', $printed);
    }

    /** The dormancy: with the switches off the order records no market of its own, so its receipt reads the platform's money -- every installation today. */
    #[DataProvider('tills')]
    public function test_a_receipt_is_unchanged_while_the_switches_are_off(string $writer, string $receipt): void
    {
        $this->theProductsBelongTo(self::KUWAIT);

        $printed = view($receipt, ['order' => $this->aCounterSaleOf($writer)])->render();

        $this->assertStringContainsString(self::SAUDI_CART, $printed);
        $this->assertPrintsNoMoneyIn('KD', $printed);
    }

    /**
     * The screen no page-wide currency could have answered: two held carts of two different markets, side by side.
     *
     * Each row is read on its own, by the customer whose cart it is, so a screen that happened to contain both figures somewhere could not
     * pass by accident. The negative halves are what fail the defect: before this, both rows were riyals.
     *
     * @param class-string $writer
     */
    #[DataProvider('tillOrderWriters')]
    public function test_two_held_carts_of_two_markets_are_each_priced_in_their_own(string $writer): void
    {
        $this->sixMarketsAreServed();
        $this->theProductsBelongTo(self::KUWAIT);
        DB::table('products')->where('id', 2)->update([StorefrontCatalog::COLUMN => self::SAUDI_ARABIA]);

        $screen = $this->theHeldCartListOf($writer);
        $kuwaitiRow = $this->rowFor($screen, $this->customer);
        $saudiRow = $this->rowFor($screen, $this->secondCustomer);

        $this->assertStringContainsString(self::KUWAITI_CART, $kuwaitiRow, 'the Kuwaiti held cart is not priced in its own money');
        $this->assertStringNotContainsString('SAR', $kuwaitiRow, 'the Kuwaiti held cart is still shown in riyals');
        $this->assertStringContainsString(self::SECOND_CART_IN_RIYALS, $saudiRow, 'the default market held cart no longer reads as it did');
        $this->assertPrintsNoMoneyIn('KD', $saudiRow, 'a default market cart was given the money of the cart above it');
    }

    /** Both held carts on one market: the Kuwaiti figure for each, which pins that the second row is priced from its OWN cart and not from the first. */
    #[DataProvider('tillOrderWriters')]
    public function test_both_held_carts_of_one_market_are_priced_in_that_market(string $writer): void
    {
        $this->sixMarketsAreServed();
        $this->theProductsBelongTo(self::KUWAIT);

        $screen = $this->theHeldCartListOf($writer);

        $this->assertStringContainsString(self::KUWAITI_CART, $this->rowFor($screen, $this->customer));
        $this->assertStringContainsString(self::SECOND_CART_IN_DINARS, $this->rowFor($screen, $this->secondCustomer));
        $this->assertStringNotContainsString('SAR', $screen);
    }

    /** Two at 10.234 dinars with 0.111 off each: both figures of the row were cut to two decimals before they were printed at three. */
    #[DataProvider('tillOrderWriters')]
    public function test_a_held_cart_keeps_the_third_decimal_of_its_money(string $writer): void
    {
        $this->sixMarketsAreServed();
        $this->theProductsBelongTo(self::KUWAIT);
        DB::table('products')->where('id', 1)->update(['unit_price' => 10.234, 'discount' => 0.111, 'discount_type' => 'flat']);

        $row = $this->rowFor($this->theHeldCartListOf($writer, price: 10.234, discount: 0.111), $this->customer);

        $this->assertStringContainsString('20.468KD', $row, 'what the cart costs before its discount');
        $this->assertStringContainsString('20.246KD', $row, 'what the cart costs');
    }

    /** The dormancy for the shelf: with the switches off both held carts read the platform's money, whatever market their goods name. */
    #[DataProvider('tillOrderWriters')]
    public function test_a_held_cart_list_is_unchanged_while_the_switches_are_off(string $writer): void
    {
        $this->theProductsBelongTo(self::KUWAIT);

        $screen = $this->theHeldCartListOf($writer);

        $this->assertStringContainsString(self::KUWAITI_CART_IN_RIYALS, $this->rowFor($screen, $this->customer));
        $this->assertStringContainsString(self::SECOND_CART_IN_RIYALS, $this->rowFor($screen, $this->secondCustomer));
        $this->assertPrintsNoMoneyIn('KD', $screen);
    }

    /**
     * The catalogue records the quick view reads and this harness does not carry: the product's own code and option columns, and the three
     * tables its tag, category and brand relations query. Built here rather than in the shared trait, because this is the only test that
     * renders that partial and a column added to the shared world is a column every neighbouring suite then carries.
     */
    private function theQuickViewCanRender(): void
    {
        $columns = [
            'code' => 'string', 'colors' => 'text', 'choice_options' => 'text', 'color_image' => 'text',
            'digital_product_file_types' => 'text', 'digital_product_extensions' => 'text',
        ];

        foreach ($columns as $column => $type) {
            if (!Schema::hasColumn('products', $column)) {
                Schema::table('products', fn ($table) => $table->{$type}($column)->nullable());
            }
        }

        foreach (['tags', 'categories', 'brands'] as $table) {
            if (!Schema::hasTable($table)) {
                Schema::create($table, function ($blueprint): void {
                    $blueprint->id();
                    $blueprint->string('name')->nullable();
                    $blueprint->timestamps();
                });
            }
        }

        if (!Schema::hasTable('product_tag')) {
            Schema::create('product_tag', function ($blueprint): void {
                $blueprint->id();
                $blueprint->unsignedBigInteger('product_id');
                $blueprint->unsignedBigInteger('tag_id');
            });
        }

        DB::table('products')->where('id', 1)->update([
            'code' => 'P1', 'colors' => '[]', 'choice_options' => '[]', 'variation' => '[]', 'images' => '[]',
            'discount' => 5, 'discount_type' => 'flat', 'thumbnail' => 'x.png',
        ]);
    }

    /**
     * The two prices in the quick view's own block, which have to be the same money as each other.
     *
     * The struck-through original read the platform's currency while the discounted price below it went through
     * `getProductPriceByType(..., result: 'string')` with `from` left at `'web'`, so converting only the first would have put two different
     * currencies in one price block -- a worse screen than the one that was wrong consistently.
     */
    #[DataProvider('quickViews')]
    public function test_both_prices_in_the_quick_view_are_the_products_own_money(string $quickView): void
    {
        $this->sixMarketsAreServed();
        $this->theProductsBelongTo(self::KUWAIT);
        $this->theQuickViewCanRender();

        $block = view($quickView, ['product' => Product::find(1)])->render();

        foreach (self::QUICK_VIEW_IN_DINARS as $price) {
            $this->assertStringContainsString($price, $block, 'a price in the quick view is not in the money the product is priced in');
        }
        $this->assertStringNotContainsString('SAR', $block, 'a price in the quick view is still in riyals');
    }

    /** The dormancy for the quick view: with the switches off both prices are the platform's own, at the platform's rate and places. */
    #[DataProvider('quickViews')]
    public function test_a_quick_view_is_unchanged_while_the_switches_are_off(string $quickView): void
    {
        $this->theProductsBelongTo(self::KUWAIT);
        $this->theQuickViewCanRender();

        $block = view($quickView, ['product' => Product::find(1)])->render();

        foreach (self::QUICK_VIEW_IN_RIYALS as $price) {
            $this->assertStringContainsString($price, $block);
        }
        $this->assertPrintsNoMoneyIn('KD', $block);
    }

    /**
     * The one row of the held-cart list that belongs to one customer.
     *
     * Rows are split where one begins, the vendor's `<tr>` or the ticket of the platform's till, and the row is found by the customer's name rather than by position, because the list's order
     * is the session's and a figure read off the wrong row would prove the opposite of what it claims.
     */
    private function rowFor(string $screen, User $customer): string
    {
        $rows = array_filter(
            preg_split('/<tr>|<article/', $screen),
            static fn (string $row): bool => str_contains($row, $customer->f_name . ' ' . $customer->l_name),
        );

        $this->assertCount(1, $rows, 'the held-cart list does not carry exactly one row for this customer, so no figure can be read off it');

        return (string) reset($rows);
    }
}
