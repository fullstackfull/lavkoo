<?php

namespace Tests\Feature\Pos;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * A till's receipt lines add up to the sale the order row was charged for.
 *
 * The order's own total is the server's figure, worked out in whole minor units by `App\Services\Pos\PosSaleTotal` from the cart the
 * server holds and the prices in the database. Its LINES were not: `order_details.discount` was written as
 * `$item['discount'] * $item['quantity']`, the discount the CART froze when the line was added, while the total the order is charged --
 * and the figure the screen quotes -- re-derives the discount from the product row at the moment of the sale. Two sources for one figure,
 * separated in time.
 *
 * MEASURED, before anything was changed. A product at 100.00 with a flat discount of 10.00, two units on the counter, the discount then
 * raised to 25.00 before the cashier pressed the button:
 *
 *   cart stored         price 100.00, discount 10.00   (frozen at add time)
 *   screen quoted       subtotal 150.00, discount on the goods 50.00, total 150.00
 *   orders.order_amount 150.00                         (the derived figure: correct)
 *   order_details       qty 2, price 100.00, discount 20.00
 *
 * The line says 2 x 100.00 - 20.00 = 180.00 while the order says 150.00. THIRTY of discount is missing from the line of a sale whose own
 * total has it. That is not cosmetic: `order_details.discount` is what a vendor's earnings, a per-line refund and the VAT report are
 * worked out from, so a line claiming a smaller discount than was given overstates its own net everywhere it is read again.
 *
 * The same frozen figure was the tax rows' base: `before_tax_amount` was `($item['price'] - $item['discount']) * $item['quantity']`,
 * which is `productSubtotal` computed from the stale discount.
 *
 * Both now take the derived figures the order's total is built from -- `discountOnProduct` and `productSubtotal` out of
 * `getCartSubtotalCalculation`, the one instrument the quote, the total and now the lines all share. No rounding rule and no price
 * changed; what changed is WHICH of two already-computed discounts the line is written with.
 */
final class TheReceiptAddsUpToWhatIsChargedTest extends PosTillTestCase
{
    private const ADMIN_PRODUCT = 851;

    private const VENDOR_PRODUCT = 852;

    /** @return array<string, array{0: string, 1: string, 2: int}> */
    public static function theTwoTills(): array
    {
        return [
            'the admin till' => ['App\Http\Controllers\Admin\POS\CartController', self::ADMIN_TILL, self::ADMIN_PRODUCT],
            'the vendor till' => ['App\Http\Controllers\Vendor\POS\CartController', self::VENDOR_TILL, self::VENDOR_PRODUCT],
        ];
    }

    private function goodsOnTheCounter(string $till, int $productId, float $discountAtAddTime, float $discountAtSaleTime): void
    {
        $this->shelfProduct(id: $productId, stock: 50, till: $till, price: 100.0);
        DB::table('products')->where('id', $productId)->update(['discount' => $discountAtAddTime, 'discount_type' => 'flat']);

        $this->addToCartAtTill($till, ['id' => $productId, 'quantity' => 2]);

        // The shop corrects the discount while the line sits on the counter. Everything after this point is one sale.
        DB::table('products')->where('id', $productId)->update(['discount' => $discountAtSaleTime]);
    }

    #[DataProvider('theTwoTills')]
    public function test_a_lines_discount_is_the_one_the_screen_quoted(string $controller, string $till, int $productId): void
    {
        $this->goodsOnTheCounter($till, $productId, discountAtAddTime: 10.0, discountAtSaleTime: 25.0);

        $quoted = $this->priceTheCounterWith($controller, $till, 'walk-in-customer-1');
        $this->assertSame(50.0, (float) $quoted['discountOnProduct'], 'the screen quotes the derived discount: 25.00 off each of two units');

        $this->placeSaleAtTill($till, (float) $quoted['total']);

        $line = DB::table('order_details')->first();
        $this->assertNotNull($line, 'the sale wrote a line');
        $this->assertSame(50.0, (float) $line->discount, 'the line was written with the discount the cashier read out, not the one the cart froze');
    }

