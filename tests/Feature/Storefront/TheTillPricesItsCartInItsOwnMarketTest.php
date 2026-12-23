<?php

namespace Tests\Feature\Storefront;

use App\Enums\SessionKey;
use App\Http\Controllers\Admin\POS\CartController as AdminTill;
use App\Http\Controllers\Admin\POS\POSOrderController as AdminOrderWriter;
use App\Http\Controllers\Vendor\POS\CartController as VendorTill;
use App\Http\Controllers\Vendor\POS\POSOrderController as VendorOrderWriter;
use App\Models\Product;
use App\Models\User;
use App\Services\Storefront\OrderStorefrontSnapshot;
use App\Services\Storefront\StorefrontCatalog;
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
 * The money a cashier asks for: the till's cart screen, priced in the market the goods on the counter belong to.
 *
 * I2-09 gave the order a till writes the market of its own lines, and this round gave the order screen and the invoice that order's own
 * money. Between the two sat the surface nobody had driven: the CART, which is the only figure the cashier reads BEFORE the sale and the
 * one they ask the customer to pay. It was composed of `setCurrencySymbol(usdToDefaultCurrency(...))`, and `getCurrencySymbol()` answers
 * `StorefrontCurrency::symbolInForce()` or, failing that, the platform's own default -- a till is not served from a storefront, so there is
 * nothing in force and the answer is always the platform's. A Kuwaiti counter sale was therefore QUOTED in riyals and INVOICED in dinars a
 * second later, and not as the same sum twice: a market with its own currency holds its prices IN that currency and converts nothing
 * (GCC-05), so the 60 on a Kuwaiti product is 60 dinars, while the till multiplied it by the riyal's rate and asked for 225 riyals -- about
 * 18 dinars for goods priced at 60. The cashier took roughly a third of the money, and the invoice then said 60.000KD.
 *
 * Nothing here converts anything, which is the point: `StorefrontCurrency` puts the market's own single-currency model in force, so the
 * stored figure is printed as stored, under that market's sign and that market's decimals. The default market keeps the platform's
 * multi-currency model and its rate, which is why the Saudi cases below read 225.00SAR for the same stored 60.
 *
 * Why the cart and not each line. A counter sale follows the country of its products (D1-16) and `OneSellingCompanyPerOrder` refuses to
 * write one order for two markets, so a sellable cart has exactly one market and every figure on the screen -- line, subtotal, tax, total,
 * the payment field and the change -- is a figure of that one sale. A cart that spans two markets has no currency at all, and the last test
 * here pins that such a cart is left reading exactly as it reads today rather than being given an invented one.
 *
 * It is driven through the real controller action, so what is asserted is the HTML a cashier's browser receives, including the two data
 * attributes the change-amount script does its arithmetic from: the script composes that text itself, in the browser, and a dinar's third
 * decimal is a real sum of money rather than a display preference.
 */
final class TheTillPricesItsCartInItsOwnMarketTest extends ApiAddressTestCase
{
    use ActivatesStorefront;
    use ApprovesStorefrontTax;
    use BuildsPosSaleWorld;
    use FindsNoMoneyOfAnotherMarket;
    use KeepsTranslateOffLanguageFiles;

    private const SELLER_ID = 5;

    private const KUWAIT = 'KW';

    private const SAUDI_ARABIA = 'SA';

    /** Two of product 1 at 30 apiece. A market with its own currency holds its prices in it, so the line IS 60 dinars, at the dinar's three places. */
    private const LINE_IN_DINARS = '60.000KD';

    /** The same stored 60 on the default market, which converts from the base unit at the platform's own rate of 3.75. */
    private const LINE_IN_RIYALS = '225.00SAR';

