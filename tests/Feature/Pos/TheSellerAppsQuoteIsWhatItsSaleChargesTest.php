<?php

namespace Tests\Feature\Pos;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The seller app shows a cart from `pos/get-tax-amount` and sells it with `pos/place-order`, and the two gave one cart two prices.
 *
 * MEASURED before the repair, with 15% charged on top of a 100.00 product. One unit was quoted 115.00 and sold at 115.00. Two units were
 * quoted 230.00 and sold at **260.00**, three were quoted 345.00 and sold at **435.00**: a line's tax is worked out on the whole line, and the
 * sale multiplied it by the quantity again, in the total and in the line it wrote. A cash sale tendered at the quoted 230.00 was refused with
 * a 403 and a wallet was debited 30.00 too much. `orders.total_tax_amount` was whatever the client posted, and no tax row was written at all,
 * so `orders:tax-rows-reconcile` listed every taxed sale of the app among the orders without rows.
 *
 * The figures are chosen to be whole cents, so that this file is about WHICH figure is charged. How a till rounds one that is not is
 * {@see OneCartCostsOneFigureAtEveryTillTest}.
 */
class TheSellerAppsQuoteIsWhatItsSaleChargesTest extends SellerAppTillTestCase
{
    private const DISCOUNTS = [
        'coupon_code' => self::COUPON, 'coupon_discount_amount' => 20, 'extra_discount' => 10, 'extra_discount_type' => 'percent',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->shelfProduct(id: self::PRODUCT, stock: 100, till: self::VENDOR_TILL, price: 100.0);
        $this->makeTheShopsCoupon(['discount' => 20]);
    }

    /**
     * How the shelf is taxed, the units, whether a coupon and an extra discount come off, what the sale costs and the tax in it.
     *
     * @return array<string, array{0: string, 1: int, 2: bool, 3: float, 4: float}>
     */
    public static function carts(): array
    {
        $plain = [1 => [115.0, 15.0], 2 => [230.0, 30.0], 3 => [345.0, 45.0]];
        $discounted = [1 => [82.8, 10.8], 2 => [186.3, 24.3], 3 => [289.8, 37.8]];

        $carts = [];
        foreach (['order_wise', 'product_wise', 'category_wise'] as $type) {
            foreach ([1, 2, 3] as $units) {
                $carts["{$type}, {$units} at 100.00"] = [$type, $units, false, ...$plain[$units]];
                $carts["{$type}, {$units} at 100.00, a coupon and an extra discount"] = [$type, $units, true, ...$discounted[$units]];
            }
        }

        return $carts;
    }

    #[DataProvider('carts')]
    public function test_the_sale_costs_what_the_app_showed(string $type, int $units, bool $isDiscounted, float $costs, float $tax): void
    {
        $this->taxTheShelf(type: $type);
        $cart = [$this->lineOf(self::PRODUCT, quantity: $units)];
        $discounts = $isDiscounted ? self::DISCOUNTS : [];

        $quote = $this->quotedByTheApp($cart, $discounts);
        $this->assertSame([$costs, $tax], [round($quote['total'], 9), round($quote['tax'], 9)], 'the quote');

        $this->sellInTheApp($cart, ['modified_cart' => $quote['lines']] + $discounts)->assertOk();
        $order = $this->lastOrder();
        $this->assertSame(
            [$costs, $costs, $costs],
            [(float) $order->order_amount, (float) $order->init_order_amount, (float) $order->paid_amount],
            'the order',
        );
        $this->assertSame($costs, $this->takenFromTheWallet(), 'the wallet');
        $this->assertSame(
            [[$tax], $tax, [$tax]],
            [$this->linesOfTheLastOrder('tax'), round((float) $order->total_tax_amount, 9), $this->taxRowsOfTheLastOrder()],
            'the tax of the line, of the order and of its row',
        );

        $inCash = ['payment_method' => 'cash', 'paid_amount' => $quote['total']];
        $this->sellInTheApp($cart, ['modified_cart' => $quote['lines']] + $inCash + $discounts)->assertOk();
        $order = $this->lastOrder();
        $this->assertSame([$costs, $costs], [(float) $order->order_amount, (float) $order->paid_amount], 'cash at the figure shown');
    }

    /** Two lines and two rates: each line is charged on its own goods, and the two rows of a line hold its two shares. */
    public function test_a_cart_of_two_lines_is_taxed_line_by_line(): void
    {
        $this->shelfProduct(id: self::PRODUCT + 1, stock: 100, till: self::VENDOR_TILL, price: 40.0);
        $this->taxTheShelf(type: 'order_wise', rates: ['VAT' => 15.0, 'Municipality fee' => 5.0]);
        $cart = [$this->lineOf(self::PRODUCT + 1, quantity: 3), $this->lineOf(self::PRODUCT, quantity: 2)];

        $quote = $this->quotedByTheApp($cart);
        $this->sellInTheApp($cart, ['modified_cart' => $quote['lines']])->assertOk();

        $this->assertSame([384.0, 384.0], [$quote['total'], (float) $this->lastOrder()->order_amount]);
        $this->assertSame([[40.0, 24.0], 64.0], [$this->linesOfTheLastOrder('tax'), (float) $this->lastOrder()->total_tax_amount]);
        $this->assertSame([30.0, 10.0, 18.0, 6.0], $this->taxRowsOfTheLastOrder());
    }

