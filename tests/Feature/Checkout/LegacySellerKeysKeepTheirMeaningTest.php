<?php

namespace Tests\Feature\Checkout;

use App\Models\Order;
use App\Utils\OrderManager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Address\ApiAddressTestCase;

/**
 * D1-04: `seller_id`, `seller_is` and `shop_id` keep their legacy meaning on carts, orders and ledgers -- in-house is seller 1 with
 * `seller_is` 'admin', and a vendor's row carries that vendor's own user id with `seller_is` 'seller'.
 *
 * This is the foundation rule of the whole storefront design, written into DECISIONS.md as "do not repurpose shop_id or seller_id for
 * a country storefront": a market, a legal entity, a warehouse and a sales-channel account each get a key of their own precisely so
 * that these three columns can go on meaning what they have always meant. Every later criterion that says "a separate column from
 * seller_id" is only true while that is so.
 *
 * And it was held by nothing. The card's own tests line said `no pinning test`, and three words of the rule -- which value means
 * in-house, where a vendor's id comes from, and which shop a ledger row names -- lived in `CartManager::add_to_cart`,
 * `OrderManager::getOrderAddData` and `OrderManager::getWalletManageOnOrderStatusChange` as expressions nobody had ever asserted.
 *
 * A characterisation test. It changes nothing and claims nothing about what the keys SHOULD be; it pins what they are, through the
 * real routes a customer uses, so the first change that repurposes one of them fails here.
 */
class LegacySellerKeysKeepTheirMeaningTest extends ApiAddressTestCase
{
    private const ADD_TO_CART = '/api/v1/cart/add';

    private const PLACE_COD_ORDER = '/api/v1/customer/order/place';

    /** The in-house product: `added_by` 'admin', and the rule turns that into seller 1 whatever `user_id` says. */
    private const IN_HOUSE_PRODUCT = 1;

    private const VENDOR_PRODUCT = 2;

