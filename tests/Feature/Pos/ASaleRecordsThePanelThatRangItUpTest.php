<?php

namespace Tests\Feature\Pos;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * What a till sale records about the panel that rang it up, and which refusal a till shows when two of them apply.
 *
 * Written BEFORE the two `placeOrder` bodies are collapsed into one writer, and for that collapse alone. The two methods
 * share 1,480 runs of 25 normalised tokens -- the largest duplicated pair in the whole application, measured by
 * `docs/gcc/tools/which_figures_are_worked_out_twice.php` -- and they differ in only five places. Four of those are the
 * panel's role and three of the four are already pinned elsewhere: the wallet debit's actor by
 * `ATillWalletDebitNamesItsSaleTest`, and the vendor till's product scope by `Security\VendorPosOwnershipTest`, twice over.
 *
 * The two that nothing pinned are here.
 *
 * FIRST, `addedBy`. The admin till passes `'admin'` and the vendor till `'seller'`, and `OrderService::getPOSOrderData`
 * turns that into `orders.seller_is` AND into which guard's id becomes `orders.seller_id`. That second one is not
 * cosmetic: `seller_id` is whose shop the sale counts for, so a collapse that flattened this role would move a counter
 * sale's money to the wrong books. Nothing in the suite read either column after a till sale.
 *
 * SECOND, the ORDER of the refusals, which has already drifted. The walk-in digital refusal sits in a different place in
 * the two copies: the admin till makes it third, before the sale is priced at all, and the vendor till makes it about
 * ninety lines later, after the total, the empty-sale refusal, the one-selling-company rule, the market rule and the
 * wallet balance. Neither writes anything before refusing, so this is not a money defect -- it decides which message a
 * cashier reads when two refusals are true at once, and the collapse has to choose one of the two orders. The last
 * statement here pins both as they are today, so that choice shows up as a change to a measured expectation rather than
 * as a silence.
 */
class ASaleRecordsThePanelThatRangItUpTest extends PosTillTestCase
{
    /** @return array<string, array{0: string, 1: string, 2: int}> */
    public static function theTwoTills(): array
    {
        return [
            'the admin till' => [self::ADMIN_TILL, 'admin', 1],
            'the vendor till' => [self::VENDOR_TILL, 'seller', self::SELLER_ID],
        ];
    }

    /**
     * The sale names its own panel, and the shop whose books it belongs to.
     */
    #[DataProvider('theTwoTills')]
    public function test_a_sale_records_the_panel_that_rang_it_up(string $till, string $panel, int $panelId): void
    {
        $this->shelfProduct(id: 1, stock: 10, till: $till, price: 100.0);
        $this->givenCartAtTill(till: $till, lines: [1 => 2]);

        $this->placeSaleAtTill(till: $till, amount: 200.0);

        $this->assertSame(['success'], $this->toastTypes(), 'the sale was refused');
        $order = DB::table('orders')->sole();
        $this->assertSame(
            [$panel, $panelId],
            [$order->seller_is, (int) $order->seller_id],
            'the sale did not record the panel that rang it up',
        );
    }

    /**
     * The ordinary walk-in digital cart: both tills refuse it, in the same words, and neither writes anything.
     *
     * This is the case the refusal exists for, and it is the one that must not change when the order of the refusals is
     * settled. `CartService::checkProductTypeDigital` reads the CART rather than the product row, which is why the line's
     * own `productType` is what reaches the branch.
     */
    #[DataProvider('theTwoTills')]
    public function test_a_walk_in_cart_of_digital_goods_is_refused_for_want_of_a_customer(string $till): void
    {
        $this->shelfProduct(id: 1, stock: 10, till: $till, price: 100.0, productType: 'digital');
        $this->givenCartAtTill(till: $till, lines: [1 => ['quantity' => 1, 'productType' => 'digital']]);

        $response = $this->placeSaleAtTill(till: $till, amount: 100.0);

        $response->assertJson(['checkProductTypeForWalkingCustomer' => true]);
        $this->assertSame(0, DB::table('orders')->count(), 'a refused sale wrote an order');
        $this->assertSame(0, DB::table('order_details')->count(), 'a refused sale wrote a line');
    }

    /**
     * And the refusal the two copies made in different places, settled: a walk-in digital cart whose product is no longer in the
     * catalogue is true of TWO refusals at once -- no customer for digital goods, and no line the till can sell -- and both tills now
     * answer the first of them.
     *
     * MEASURED BEFORE THE COLLAPSE, and this is why the statement reads as it does. The admin copy made the customer refusal third, as
     * a pure session read, before the cart was priced at all. The vendor copy made it about ninety lines later, so for this cart it had
     * already priced the cart, found nothing sellable, and answered the empty-sale toast instead: `['error']` and an empty JSON body,
     * where the admin till answered no toast and `checkProductTypeForWalkingCustomer`. Neither wrote anything either way.
     *
     * ONE writer can hold one order, so the collapse chose the admin's: the refusal is a session read that needs no product rows, no
     * read can be wrong to skip for a cart that is refused whatever happens, and "fill in the customer form" is the actionable
     * sentence for a cashier holding a walk-in digital cart. The vendor till's answer for this cart changed, deliberately, and this
     * statement is where that shows.
     */
    #[DataProvider('theTwoTills')]
    public function test_when_the_goods_have_gone_too_both_tills_make_the_refusal_they_reach_first(string $till): void
    {
        $this->givenCartAtTill(till: $till, lines: [404 => ['quantity' => 1, 'productType' => 'digital']]);

        $response = $this->placeSaleAtTill(till: $till, amount: 100.0);

        $response->assertJson(['checkProductTypeForWalkingCustomer' => true]);
        $this->assertSame([], $this->toastTypes(), 'the till reached the empty-sale refusal first');
        $this->assertSame(0, DB::table('orders')->count(), 'a refused sale wrote an order');
    }
}