    /** A price that already holds its tax adds nothing, at the quote and at the sale. */
    public function test_a_price_that_includes_its_tax_is_charged_as_it_stands(): void
    {
        $this->taxTheShelf(type: 'order_wise', included: true);
        $cart = [$this->lineOf(self::PRODUCT, quantity: 2)];

        $quote = $this->quotedByTheApp($cart);
        $this->sellInTheApp($cart, ['modified_cart' => $quote['lines']])->assertOk();

        $order = $this->lastOrder();
        $this->assertSame([200.0, 200.0, 0.0], [$quote['total'], (float) $order->order_amount, (float) $order->total_tax_amount]);
        $this->assertSame('include', DB::table('order_details')->value('tax_model'));
    }

    // ---- the order's own tax --------------------------------------------------------------------------------------------

    #[DataProvider('postedTaxes')]
    public function test_the_order_records_the_servers_tax_and_not_the_posted_one(mixed $posted): void
    {
        $this->taxTheShelf(type: 'order_wise');

        $this->sellInTheApp(
            cart: [$this->lineOf(self::PRODUCT, quantity: 2)],
            body: ['total_tax_amount' => $posted, 'order_amount' => 1, 'coupon_discount' => 4000],
        )->assertOk();

        $this->assertSame([230.0, 30.0], [(float) $this->lastOrder()->order_amount, (float) $this->lastOrder()->total_tax_amount]);
    }

    /** @return array<string, array{0: mixed}> */
    public static function postedTaxes(): array
    {
        return ['a cent' => [0.01], 'a thousand' => [1000], 'below nothing' => [-30], 'a word' => ['thirty'], 'nothing' => [null]];
    }

    // ---- the tax rows ---------------------------------------------------------------------------------------------------

    /**
     * One cart, sold in the app and at the vendor's own panel: the rows say the same of both, which is what a report that adds them up needs.
     * They differ in whose sale they name. The panels copy `seller_id` and `seller_is` off the product, two columns a migrated store's products
     * do not have, while the app's till names the shop that is selling.
     */
    public function test_the_app_writes_the_tax_rows_the_vendors_panel_writes(): void
    {
        $this->taxTheShelf(type: 'order_wise', rates: ['VAT' => 15.0, 'Municipality fee' => 5.0]);
        $rows = static fn (): array => DB::table('order_taxes')->orderBy('id')->get()->map(static fn (object $row): array => array_diff_key(
            (array) $row,
            array_flip(['id', 'order_id', 'seller_id', 'seller_type', 'created_at', 'updated_at']),
        ))->all();

        $this->sellInTheApp([$this->lineOf(self::PRODUCT, quantity: 3)])->assertOk();
        $fromTheApp = $rows();
        $this->assertSame([[self::SELLER_ID, 'seller']], DB::table('order_taxes')->distinct()->get(['seller_id', 'seller_type'])->map(
            static fn (object $row): array => [(int) $row->seller_id, $row->seller_type],
        )->all());

        DB::table('order_taxes')->delete();
        $this->givenCartAtTill(self::VENDOR_TILL, [self::PRODUCT => ['quantity' => 3, 'price' => 100.0]]);
        $this->placeSaleAtTill(self::VENDOR_TILL, amount: 360.0)->assertOk();

        $this->assertSame([45.0, 15.0], array_map(static fn (array $row): float => (float) $row['tax_amount'], $fromTheApp));
        $this->assertSame($rows(), $fromTheApp);
    }

    /** The operator's own reader of these rows: it called every taxed sale of the app an order whose tax was never written down. */
    public function test_the_reconciler_finds_nothing_to_say_of_a_taxed_sale_of_the_app(): void
    {
        $this->taxTheShelf(type: 'order_wise');

        $this->sellInTheApp([$this->lineOf(self::PRODUCT, quantity: 2)])->assertOk();
        $exitCode = Artisan::call('orders:tax-rows-reconcile');
        $said = Artisan::output();

        $this->assertSame(0, $exitCode, $said);
        $this->assertMatchesRegularExpression('/Reconciled:\s+1\b/', $said);
    }

    /** With nothing set up to charge, no row is written: a row names the setup it was charged by. */
    public function test_a_sale_without_a_tax_setup_writes_no_tax_row(): void
    {
        $this->sellInTheApp([$this->lineOf(self::PRODUCT, quantity: 2)])->assertOk();

        $order = $this->lastOrder();
        $this->assertSame([200.0, 0.0, 0], [(float) $order->order_amount, (float) $order->total_tax_amount, DB::table('order_taxes')->count()]);
    }
}
