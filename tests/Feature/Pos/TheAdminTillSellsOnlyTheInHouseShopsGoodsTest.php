<?php

namespace Tests\Feature\Pos;

use Illuminate\Support\Facades\DB;

/**
 * The admin till's shelf is the in-house shop's, and this is what it does with a product that is not.
 *
 * The till's own screens say in-house and nothing else: `Admin\POS\POSController::index` forces
 * `$filter['added_by'] = 'in_house'` and `getSearchedProductsView` filters the same, which
 * `ProductRepository::getListWithScope()` turns into `where added_by = 'admin'`. But the four reads that accept ONE named
 * product -- the add-to-cart, the quantity change, the variant price and the quick view -- shared an EMPTY scope, because
 * {@see \App\Services\Pos\TillProductScope}::whereOf() answered `[]` for the admin panel. That was never a decision: the
 * comment on it says it was derived from what the admin copies asked for, which was no filter at all.
 *
 * So a request naming a seller's product put it on the in-house counter, and the sale that followed was recorded as two
 * different shops' at once: `OrderService::getPOSOrderData()` writes `orders.seller_is = 'admin'` with the ADMIN's id,
 * while `OrderDetailsService::getPOSOrderDetailsData()` writes `order_details.seller_id = $product['user_id']`, the
 * seller's. The stock came off the seller's product either way.
 *
 * These statements were written while that was still true, and they are what the fix is measured by. What they do NOT
 * claim is that the seller was paid or not paid: a till sale writes no `order_transactions` row at all --
 * `OrderManager::getAddOrderTransactionsOnGenerateOrder()` is called only from `generateOrder()`, the web and API
 * checkout -- so no payout follows either panel's counter sale, and that is a different question from this one.
 */
class TheAdminTillSellsOnlyTheInHouseShopsGoodsTest extends PosTillTestCase
{
    private const IN_HOUSE = 941;

    private const THE_SELLERS = 942;

    public function test_the_in_house_shops_own_product_still_goes_on_the_counter(): void
    {
        $this->shelfProduct(id: self::IN_HOUSE, stock: 10, till: self::ADMIN_TILL, price: 100.0);

        $answer = $this->addToCartAtTill(self::ADMIN_TILL, ['id' => self::IN_HOUSE, 'quantity' => 1]);

        $this->assertSame(200, $answer['http']);
        $this->assertCount(1, array_filter((array) $answer['cart'], 'is_array'));
    }

    public function test_a_sellers_product_is_not_found_at_the_admin_till(): void
    {
        $this->shelfProduct(id: self::THE_SELLERS, stock: 10, till: self::VENDOR_TILL, price: 100.0);

        $answer = $this->addToCartAtTill(self::ADMIN_TILL, ['id' => self::THE_SELLERS, 'quantity' => 1]);

        $this->assertSame(404, $answer['http'], 'the admin till may not put a seller\'s product on its counter');
    }

    public function test_the_quick_view_of_a_sellers_product_is_not_found_at_the_admin_till(): void
    {
        $this->shelfProduct(id: self::THE_SELLERS, stock: 10, till: self::VENDOR_TILL, price: 100.0);

        $this->actingAtTill(self::ADMIN_TILL)
            ->getJson('/admin/pos/quick-view?product_id=' . self::THE_SELLERS)
            ->assertNotFound();
    }

    public function test_the_variant_price_of_a_sellers_product_is_not_found_at_the_admin_till(): void
    {
        $this->shelfProduct(id: self::THE_SELLERS, stock: 10, till: self::VENDOR_TILL, price: 100.0);

        $this->actingAtTill(self::ADMIN_TILL)
            ->postJson('/admin/pos/get-variant-price', ['id' => self::THE_SELLERS, 'quantity' => 1])
            ->assertNotFound();
    }

    public function test_a_quantity_change_for_a_sellers_product_is_not_found_at_the_admin_till(): void
    {
        $this->shelfProduct(id: self::THE_SELLERS, stock: 10, till: self::VENDOR_TILL, price: 100.0);
        $this->givenCartAtTill(self::ADMIN_TILL, [self::THE_SELLERS => ['quantity' => 1, 'price' => 100.0]]);

        $this->actingAtTill(self::ADMIN_TILL)
            ->postJson('/admin/pos/quantity-update', ['key' => self::THE_SELLERS, 'quantity' => 2])
            ->assertNotFound();
    }

    /**
     * The sale itself, which is where the two owners were visible: no line is written for a product this till may not
     * sell, and the seller's stock is untouched.
     */
    public function test_a_sale_at_the_admin_till_writes_no_line_for_a_sellers_product(): void
    {
        $this->shelfProduct(id: self::THE_SELLERS, stock: 10, till: self::VENDOR_TILL, price: 100.0);
        $this->givenCartAtTill(self::ADMIN_TILL, [self::THE_SELLERS => ['quantity' => 2, 'price' => 100.0]]);

        $this->placeSaleAtTill(self::ADMIN_TILL, amount: 200.0);

        $this->assertSame(0, DB::table('order_details')->where(['product_id' => self::THE_SELLERS])->count(),
            'no line of an in-house sale names a product the till may not sell');
        $this->assertSame(10, (int) DB::table('products')->where(['id' => self::THE_SELLERS])->value('current_stock'),
            'the seller\'s stock is not taken by the in-house till');
    }

    /** And what a lawful sale records: one owner, the in-house shop, on the order and on its line alike. */
    public function test_a_lawful_sale_records_the_in_house_shop_on_the_order_and_on_its_line(): void
    {
        $this->shelfProduct(id: self::IN_HOUSE, stock: 10, till: self::ADMIN_TILL, price: 100.0);
        $this->givenCartAtTill(self::ADMIN_TILL, [self::IN_HOUSE => ['quantity' => 2, 'price' => 100.0]]);

        $this->placeSaleAtTill(self::ADMIN_TILL, amount: 200.0);

        $order = DB::table('orders')->orderByDesc('id')->first();
        $this->assertSame('admin', $order->seller_is);
        $this->assertSame(0, (int) DB::table('order_details')->where(['order_id' => $order->id])->value('seller_id'),
            'the line of an in-house sale carries the in-house shop\'s own owner id, which is 0 on a product added by admin');
    }
}
