<?php

namespace Tests\Feature\Dashboard;

use App\Services\Dashboard\TheFirstOfTheirKind;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\SellsInSeveralCurrencies;
use Tests\TestCase;

/** The hall of the dashboard orders by what is counted. A shop that sells in a currency with large figures does not stand before one that sold more. */
class TheFirstOfTheirKindTest extends TestCase
{
    use SellsInSeveralCurrencies;

    private int $orders = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildASellerSellingInAnyCurrency();
        foreach (['refund_statuses', 'seller_wallets', 'translations', 'reviews'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::create('refund_statuses', static function (Blueprint $table): void {
            $table->id();
            $table->string('status')->nullable();
        });
        Schema::create('seller_wallets', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('seller_id');
            $table->decimal('total_earning', 40, 20)->default(0);
            $table->timestamps();
        });
        if (!Schema::hasColumn('order_details', 'refund_request')) {
            Schema::table('order_details', static fn (Blueprint $table) => $table->integer('refund_request')->default(0));
        }
        Schema::table('products', static function (Blueprint $table): void {
            $table->string('added_by')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->boolean('request_status')->default(1);
        });
        Schema::create('translations', static function (Blueprint $table): void {
            $table->id();
            $table->string('translationable_type');
            $table->unsignedBigInteger('translationable_id');
            $table->string('locale');
            $table->string('key')->nullable();
            $table->longText('value');
        });
        Schema::create('reviews', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('delivery_man_id')->nullable();
            $table->boolean('status')->default(true);
        });
    }

    protected function tearDown(): void
    {
        foreach (['refund_statuses', 'seller_wallets', 'translations', 'reviews'] as $table) {
            Schema::dropIfExists($table);
        }
        $this->tearDownTheSellerSellingInAnyCurrency();

        parent::tearDown();
    }

    public function test_the_products_stand_in_the_order_of_the_pieces_that_were_delivered(): void
    {
        $this->aProduct(id: 1, addedBy: 'admin');
        $this->aProduct(id: 2, addedBy: 'admin');
        $this->aProduct(id: 3, addedBy: 'seller');
        $this->sells(product: 1, pieces: 2, price: 900);
        $this->sells(product: 2, pieces: 3, price: 10);
        $this->sells(product: 2, pieces: 1, price: 10, discount: 5);
        $this->sells(product: 2, pieces: 50, price: 10, status: 'pending');
        $this->sells(product: 3, pieces: 9, price: 10);

        $first = app(TheFirstOfTheirKind::class)->productsBySoldPieces(addedBy: 'admin', many: 5);

        $this->assertSame([[2, 4, 35], [1, 2, 1800]], $first->map(static fn ($product): array => [$product->id, (int) $product->total_qty_sold, (int) $product->totalSoldAmount])->all());
        $this->assertSame([3], app(TheFirstOfTheirKind::class)->productsBySoldPieces(addedBy: 'seller', many: 5)->modelKeys());
        $this->assertSame([2], app(TheFirstOfTheirKind::class)->productsBySoldPieces(addedBy: 'admin', many: 1)->modelKeys());
    }

    public function test_a_product_of_a_shop_that_is_not_allowed_to_be_sold_and_one_that_wholly_came_back_do_not_stand_there(): void
    {
        DB::table('refund_statuses')->insert(['id' => 2, 'status' => 'approved']);
        $this->aProduct(id: 1, addedBy: 'seller', isAllowed: false);
        $this->aProduct(id: 2, addedBy: 'seller');
        $this->aProduct(id: 3, addedBy: 'seller');
        $this->sells(product: 1, pieces: 9, price: 10);
        $this->sells(product: 2, pieces: 7, price: 10, refund: 2);
        $this->sells(product: 3, pieces: 1, price: 10);

        $this->assertSame([3], app(TheFirstOfTheirKind::class)->productsBySoldPieces(addedBy: 'seller', many: 5)->modelKeys());
    }

    public function test_the_shops_stand_in_the_order_of_their_orders_and_not_of_sums_in_different_currencies(): void
    {
        $other = (int) DB::table('sellers')->where('id', '!=', self::SELLER)->min('id');
        DB::table('seller_wallets')->insert([['seller_id' => self::SELLER, 'total_earning' => 90000000], ['seller_id' => $other, 'total_earning' => 40]]);
        $this->aDeliveredSale(orderId: 901, amount: 90000000, currency: 'SYP', on: Carbon::now());
        $this->aDeliveredSale(orderId: 902, amount: 20, currency: 'KWD', on: Carbon::now(), sellerId: $other);
        $this->aDeliveredSale(orderId: 903, amount: 20, currency: 'KWD', on: Carbon::now(), sellerId: $other);

        $first = app(TheFirstOfTheirKind::class)->shopsByTheirOrders(many: 6);

        $this->assertSame([[$other, 2], [self::SELLER, 1]], $first->map(static fn ($wallet): array => [(int) $wallet->seller_id, (int) $wallet->orders_count])->all());
    }

    private function aProduct(int $id, string $addedBy, bool $isAllowed = true): void
    {
        DB::table('products')->insert(['id' => $id, 'added_by' => $addedBy, 'user_id' => 1, 'name' => "Product $id", 'request_status' => (int) $isAllowed]);
    }

    private function sells(int $product, int $pieces, float $price, float $discount = 0, string $status = 'delivered', int $refund = 0): void
    {
        $order = ++$this->orders;
        $this->aDeliveredSale(orderId: $order, amount: $price * $pieces, currency: 'SAR', on: Carbon::now());
        DB::table('order_details')->where('order_id', $order)->update(['product_id' => $product, 'qty' => $pieces, 'price' => $price, 'discount' => $discount, 'delivery_status' => $status, 'refund_request' => $refund]);
    }
}