    #[DataProvider('theTwoTills')]
    public function test_the_lines_add_up_to_the_order_they_belong_to(string $controller, string $till, int $productId): void
    {
        $this->goodsOnTheCounter($till, $productId, discountAtAddTime: 10.0, discountAtSaleTime: 25.0);

        $quoted = $this->priceTheCounterWith($controller, $till, 'walk-in-customer-1');
        $this->placeSaleAtTill($till, (float) $quoted['total']);

        $order = DB::table('orders')->orderByDesc('id')->first();
        $lines = DB::table('order_details')->get();

        $net = 0.0;
        foreach ($lines as $line) {
            $net += ((float) $line->price * (int) $line->qty) - (float) $line->discount + (float) $line->tax;
        }

        $this->assertSame((float) $order->order_amount, $net, 'the lines of this sale do not add up to the figure its order row was charged');
    }

    /**
     * The figure the order row is charged stays the server's own, whatever the browser posted -- and the cash is recorded as the cashier
     * stated it.
     *
     * Pinned here because this test's subject is agreement between what is quoted and what is written, and the total is the half of it
     * that was already right. The two figures differing is not a defect: `POSService::checkConditions` measures the tendered cash
     * against the POSTED amount rather than the derived one, and `PosTillServerTotalTest::
     * test_a_sale_posting_less_than_it_costs_is_not_charged_the_lower_figure` pins that on purpose, in its own words -- "what the
     * cashier says was taken is recorded as said, and the shortfall is now visible". Before that earlier fix BOTH figures read the
     * posted one and the difference went unrecorded; now the order carries 200.00 owed against 1.00 taken, which is a shortfall an
     * auditor can see rather than one that vanished. Refusing such a sale instead would stop a cashier recording a part payment at all,
     * so it is a question about how a till is operated, not a figure to correct here.
     */
    #[DataProvider('theTwoTills')]
    public function test_the_order_is_charged_the_servers_figure_and_not_the_posted_one(string $controller, string $till, int $productId): void
    {
        $this->shelfProduct(id: $productId, stock: 50, till: $till, price: 100.0);
        $this->addToCartAtTill($till, ['id' => $productId, 'quantity' => 2]);

        $this->placeSaleAtTill($till, 1.0);

        $order = DB::table('orders')->orderByDesc('id')->first();
        $this->assertSame(200.0, (float) $order->order_amount, 'the sale is charged what the cart costs');
        $this->assertSame(1.0, (float) $order->paid_amount, 'and records as taken exactly what the cashier stated, so the shortfall against it is visible');
    }

    /**
     * The tax rows' base is the derived net too.
     *
     * Read as source rather than driven, and said plainly: reaching the `order_taxes` rows needs a tax setup this harness does not
     * build, and `BuildsTaxModuleWorld` creates `order_taxes` itself, which the point-of-sale harness already creates from the real
     * migrations. The substitution is the same one the two statements above drive, in the same loop of the same sale, so what is checked
     * here is that no till computes a tax base from the cart's frozen discount any more.
     *
     * The sale itself now lives in ONE place -- the two `placeOrder` bodies were collapsed into `App\Services\Pos\TillSaleWriter`
     * because a correction like this one had to be written twice -- so the positive half reads the writer, and the negative half is a
     * census over the whole of `app/`: a copy of the frozen-discount arithmetic must not come back ANYWHERE, not merely stay out of the
     * two files it used to live in.
     */
    public function test_no_till_bases_a_tax_row_on_the_discount_the_cart_froze(): void
    {
        $frozen = "(\$item['price'] - \$item['discount']) * \$item['quantity']";
        $copies = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path('app')));

        foreach ($files as $file) {
            if ($file->isFile() && $file->getExtension() === 'php' && str_contains((string) file_get_contents($file->getPathname()), $frozen)) {
                $copies[] = str_replace(base_path() . '/', '', $file->getPathname());
            }
        }

        $this->assertSame([], $copies, 'a tax base is worked out from the discount the cart froze when the line was added');
        $this->assertStringContainsString(
            "\$finalAmount = \$cartSubTotalCalculation['productSubtotal'];",
            (string) file_get_contents(base_path('app/Services/Pos/TillSaleWriter.php')),
            'the one till sale should take the tax base from the same instrument the order total is built from',
        );
    }
}