    /** The vendor's own user id, deliberately not 1, so "in-house is seller 1" cannot pass by coincidence. */
    private const VENDOR = 7;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createOrderPipelineTables();
        $this->givenAnInHouseShopAndAVendorWithAShop();
    }

    public function test_an_in_house_product_added_to_the_cart_is_seller_one_and_admin(): void
    {
        $customer = $this->makeCustomer();

        $this->addToCart($customer, product: self::IN_HOUSE_PRODUCT);

        $row = DB::table('carts')->where('customer_id', $customer->id)->sole();
        $this->assertSame([1, 'admin'], [(int) $row->seller_id, $row->seller_is], 'the in-house seller is 1 and admin, whatever the product row says');
    }

    public function test_a_vendors_product_added_to_the_cart_carries_that_vendors_own_id_and_seller(): void
    {
        $customer = $this->makeCustomer();

        $this->addToCart($customer, product: self::VENDOR_PRODUCT);

        $row = DB::table('carts')->where('customer_id', $customer->id)->sole();
        $this->assertSame([self::VENDOR, 'seller'], [(int) $row->seller_id, $row->seller_is], 'a vendor\'s id is the product\'s user_id and seller_is is seller');
    }

    public function test_an_in_house_order_and_its_line_carry_seller_one_and_admin(): void
    {
        [, $orderId] = $this->placeAnOrderOf(product: self::IN_HOUSE_PRODUCT);

        $order = DB::table('orders')->where('id', $orderId)->sole();
        $this->assertSame([1, 'admin'], [(int) $order->seller_id, $order->seller_is]);
        $this->assertSame([1], DB::table('order_details')->where('order_id', $orderId)->pluck('seller_id')->map(fn ($id) => (int) $id)->all());
    }

    public function test_a_vendors_order_and_its_line_carry_that_vendors_id_and_seller(): void
    {
        [, $orderId] = $this->placeAnOrderOf(product: self::VENDOR_PRODUCT);

        $order = DB::table('orders')->where('id', $orderId)->sole();
        $this->assertSame([self::VENDOR, 'seller'], [(int) $order->seller_id, $order->seller_is]);
        $this->assertSame([self::VENDOR], DB::table('order_details')->where('order_id', $orderId)->pluck('seller_id')->map(fn ($id) => (int) $id)->all());
    }

    /**
     * The ledger, which is where `shop_id` appears at all: `order_transactions` is the only one of the three tables this criterion
     * names that carries it, and it is resolved from `seller_is` -- the in-house shop for 'admin', and the shop OF THAT SELLER for
     * 'seller'. Two orders, so the two branches of that resolution are both driven; a single-branch test would pass on a writer that
     * always named the in-house shop.
     *
     * The writer is called below the route, as the delivery routes themselves are another axis's, and it is the same entry point the
     * seller and delivery-man APIs reach when an order is marked delivered.
     */
    public function test_the_ledger_row_names_the_in_house_shop_for_an_in_house_order_and_the_vendors_own_shop_for_a_vendors(): void
    {
        $inHouseShop = (int) DB::table('shops')->where('author_type', 'admin')->value('id');
        $vendorShop = (int) DB::table('shops')->where(['author_type' => 'vendor', 'seller_id' => self::VENDOR])->value('id');
        $this->assertNotSame($inHouseShop, $vendorShop, 'the two shops have to be different rows for this case to say anything');

        foreach ([[self::IN_HOUSE_PRODUCT, 1, 'admin', $inHouseShop], [self::VENDOR_PRODUCT, self::VENDOR, 'seller', $vendorShop]] as [$product, $seller, $sellerIs, $shop]) {
            [, $orderId] = $this->placeAnOrderOf(product: $product);
            $this->markDelivered($orderId);

            OrderManager::getWalletManageOnOrderStatusChange(Order::findOrFail($orderId), 'admin');

            $ledger = DB::table('order_transactions')->where('order_id', $orderId)->sole();
            $this->assertSame([$seller, $sellerIs, $shop], [(int) $ledger->seller_id, $ledger->seller_is, (int) $ledger->shop_id], "the ledger row of the {$sellerIs} order");
        }
    }

    /** @return array{0: \App\Models\User, 1: int} the customer and the id of the order they placed */
    private function placeAnOrderOf(int $product): array
    {
        $customer = $this->makeCustomer();
        $this->addToCart($customer, product: $product);

        $this->asCustomer($customer)->getJson(self::PLACE_COD_ORDER)->assertOk();

        return [$customer, (int) DB::table('orders')->where('customer_id', $customer->id)->value('id')];
    }

    private function addToCart(\App\Models\User $customer, int $product): void
    {
        $this->asCustomer($customer)->postJson(self::ADD_TO_CART, ['id' => $product, 'quantity' => 1])->assertOk();
    }

    private function markDelivered(int $orderId): void
    {
        DB::table('orders')->where('id', $orderId)->update(['order_status' => 'delivered', 'payment_status' => 'paid']);
        DB::table('order_details')->where('order_id', $orderId)->update(['delivery_status' => 'delivered', 'payment_status' => 'paid']);
    }

    /**
     * The two shops the ledger resolves between, and a vendor product beside the in-house one.
     *
     * `CartManager::add_to_cart` reads the shop NAME of a vendor's product, so a vendor with no shop row is a null dereference rather
     * than a failed assertion -- which is itself worth knowing and is why the row is created here rather than left out.
     */
    private function givenAnInHouseShopAndAVendorWithAShop(): void
    {
        // `choice_options` and `colors` are columns production's `products` has and this suite's fixture does not: the real
        // add-to-cart route decodes `choice_options` with `foreach` and reads `colors` for a variation, so a cart added through the
        // route -- rather than inserted by a fixture, as every other test of this world does it -- needs them. Added here rather than
        // in the shared trait, which the whole address and order-placement suite builds on.
        Schema::table('products', function (Blueprint $table): void {
            $table->longText('choice_options')->nullable();
            $table->longText('colors')->nullable();
        });

        // The same reason on the other side of the write: the real writer names nine more columns of `carts` than the fixture
        // declares, because every other test of this world inserts the cart row itself.
        Schema::table('carts', function (Blueprint $table): void {
            $table->string('color')->nullable();
            $table->longText('choices')->nullable();
            $table->longText('variations')->nullable();
            $table->string('slug')->nullable();
            $table->string('name')->nullable();
            $table->string('thumbnail')->nullable();
            $table->longText('shop_info')->nullable();
        });

        // The earnings writer books a seller's share into `seller_wallets`, which this world does not build; the shape is the one
        // `BuildsOrderMoneyRowCurrency` already declares, at the precision the migrations give those columns.
        if (!Schema::hasTable('seller_wallets')) {
            Schema::create('seller_wallets', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('seller_id')->nullable();
                $table->decimal('withdrawn', 40, 20)->default(0);
                $table->decimal('commission_given', 40, 20)->default(0);
                $table->decimal('total_earning', 40, 20)->default(0);
                $table->decimal('pending_withdraw', 40, 20)->default(0);
                $table->decimal('delivery_charge_earned', 40, 20)->default(0);
                $table->decimal('collected_cash', 40, 20)->default(0);
                $table->decimal('total_tax_collected', 40, 20)->default(0);
                $table->timestamps();
            });
        }
        DB::table('admin_wallets')->insertOrIgnore(['id' => 1, 'admin_id' => 1, 'created_at' => now(), 'updated_at' => now()]);

        DB::table('sellers')->insert(['id' => self::VENDOR, 'f_name' => 'Al Nahdi', 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('shops')->insert(['seller_id' => self::VENDOR, 'author_type' => 'vendor', 'name' => 'Al Nahdi Pharmacy', 'created_at' => now(), 'updated_at' => now()]);

        DB::table('products')->insert([
            // `user_id` 9 on the in-house product deliberately: the rule is that `added_by` 'admin' means seller 1 WHATEVER the
            // product's own user id is, and a product whose user id were already 1 could not tell the two readings apart.
            ['id' => self::IN_HOUSE_PRODUCT, 'name' => 'In-house paracetamol', 'added_by' => 'admin', 'user_id' => 9, 'unit_price' => 100, 'current_stock' => 10, 'choice_options' => '[]', 'colors' => '[]', 'variation' => '[]', 'product_type' => 'physical'],
            ['id' => self::VENDOR_PRODUCT, 'name' => 'Vendor paracetamol', 'added_by' => 'seller', 'user_id' => self::VENDOR, 'unit_price' => 100, 'current_stock' => 10, 'choice_options' => '[]', 'colors' => '[]', 'variation' => '[]', 'product_type' => 'physical'],
        ]);
    }
}
