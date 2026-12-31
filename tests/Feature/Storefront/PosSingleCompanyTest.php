<?php

namespace Tests\Feature\Storefront;

use App\Enums\SessionKey;
use App\Exceptions\OrderMixesSellingCompaniesException;
use App\Http\Controllers\Admin\POS\POSOrderController as AdminPOSOrderController;
use App\Http\Controllers\RestAPI\v3\seller\POSController as SellerPOSController;
use App\Http\Controllers\Vendor\POS\POSOrderController as VendorPOSOrderController;
use App\Models\Seller;
use App\Services\Storefront\StorefrontCatalog;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsStorefrontCart;
use Tests\Support\BuildsStorefrontCatalog;
use Tests\Support\BuildsWhatAHandedOverSaleBooks;

/**
 * A point-of-sale checkout is a checkout: one order names one country and one selling company there too (D1-02). The three tills bypass
 * OrderManager::generateOrder — the admin screen and the vendor screen build an order from a session cart, the seller app's till builds one
 * from a request payload — so each asks the same rule, off the products it has already loaded to price the sale, before it takes any stock
 * or writes any row.
 *
 * Saudi Arabia never meets it: one country in, one order out, and the same number of queries as before.
 */
class PosSingleCompanyTest extends ApiAddressTestCase
{
    use BuildsStorefrontCart;
    use BuildsStorefrontCatalog;
    use BuildsWhatAHandedOverSaleBooks;

    private const SELLER_ID = 5;