    /** What the cashier is asked for, as a number: the dinar figure, not the riyal one the field was prefilled with. */
    private const ASKED_FOR_IN_DINARS = '60';

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->customer = $this->buildPosSaleWorld(sellerId: self::SELLER_ID);
        $this->keepTranslateOffLanguageFiles();
        $this->productsAndOrdersCanRecordTheirMarket();
        $this->quotePlatformRatesAgainstTheDollar();
    }

    protected function tearDown(): void
    {
        $this->assertLanguageFilesUntouched();

        parent::tearDown();
    }

    /** The two records: the market a product belongs to, and the snapshot the order keeps of the market and currency it was sold in. */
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

    /**
     * The platform the defect needs: prices held in a base unit and re-converted at the rate of whichever currency is in force, so a screen
     * that reads the platform's currency instead of the cart's prints a different number from the one that will be charged.
     */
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

    /** Kuwait served and able to sell, so the sale gate is not what is under test. {@see PosOrderRecordsItsMarketTest} for why four things and not two. */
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

    /** @return array<string, array{0: class-string}> */
    public static function tills(): array
    {
        return ['the admin till' => [AdminTill::class], 'the vendor till' => [VendorTill::class]];
    }

    /** Each till beside the controller that writes its order: two classes per panel, because the cart and the sale are two controllers. */
    /** @return array<string, array{0: class-string, 1: class-string}> */
    public static function tillsAndTheirOrderWriters(): array
    {
        return [
            'the admin till' => [AdminTill::class, AdminOrderWriter::class],
            'the vendor till' => [VendorTill::class, VendorOrderWriter::class],
        ];
    }

    /**
     * The cart screen a cashier reads, rendered by the controller action that renders it: two of product 1 in the session cart, and the
     * quantity update that answers with the whole cart redrawn.
     *
     * @param class-string $controller
     * @param list<int> $productIds
     */
    private function theCartScreenOf(string $controller, array $productIds = [1]): string
    {
        $this->theCountersGoodsBelongToTheShopOf($controller);
        $cartId = 'saved-customer-' . $this->customer->id;
        $line = fn (int $productId): array => [
            'id' => $productId, 'customerId' => $this->customer->id, 'customerOnHold' => false, 'quantity' => 2, 'price' => 30,
            'name' => 'Product ' . $productId, 'productType' => 'physical', 'image' => null, 'discount' => 0, 'variant' => '', 'variations' => [],
        ];
        session([
            SessionKey::CURRENT_USER => $cartId,
            SessionKey::CART_NAME => [$cartId],
            $cartId => array_map($line, $productIds),
        ]);

        $answer = app($controller)->updateQuantity(Request::create('/pos/update-quantity', 'POST', ['quantity' => 0]));

        return (string) ($answer->getData(true)['view'] ?? '');
    }

    #[DataProvider('tills')]
    public function test_a_till_cart_of_kuwaiti_goods_is_priced_in_dinars(string $controller): void
    {
        $this->sixMarketsAreServed();
        $this->theProductsBelongTo(self::KUWAIT);

        $screen = $this->theCartScreenOf($controller);

        $this->assertStringContainsString(self::LINE_IN_DINARS, $screen, 'the line the cashier reads is not in the money the sale will be written in');
        $this->assertStringNotContainsString('SAR', $screen, 'a figure on a Kuwaiti counter sale is still in riyals');
        $this->assertStringNotContainsString(self::LINE_IN_RIYALS, $screen);
    }

    /** The payment field is a NUMBER the form posts and the change script subtracts, so it has to be the market's figure and not only carry its sign. */
    #[DataProvider('tills')]
    public function test_the_amount_the_till_asks_for_is_the_markets_own_figure(string $controller): void
    {
        $this->sixMarketsAreServed();
        $this->theProductsBelongTo(self::KUWAIT);

        $screen = $this->theCartScreenOf($controller);

        $this->assertSame(self::ASKED_FOR_IN_DINARS, $this->attributeIn($screen, 'min'), 'the smallest amount the till accepts is still the riyal figure');
        $this->assertSame(self::ASKED_FOR_IN_DINARS, $this->attributeIn($screen, 'value'), 'the amount the field is prefilled with is not the amount the sale costs');
    }

    /** What the browser is told to do its own arithmetic with: a dinar's change rounded to the platform's two decimals is a different sum of money. */
    #[DataProvider('tills')]
    public function test_the_change_the_browser_works_out_is_in_the_carts_own_money(string $controller): void
    {
        $this->sixMarketsAreServed();
        $this->theProductsBelongTo(self::KUWAIT);

        $screen = $this->theCartScreenOf($controller);

        $this->assertSame('KD', $this->attributeIn($screen, 'data-currency-symbol'), 'the change amount is composed with the platform sign');
        $this->assertSame('3', $this->attributeIn($screen, 'data-decimal-point'), 'the change of a dinar cart is rounded to the riyal places');
    }

    /** Saudi Arabia, to the character: the market whose money the platform's own settings already name reads exactly as it read before. */
    #[DataProvider('tills')]
    public function test_a_saudi_till_cart_is_unchanged(string $controller): void
    {
        $this->sixMarketsAreServed();
        $this->theProductsBelongTo(self::SAUDI_ARABIA);

        $screen = $this->theCartScreenOf($controller);

        $this->assertStringContainsString(self::LINE_IN_RIYALS, $screen);
        $this->assertPrintsNoMoneyIn('KD', $screen);
    }

    /**
     * A cart that spans two markets is left exactly as it is. It has no single currency to be priced in, and the order it would write is
     * refused a moment later by the rule that one order names one selling company -- so the screen is compared against the same screen with
     * the markets switched off, character for character, rather than being given a currency nobody chose.
     */
    #[DataProvider('tills')]
    public function test_a_cart_that_spans_two_markets_reads_exactly_as_it_reads_today(string $controller): void
    {
        $this->theProductsBelongTo(self::KUWAIT);
        DB::table('products')->where('id', 2)->update([StorefrontCatalog::COLUMN => self::SAUDI_ARABIA]);

        $withTheMarketsOff = $this->theCartScreenOf($controller, productIds: [1, 2]);

        $this->sixMarketsAreServed();

        $this->assertSame($withTheMarketsOff, $this->theCartScreenOf($controller, productIds: [1, 2]));
    }

    /**
     * The two surfaces that must not disagree: the figure the cashier was asked for, and the figure the order was written with.
     *
     * The cart is rendered, then the SAME cart is sold through the real `placeOrder`, and the order's own money is read back through
     * `orderMoney()` -- the helper the invoice and the order screen print with, from the order's own `currency_code` and `currency_rate`.
     * The screen has to carry that exact text. This is the assertion the defect could not have passed at any rate: whatever the cart said,
     * the order said something else.
     *
     * @param class-string $till
     * @param class-string $writer
     */
    #[DataProvider('tillsAndTheirOrderWriters')]
    public function test_the_cart_and_the_order_it_writes_name_the_same_money(string $till, string $writer): void
    {
        $this->sixMarketsAreServed();
        $this->theProductsBelongTo(self::KUWAIT);

        $screen = $this->theCartScreenOf($till);
        app($writer)->placeOrder(Request::create('/pos/place-order', 'POST', ['amount' => 60, 'type' => 'wallet', 'fulfillment' => 'instant']));

        $order = DB::table('orders')->orderByDesc('id')->first();

        $this->assertNotNull($order, 'the sale did not go through, so there is no order to agree with');
        $this->assertSame('KWD', $order->currency_code, 'the order was not written in the market of its lines, so this proves nothing about the screen');
        $this->assertStringContainsString(
            orderMoney(order: $order, amount: $order->order_amount),
            $screen,
            'the money the cashier was asked for is not the money the order was written with',
        );
    }

    /**
     * The price the cashier taps, which has to be the same money as the line it becomes.
     *
     * The grid tile is rendered on its own rather than through the index page: that page is a full panel screen with a controller's worth of
     * view data, and the tile is the file the grid includes, given the product the grid gives it. Both of its figures are asserted -- the
     * struck-through original and the discounted price -- because they came from two different helpers.
     */
    public function test_the_price_on_the_grid_tile_is_the_products_own_money(): void
    {
        $this->sixMarketsAreServed();
        $this->theProductsBelongTo(self::KUWAIT);
        DB::table('products')->where('id', 1)->update(['discount' => 5, 'discount_type' => 'flat', 'thumbnail' => 'x.png']);

        $tile = view('admin-views.pos.partials._single-product', ['product' => Product::find(1)])->render();

        $this->assertStringContainsString('30.000KD', $tile, 'the original price on the tile is not in the money the product is priced in');
        $this->assertStringContainsString('25.000KD', $tile, 'the price the cashier taps is not in the money the product is priced in');
        $this->assertStringNotContainsString('SAR', $tile);
    }

    /** The dormancy: with the switches off a Kuwaiti product's cart is the platform's money, which is every installation today. */
    #[DataProvider('tills')]
    public function test_a_till_cart_is_unchanged_while_the_switches_are_off(string $controller): void
    {
        $this->theProductsBelongTo(self::KUWAIT);

        $screen = $this->theCartScreenOf($controller);

        $this->assertStringContainsString(self::LINE_IN_RIYALS, $screen);
        $this->assertPrintsNoMoneyIn('KD', $screen);
    }

    /**
     * One attribute of the field the cashier types the money taken into, or null when that field does not carry it.
     *
     * Read off THAT field and not off the screen: the quantity box above it carries a `min` of its own, and an attribute read off the first
     * tag that happens to have one would answer about the wrong control.
     */
    private function attributeIn(string $screen, string $attribute): ?string
    {
        preg_match('/<input[^>]*pos-paid-amount-element[^>]*>/s', $screen, $field);

        if ($field === []) {
            return null;
        }

        preg_match('/\s' . preg_quote($attribute, '/') . '="([^"]*)"/', $field[0], $matches);

        return $matches[1] ?? null;
    }
}
