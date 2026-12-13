<?php

namespace Tests\Feature\Pos;

use App\Enums\SessionKey;
use App\Http\Controllers\Admin\POS\CartController as AdminCartController;
use App\Http\Controllers\Admin\POS\POSController as AdminPosController;
use App\Http\Controllers\Vendor\POS\CartController as VendorCartController;
use App\Http\Controllers\Vendor\POS\POSController as VendorPosController;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Six controllers hold the method that prices what is on the till counter, and they must answer one cart identically.
 *
 * `calculateCartItemsData` is 67 lines and exists in `Admin\POS\CartController`, `Admin\POS\POSController`,
 * `Admin\POS\POSOrderController` and the same three under `Vendor\POS` -- around 400 lines of one calculation. Extracted and compared
 * in sequence (a sorted compare would hide an ordering change that moves a figure), every difference between the six is one of three
 * kinds: the ORDER of keys in the returned array literal; the position of `$subTotalCalculation['totalTax'] += ...` inside a block of
 * `+=` on distinct keys that nothing in the loop reads; and ONE real line -- the admin copies fetch the cart's products unscoped where
 * the vendor copies add `filters: ['added_by' => 'seller', 'seller_id' => auth('seller')->id()]`. That last is the role, and it is the
 * only axis of variation among the six.
 *
 * This test is the characterization that lets those 400 lines become one. It pins the figures each of the six answers for the same
 * cart, and it pins the role: each till prices the goods of the shop whose till it is, and does not price the other's. Written BEFORE
 * the collapse and unchanged by it, so it is evidence that no figure moved rather than a description of whatever the new code does.
 *
 * The admin half of that sentence read "an admin till prices either" until the pass that closed
 * `Pos\TheAdminTillSellsOnlyTheInHouseShopsGoodsTest`: the admin copies' fetch was UNSCOPED, which is why they priced a seller's line
 * too, while the admin till's own catalogue and search had always filtered `added_by => 'in_house'`. The figures below moved with that
 * fix and with nothing else -- the admin till now answers its own line alone, exactly as the vendor till always did -- and the reason
 * is recorded here rather than the old expectation being quietly edited.
 *
 * TWO of the six no longer declare it at all, and the name is kept because it names what was measured. `Admin\POS\POSOrderController`
 * and its vendor twin were SALE controllers: they priced a cart only as one of the carts a cashier had put aside, through
 * `getHoldOrderCalculationData()`. Both of their hold-carts actions are `Services\Pos\TillCart`'s now -- one owner for the figures and
 * one for the partial -- so neither controller holds a counter read to drive, and the provider below is the four SCREEN controllers.
 * What those two panels answer is measured through their own routes by `TheTwoTillsHoldCartsAlikeTest`, which was written green before
 * that collapse and ran green after it.
 *
 * Why the method and not the route: each of the six is reached from several screens whose responses are rendered partials, so a
 * route-level assertion would compare HTML rather than money. The screens are covered by the till suites beside this file
 * (`PosTillServerTotalTest`, `PosTillStockTest`, `TheTillsReceiptAndHeldCartsPrintTheirOwnMoneyTest`), which are the other half of the
 * proof and are run with it.
 */
class TheSixTillsPriceOneCartAlikeTest extends PosTillTestCase
{
    private const ADMIN_PRODUCT = 801;

    private const VENDOR_PRODUCT = 802;