    private const WALLET_BALANCE = 1000;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildStorefrontCartWorld();
        $this->createWhatAHandedOverSaleBooks();
        $this->seedTwoCountries();
        $this->ownTheProductsBy(self::SELLER_ID);
    }

    /**
     * Each till sells the goods of its OWN shop, and no row can belong to two shops at once, so the fixture's two rows are re-owned for
     * the till a case is about.
     *
     * The vendor panel filters the session cart by `added_by = seller, seller_id = <the vendor>` and the seller app's till reads every
     * line through `Product::ofSeller`, so this is what those two are driven over. The ADMIN till used to filter nothing and sold the
     * same rows either way; it asks `TillProductScope::of(Admin)` now -- `added_by = in_house` -- so a case that drives it calls
     * {@see ownTheProductsInHouse()} first. Without that the admin till refuses every sale for want of ownership, which is a refusal of
     * its own: it would hide the rule these cases are about, and it would make the two-country cases pass for the wrong reason.
     */
    private function ownTheProductsBy(int $sellerId): void
    {
        DB::table('products')->whereIn('id', [1, 2])->update(['added_by' => 'seller', 'user_id' => $sellerId]);
    }

    /** The in-house shop's goods: what the admin till may sell, and what the customer's own checkout reads. */
    private function ownTheProductsInHouse(): void
    {
        DB::table('products')->whereIn('id', [1, 2])->update(['added_by' => 'admin', 'user_id' => 1]);
    }

    // ---- the three tills ---------------------------------------------------------------------------------

    /** A line of the seller app's till payload: the shape its cart screen sends for one unit of a product, or for as many as asked for. */
    private function payloadLine(int $productId, float $price, int $quantity = 1): array
    {
        return [
            'id' => $productId, 'quantity' => $quantity, 'variant' => null, 'price' => $price, 'discounted_price' => $price,
            'discount' => 0, 'applied_tax_amount' => 0, 'coupon_discount' => 0, 'extra_discount' => 0, 'variation' => [],
        ];
    }

    /** A line of a panel till's session cart, as CartService::addCartDataOnSession writes it. */
    private function sessionLine(int $productId, string $name, float $price, int $customerId = 0): array
    {
        return [
            'id' => $productId, 'customerId' => $customerId, 'customerOnHold' => false, 'quantity' => 1, 'price' => $price, 'name' => $name,
            'productType' => 'physical', 'image' => 'x.png', 'discount' => 0, 'variant' => '', 'variations' => [],
        ];
    }

    /**
     * Which customer the till is ringing up: a walk-in by default, or the saved customer whose wallet pays, which is the only session key
     * CartService::getUserId() reads an id out of.
     *
     * @param list<array<string, mixed>> $lines
     */
    private function tillHolds(array $lines, string $tillCustomer = 'walking-customer-1'): void
    {
        session([SessionKey::CURRENT_USER => $tillCustomer]);
        session([$tillCustomer => $lines]);
    }

    private function sellerRequest(array $input): Request
    {
        $request = Request::create('/api/v3/seller/pos/place-order', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json'], (string) json_encode($input));
        $request['seller'] = (new Seller())->forceFill(['id' => self::SELLER_ID]);

        return $request;
    }

    /** @param list<array<string, mixed>> $lines */
    private function sellAtTheAdminTill(array $lines, float $amount, string $paymentType = 'cash', string $tillCustomer = 'walking-customer-1')
    {
        $this->tillHolds($lines, $tillCustomer);
        $this->signInAtTheTillOf(tillClass: AdminPOSOrderController::class, sellerId: self::SELLER_ID);

        return app(AdminPOSOrderController::class)->placeOrder(Request::create('/admin/pos/order-place', 'POST', [
            'amount' => $amount, 'fulfillment' => 'instant', 'type' => $paymentType, 'paid_amount' => $amount,
        ]));
    }

    /** @param list<array<string, mixed>> $lines */
    private function sellAtTheVendorTill(array $lines, float $amount, string $paymentType = 'cash', string $tillCustomer = 'walking-customer-1')
    {
        $this->tillHolds($lines, $tillCustomer);
        $this->actingAs((new Seller())->forceFill(['id' => self::SELLER_ID, 'f_name' => 'Vendor']), 'seller');

        return app(VendorPOSOrderController::class)->placeOrder(Request::create('/vendor/pos/order-place', 'POST', [
            'amount' => $amount, 'fulfillment' => 'instant', 'type' => $paymentType, 'paid_amount' => $amount,
        ]));
    }

    /** @param list<array<string, mixed>> $lines */
    private function sellAtTheSellerAppTill(array $lines, float $amount, string $paymentMethod = 'cash', int $customerId = 0)
    {
        return app(SellerPOSController::class)->place_order($this->sellerRequest([
            'customer_id' => $customerId, 'cart' => [], 'modified_cart' => $lines, 'fulfillment' => 'instant',
            'payment_method' => $paymentMethod, 'paid_amount' => $amount,
        ]));
    }

    // ---- what landed -------------------------------------------------------------------------------------

    /** @return array<int, list<int>> order id => the product ids its lines name */
    private function ordersWithTheirLines(): array
    {
        $lines = [];
        foreach (DB::table('order_details')->orderBy('id')->get() as $line) {
            $lines[(int) $line->order_id][] = (int) $line->product_id;
        }

        return $lines;
    }

    /** @return list<string> the kinds of toast the till asked the screen to show */
    private function toastTypes(): array
    {
        return array_column(session('laravel-toaster-magic::messages', []), 'type');
    }

    /** @return array<int, int> product id => the stock it still has */
    private function stock(): array
    {
        return DB::table('products')->orderBy('id')->pluck('current_stock', 'id')->map(fn ($units) => (int) $units)->all();
    }

    private function nothingWasSold(): void
    {
        $this->assertSame([], $this->ordersWithTheirLines(), 'no order and no order line was written');
        $this->assertSame(0, DB::table('orders')->count(), 'no order row');
        $this->assertSame([1 => 10, 2 => 4], $this->stock(), 'and no stock was taken');
    }

    private function addTheSellingCompanyColumn(): void
    {
        Schema::table('products', fn (Blueprint $table) => $table->unsignedBigInteger(StorefrontCatalog::ENTITY_COLUMN)->nullable());
        StorefrontCatalog::flush();
    }

    // ---- a sale paid from the customer's wallet ----------------------------------------------------------

    /** A saved customer with money in their wallet, and the ledger the debit is written to. @return int their id */
    private function customerWithAFullWallet(): int
    {
        if (!Schema::hasTable('wallet_transactions')) {
            Schema::create('wallet_transactions', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id');
                $table->string('transaction_id')->nullable();
                $table->string('reference')->nullable();
                $table->string('transaction_type')->nullable();
                $table->string('payment_method')->nullable();
                $table->decimal('credit', 24, 2)->default(0);
                $table->decimal('debit', 24, 2)->default(0);
                $table->decimal('balance', 24, 2)->default(0);
                $table->decimal('admin_bonus', 24, 2)->default(0);
                $table->timestamps();
            });
        }
        DB::table('business_settings')->insert(['type' => 'wallet_status', 'value' => '1']);

        return (int) $this->makeCustomer(['wallet_balance' => self::WALLET_BALANCE])->id;
    }

    /** @return array{balance: string, debits: int} what the customer's wallet says after the sale */
    private function wallet(int $customerId): array
    {
        return [
            'balance' => number_format((float) DB::table('users')->where('id', $customerId)->value('wallet_balance'), 2, '.', ''),
            'debits' => DB::table('wallet_transactions')->where('user_id', $customerId)->count(),
        ];
    }

    private function walletIsUntouched(int $customerId): void
    {
        $this->assertSame(
            ['balance' => '1000.00', 'debits' => 0],
            $this->wallet($customerId),
            'a refused sale takes no money and writes no wallet transaction',
        );
    }

    // ---- a till holding two countries sells neither ------------------------------------------------------

    public function test_the_admin_till_refuses_a_sale_of_two_countries_before_it_takes_anything(): void
    {
        $this->ownTheProductsInHouse();

        $response = $this->sellAtTheAdminTill([$this->sessionLine(1, 'Paracetamol SA', 100), $this->sessionLine(2, 'Paracetamol AE', 250)], 350);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(['error'], $this->toastTypes());
        $this->nothingWasSold();
        $this->assertCount(2, session('walking-customer-1'), 'the till still holds what the operator scanned');
    }

    public function test_the_vendor_till_refuses_a_sale_of_two_countries_before_it_takes_anything(): void
    {
        $response = $this->sellAtTheVendorTill([$this->sessionLine(1, 'Paracetamol SA', 100), $this->sessionLine(2, 'Paracetamol AE', 250)], 350);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(['error'], $this->toastTypes());
        $this->nothingWasSold();
        $this->assertCount(2, session('walking-customer-1'), 'the till still holds what the operator scanned');
    }

    public function test_the_seller_app_till_refuses_a_sale_of_two_countries_before_it_takes_anything(): void
    {
        $lines = [$this->payloadLine(1, 100), $this->payloadLine(2, 250)];

        try {
            $this->sellAtTheSellerAppTill($lines, 350);
            $this->fail('the sale was not refused');
        } catch (OrderMixesSellingCompaniesException $refusal) {
            $this->assertSame(['storefront_country=SA', 'storefront_country=AE'], $refusal->sellingScopes);
        }

        $this->nothingWasSold();
    }

    public function test_the_refusal_the_seller_app_reads_is_the_json_one_the_customer_api_already_answers(): void
    {
        $refusal = new OrderMixesSellingCompaniesException(sellingScopes: ['storefront_country=SA', 'storefront_country=AE']);

        $response = $refusal->render(Request::create('/api/v3/seller/pos/place-order', 'POST'));

        $this->assertSame(422, $response->getStatusCode());
        $this->assertSame(
            ['code' => 'order_mixes_selling_companies', 'message' => translate('Product_is_unavailable')],
            json_decode((string) $response->getContent(), true),
        );
    }

    // ---- the company half, the day products carry one ----------------------------------------------------

    public function test_two_saudi_products_of_two_selling_companies_are_refused_at_every_till_once_products_carry_one(): void
    {
        DB::table('products')->where('id', 2)->update(['storefront_country' => 'SA']);
        $this->addTheSellingCompanyColumn();
        DB::table('products')->where('id', 1)->update([StorefrontCatalog::ENTITY_COLUMN => 1]);
        DB::table('products')->where('id', 2)->update([StorefrontCatalog::ENTITY_COLUMN => 2]);

        $this->ownTheProductsInHouse();
        $this->sellAtTheAdminTill([$this->sessionLine(1, 'One company', 100), $this->sessionLine(2, 'Another company', 250)], 350);
        $this->assertSame(['error'], $this->toastTypes());

        $this->ownTheProductsBy(self::SELLER_ID);
        $this->expectException(OrderMixesSellingCompaniesException::class);
        $this->sellAtTheSellerAppTill([$this->payloadLine(1, 100), $this->payloadLine(2, 250)], 350);
    }

    public function test_before_the_country_migration_has_run_no_till_refuses_anything(): void
    {
        $this->removeStorefrontCountryColumn();
        StorefrontCatalog::flush();

        $response = $this->sellAtTheSellerAppTill([$this->payloadLine(1, 100), $this->payloadLine(2, 250)], 350);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame([100001 => [1, 2]], $this->ordersWithTheirLines(), 'the database the platform has today is not judged');
    }

    // ---- Saudi Arabia is unchanged -----------------------------------------------------------------------

    public function test_one_saudi_line_is_still_sold_at_every_till_for_the_same_money(): void
    {
        $this->ownTheProductsInHouse();
        $this->sellAtTheAdminTill([$this->sessionLine(1, 'Paracetamol SA', 100)], 100);
        $this->ownTheProductsBy(self::SELLER_ID);
        $this->sellAtTheVendorTill([$this->sessionLine(1, 'Paracetamol SA', 100)], 100);
        $this->sellAtTheSellerAppTill([$this->payloadLine(1, 100)], 100);

        $this->assertSame(['success', 'success'], $this->toastTypes(), 'both screens reported the sale and neither complained');
        $this->assertSame([100001 => [1], 100002 => [1], 100003 => [1]], $this->ordersWithTheirLines());
        $this->assertSame(
            ['100.00', '100.00', '100.00'],
            DB::table('orders')->orderBy('id')->get()->map(fn ($order) => number_format((float) $order->order_amount, 2, '.', ''))->all(),
        );
        $this->assertSame([1 => 7, 2 => 4], $this->stock(), 'three units of the Saudi product left the shelf and nothing else moved');
    }

    /** The queries one sale makes, off the one listener the test registered. */
    private function countingQueries(int &$queries, callable $sale): int
    {
        $before = $queries;
        $sale();

        return $queries - $before;
    }

    /**
     * A read-only question to the database about its own schema, which is not work the sale does on the data and is not counted.
     *
     * The two engines ask it differently and in a different number of statements -- SQLite needs pragma_table_xinfo and a read of
     * sqlite_master where MariaDB reads information_schema once -- so counting them would make this test's figures per engine for a
     * reason that has nothing to do with the sale.
     */
    private static function isASchemaQuestion(string $sql): bool
    {
        return preg_match('/sqlite_master|pragma_|information_schema|^\s*show (columns|tables|full columns)/i', $sql) === 1;
    }

    /**
     * The guard reads nothing: it is handed the products the till has already loaded to price the sale. These are the figures a one-line
     * Saudi sale costs each till on this head, measured on both engines with the fixture's two rows owned by the seller the vendor and
     * seller-app tills are signed in as. They are higher than the figures this test first pinned (15, 15, 19) because the sale itself reads
     * more than it did then -- the ownership filter the two tills now apply, the inventory and tax lanes that landed since -- and not
     * because the rule asks a question of the database. A rise here is a sale that reads more, which is worth looking at; the rule is not
     * where it comes from.
     *
     * **Last moved by D1-307, and this is what that cost and bought.** 26/26/25 became 26/25/26:
     *
     *   - the SELLER APP's till is up one, because it stopped picking its order id with
     *     `100000 + Order::all()->count() + 1` and started asking `OrderManager::generateNewOrderID()` like the other two. One statement
     *     for a locking read, against a count that loaded EVERY order row of the platform into memory to learn one number and handed out
     *     an id below the highest whenever the ids had a gap in them. A worse figure here for a far better sale.
     *   - the VENDOR till is down one, because that picker now reads with the query builder instead of through `OrderDetail`, which
     *     eager-loads `storage` and was fetching a relation nobody looks at. The same change is why the seller app is up one and not two.
     *
     * So a rise is still worth looking at, and this one was looked at: it is a query traded for not reading a table.
     *
     * **Re-measured when the ADMIN till's goods became the in-house shop's,** which is what its own screens offer and what
     * `TillProductScope::of(Admin)` asks for. 26/25/26 became 25/26/26, and the two figures that moved are not a like-for-like
     * comparison: the earlier ones were measured with the admin till selling a SELLER's product, which it no longer may, so what is
     * pinned here now is the first measurement of each till selling what it is allowed to sell.
     *
     * What the admin's sale does NOT do, measured by listing both sales' statements side by side: `select * from sellers`. An in-house
     * sale has no seller to look up, and that is the admin's one query fewer. The vendor's sale carries that read and also
     * `select id from orders order by id desc limit 1`, the order-id picker's read, which costs a statement once the orders table has
     * a row in it -- the admin's order, written a moment earlier in the same case. The sum of the three is 77 either way.
     *
     * **25/26/26 became 26/26/26 on 2026-12-26 (F-045):** a till counts in the decimals of the store's currency and no longer in the number the operator typed, so
     * the first sale of a process asks once which currency that is. The two that follow it find the answer kept.
     *
     * **26/26/26 became 27/27/26 on 2026-12-28:** the event a sale of a panel leaves for the reports names its currency
     * (`Analytics::currency()`), which asks once for the currency's row. The till itself reads what it read.
     *
     * **27/27/26 became 28/28/30 on 2026-12-31:** a till that moves stock reads the product it moved once, so that the systems of its seller hear of the
     * new count (`TellTheSellersSystem`). A sale the seller's app hands over at the counter is closed as it is rung up (`GoodsHandedOver`), which reads
     * the order, starts the days of its return and writes one line of its history: three statements more, at that till alone.
     */
    public function test_one_saudi_line_costs_each_till_the_queries_it_costs_today(): void
    {
        $queries = 0;
        DB::listen(function (QueryExecuted $query) use (&$queries): void {
            if (!self::isASchemaQuestion($query->sql)) {
                $queries++;
            }
        });

        $this->ownTheProductsInHouse();
        $admin = $this->countingQueries($queries, fn () => $this->sellAtTheAdminTill([$this->sessionLine(1, 'Paracetamol SA', 100)], 100));
        $this->ownTheProductsBy(self::SELLER_ID);
        $vendor = $this->countingQueries($queries, fn () => $this->sellAtTheVendorTill([$this->sessionLine(1, 'Paracetamol SA', 100)], 100));
        $sellerApp = $this->countingQueries($queries, fn () => $this->sellAtTheSellerAppTill([$this->payloadLine(1, 100)], 100));

        $this->assertSame([28, 28, 30], [$admin, $vendor, $sellerApp], 'a till reads what this head reads, and the rule adds nothing to it');
    }

    // ---- the state the company backfill must pass through ------------------------------------------------

    /**
     * One country, one product carrying a company and one the backfill has not reached: the only state a migration that fills a column row
     * by row can ever be observed in. The two halves of the selling scope are compared apart, so the row that names no company neither
     * agrees nor disagrees about one and the sale is lawful. Reading the scope as one joined string refused it at every till.
     */
    public function test_a_half_backfilled_company_column_sells_at_every_till(): void
    {
        DB::table('products')->where('id', 2)->update(['storefront_country' => 'SA']);
        $this->addTheSellingCompanyColumn();
        DB::table('products')->where('id', 1)->update([StorefrontCatalog::ENTITY_COLUMN => 1]);

        $this->ownTheProductsInHouse();
        $this->sellAtTheAdminTill([$this->sessionLine(1, 'Backfilled', 100), $this->sessionLine(2, 'Not yet reached', 250)], 350);
        $this->ownTheProductsBy(self::SELLER_ID);
        $this->sellAtTheVendorTill([$this->sessionLine(1, 'Backfilled', 100), $this->sessionLine(2, 'Not yet reached', 250)], 350);
        $this->sellAtTheSellerAppTill([$this->payloadLine(1, 100), $this->payloadLine(2, 250)], 350);

        $this->assertSame(['success', 'success'], $this->toastTypes(), 'neither screen refused the sale');
        $this->assertSame([100001 => [1, 2], 100002 => [1, 2], 100003 => [1, 2]], $this->ordersWithTheirLines());
    }

    /** The same half-backfilled state at the customer's own checkout, which is the one a shopper meets while the migration runs. */
    public function test_a_half_backfilled_company_column_checks_out_at_the_customer_api(): void
    {
        $this->ownTheProductsInHouse();
        $customer = $this->makeCustomer();
        DB::table('products')->where('id', 2)->update(['storefront_country' => 'SA']);
        $this->addTheSellingCompanyColumn();
        DB::table('products')->where('id', 1)->update([StorefrontCatalog::ENTITY_COLUMN => 1]);
        $this->cartRow($customer->id, 1, 100);
        $this->cartRow($customer->id, 2, 250);
        DB::table('cart_shippings')->insert(['cart_group_id' => 'group-' . $customer->id . 'c', 'shipping_method_id' => 1, 'shipping_cost' => 25]);

        $this->asCustomer($customer)->getJson('/api/v1/customer/order/place')->assertOk();

        $this->assertSame([100001 => [1, 2]], $this->ordersWithTheirLines());
    }

    // ---- a refused sale keeps nobody's money -------------------------------------------------------------

    public function test_the_admin_till_refusing_a_mixed_wallet_sale_leaves_the_wallet_alone(): void
    {
        $customerId = $this->customerWithAFullWallet();

        $this->ownTheProductsInHouse();
        $this->sellAtTheAdminTill(
            [$this->sessionLine(1, 'Paracetamol SA', 100, $customerId), $this->sessionLine(2, 'Paracetamol AE', 250, $customerId)],
            350, 'wallet', 'saved-customer-' . $customerId,
        );

        $this->assertSame(['error'], $this->toastTypes());
        $this->nothingWasSold();
        $this->walletIsUntouched($customerId);
    }

    public function test_the_vendor_till_refusing_a_mixed_wallet_sale_leaves_the_wallet_alone(): void
    {
        $customerId = $this->customerWithAFullWallet();

        $this->sellAtTheVendorTill(
            [$this->sessionLine(1, 'Paracetamol SA', 100, $customerId), $this->sessionLine(2, 'Paracetamol AE', 250, $customerId)],
            350, 'wallet', 'saved-customer-' . $customerId,
        );

        $this->assertSame(['error'], $this->toastTypes());
        $this->nothingWasSold();
        $this->walletIsUntouched($customerId);
    }

    public function test_the_seller_app_till_refusing_a_mixed_wallet_sale_leaves_the_wallet_alone(): void
    {
        $customerId = $this->customerWithAFullWallet();

        try {
            $this->sellAtTheSellerAppTill([$this->payloadLine(1, 100), $this->payloadLine(2, 250)], 350, 'wallet', $customerId);
            $this->fail('the sale was not refused');
        } catch (OrderMixesSellingCompaniesException) {
            $this->nothingWasSold();
            $this->walletIsUntouched($customerId);
        }
    }

    /**
     * The refusal this till has always had, and the reason the debit was moved rather than wrapped in a transaction: the out-of-stock line
     * sat behind the same debit, so the same money was lost without this rule being involved at all. One move closes both.
     */
    public function test_the_seller_app_till_refusing_an_out_of_stock_wallet_sale_leaves_the_wallet_alone(): void
    {
        $customerId = $this->customerWithAFullWallet();

        $response = $this->sellAtTheSellerAppTill([$this->payloadLine(1, 100, quantity: 99)], 100, 'wallet', $customerId);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertTrue($response->getData()->product_not_available, 'the till refused the line it cannot fill');
        $this->nothingWasSold();
        $this->walletIsUntouched($customerId);
    }

    public function test_a_lawful_wallet_sale_still_debits_the_customer_exactly_once(): void
    {
        $customerId = $this->customerWithAFullWallet();

        $this->ownTheProductsInHouse();
        $this->sellAtTheAdminTill([$this->sessionLine(1, 'Paracetamol SA', 100, $customerId)], 100, 'wallet', 'saved-customer-' . $customerId);

        $this->assertSame(['success'], $this->toastTypes());
        $this->assertSame([100001 => [1]], $this->ordersWithTheirLines());
        $this->assertSame(['balance' => '900.00', 'debits' => 1], $this->wallet($customerId));
        $this->assertSame(
            '100.00',
            number_format((float) DB::table('wallet_transactions')->where('user_id', $customerId)->value('debit'), 2, '.', ''),
            'debited the money the sale was rung up for, once',
        );
    }

    /**
     * A payload with no lines took the money and wrote an order row with no lines against it. This test was written when that was still
     * true and pinned it as a known defect, with the correction left for a reviewable change of its own; that change has since been made,
     * so what it pins now is the refusal. Nothing is written and nothing is charged, which is the only answer a sale of no products has.
     */
    public function test_a_wallet_payload_with_no_lines_is_refused_and_charges_nothing(): void
    {
        $customerId = $this->customerWithAFullWallet();

        $response = $this->sellAtTheSellerAppTill([], 100, 'wallet', $customerId);

        $this->assertTrue($response->getData()->product_not_available, 'a sale of no products is refused');
        $this->assertSame(0, DB::table('orders')->count(), 'no order row was written for it');
        $this->assertSame([], $this->ordersWithTheirLines());
        $this->walletIsUntouched($customerId);
    }
}