    /**
     * The copies of the counter read that are still reachable as a method: the four screen controllers.
     *
     * The two sale controllers of the original six are absent for the reason recorded in this class's docblock -- they declare no
     * counter read any more -- and not because their figures stopped being checked.
     *
     * @return array<string, array{0: class-string, 1: string}>
     */
    public static function theScreenCopies(): array
    {
        return [
            'the admin cart screen' => [AdminCartController::class, self::ADMIN_TILL],
            'the admin till screen' => [AdminPosController::class, self::ADMIN_TILL],
            'the vendor cart screen' => [VendorCartController::class, self::VENDOR_TILL],
            'the vendor till screen' => [VendorPosController::class, self::VENDOR_TILL],
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->shelfProduct(id: self::ADMIN_PRODUCT, stock: 50, till: self::ADMIN_TILL, price: 100.0);
        $this->shelfProduct(id: self::VENDOR_PRODUCT, stock: 50, till: self::VENDOR_TILL, price: 40.0);
    }

    /** The cart the till's own page keeps in the session, written as `CartService::addCartDataOnSession()` writes it. */
    private function cartOnTheCounter(array $lines): string
    {
        $cartId = 'walk-in-customer-1';
        $cart = [];

        foreach ($lines as $productId => $quantity) {
            $cart[] = [
                'id' => $productId,
                'name' => 'Product ' . $productId,
                'quantity' => $quantity,
                'price' => $productId === self::ADMIN_PRODUCT ? 100.0 : 40.0,
                'discount' => 0,
                'tax' => 0,
                'variant' => null,
                'variations' => [],
                'productType' => 'physical',
                'customerId' => 0,
                'customerOnHold' => false,
                'image' => null,
                'maximum_order_quantity' => 1000,
            ];
        }

        session([
            SessionKey::CURRENT_USER => $cartId,
            SessionKey::CART_NAME => [$cartId],
            $cartId => $cart + ['add_to_cart_time' => now()],
        ]);

        return $cartId;
    }

    /**
     * What one of the six answers for the cart on the counter.
     *
     * The method is `protected`, which is how all six declare it, so it is called the way its own class calls it rather than through a
     * visibility change in production code.
     */
    #[DataProvider('theScreenCopies')]
    public function test_each_copy_prices_the_goods_of_the_shop_whose_till_it_is(string $controller, string $till): void
    {
        $cartName = $this->cartOnTheCounter([
            self::ADMIN_PRODUCT => 2,
            self::VENDOR_PRODUCT => 3,
        ]);

        $priced = $this->priceTheCounterWith($controller, $till, $cartName);

        // Each till prices its own shop's line and not the other's, because each fetch is scoped: the admin till the 2 x 100
        // in-house line, the vendor till the 3 x 40 seller line. The other product is simply not found by that panel.
        $expected = $till === self::ADMIN_TILL
            ? ['countItem' => 1, 'totalQuantity' => 2, 'subtotal' => 200.0]
            : ['countItem' => 1, 'totalQuantity' => 3, 'subtotal' => 120.0];

        $this->assertSame($expected['countItem'], $priced['countItem']);
        $this->assertSame($expected['subtotal'], (float) $priced['subtotal']);
        $this->assertCount($expected['countItem'], $priced['cartItemValue']);
    }

    #[DataProvider('theScreenCopies')]
    public function test_each_copy_answers_the_whole_shape_the_screens_read(string $controller, string $till): void
    {
        // One line this panel may actually sell, so the shape is read off a priced answer rather than an empty one: three
        // units at 40 at the vendor till, two at 100 at the admin's.
        $onTheCounter = $till === self::ADMIN_TILL ? [self::ADMIN_PRODUCT => 2] : [self::VENDOR_PRODUCT => 3];
        $money = $till === self::ADMIN_TILL ? 200.0 : 120.0;
        $cartName = $this->cartOnTheCounter($onTheCounter);

        $priced = $this->priceTheCounterWith($controller, $till, $cartName);

        foreach ([
            'countItem', 'total', 'subtotal', 'totalTax', 'discountOnProduct', 'productSubtotal', 'cartItemValue',
            'couponDiscount', 'extraDiscount', 'customerOnHold',
        ] as $key) {
            $this->assertArrayHasKey($key, $priced, 'a screen reads ' . $key . ' off this answer');
        }

        $this->assertSame(1, $priced['countItem']);
        $this->assertSame($money, (float) $priced['subtotal']);
        $this->assertSame($money, (float) $priced['productSubtotal']);
        $this->assertSame(0.0, (float) $priced['totalTax']);
        $this->assertSame(0.0, (float) $priced['discountOnProduct']);
        $this->assertSame($money, (float) $priced['total']);
        $this->assertFalse($priced['customerOnHold']);
    }

    /** The copies of one panel answer the same cart identically, which is what makes them one calculation and not several. */
    public function test_the_copies_of_each_panel_agree_to_the_last_figure(): void
    {
        foreach ([self::ADMIN_TILL, self::VENDOR_TILL] as $till) {
            $answers = [];

            foreach (self::theScreenCopies() as $name => [$controller, $copysTill]) {
                if ($copysTill !== $till) {
                    continue;
                }

                $cartName = $this->cartOnTheCounter([self::ADMIN_PRODUCT => 2, self::VENDOR_PRODUCT => 3]);
                $priced = $this->priceTheCounterWith($controller, $till, $cartName);
                unset($priced['cartItemValue']);
                $answers[$name] = $priced;
            }

            $this->assertCount(2, $answers);
            $this->assertSame(
                [reset($answers)],
                array_values(array_unique($answers, SORT_REGULAR)),
                'the copies of the ' . $till . ' till priced one cart differently',
            );
        }
    }

    /** An empty counter is priced too, and every figure is zero rather than absent: the screens divide and format these. */
    #[DataProvider('theScreenCopies')]
    public function test_an_empty_counter_is_priced_as_nothing_and_not_as_absent(string $controller, string $till): void
    {
        $cartName = $this->cartOnTheCounter([]);

        $priced = $this->priceTheCounterWith($controller, $till, $cartName);

        $this->assertSame(0, $priced['countItem']);
        $this->assertSame(0.0, (float) $priced['subtotal']);
        $this->assertSame(0.0, (float) $priced['total']);
        $this->assertSame([], $priced['cartItemValue']);
        $this->assertFalse($priced['customerOnHold']);
    }
}
