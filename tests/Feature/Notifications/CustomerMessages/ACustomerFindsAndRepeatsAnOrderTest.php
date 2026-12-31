<?php

namespace Tests\Feature\Notifications\CustomerMessages;

use App\Models\Order;
use App\Models\Review;
use App\Models\ShippingAddress;
use App\Models\User;
use App\Services\Address\DefaultAddress;
use App\Services\Orders\OrderHistory;
use App\Services\Reviews\BoughtHere;
use App\Services\Reviews\ReviewSort;
use App\Utils\OrderManager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsStorefrontCart;
use Tests\Support\BuildsStorefrontCatalog;

/** What a customer does with an order that is over: finds it, buys it again, and reads what others said of it. */
class ACustomerFindsAndRepeatsAnOrderTest extends ApiAddressTestCase
{
    use BuildsStorefrontCart;
    use BuildsStorefrontCatalog;

    private const PRODUCT = 1;
    private const ORDER = 512;

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildStorefrontCartWorld();
        $this->seedTwoCountries();
        $this->customer = $this->makeCustomer();
        $this->order(id: self::ORDER, state: 'delivered', wanted: 4);
    }

    private function order(int $id, string $state, int $wanted, int $product = self::PRODUCT, ?int $customer = null): void
    {
        DB::table('orders')->insert(['id' => $id, 'customer_id' => $customer ?? $this->customer->id, 'is_guest' => 0, 'seller_id' => 1, 'seller_is' => 'admin', 'payment_status' => 'paid',
            'order_status' => $state, 'order_amount' => 400, 'init_order_amount' => 400, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('order_details')->insert(['order_id' => $id, 'product_id' => $product, 'seller_id' => 1, 'qty' => $wanted, 'price' => 100, 'product_details' => json_encode(['name' => 'Face cream']), 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_an_order_again_takes_what_is_left_and_says_how_many(): void
    {
        DB::table('products')->where('id', self::PRODUCT)->update(['current_stock' => 3]);
        $this->actingAs($this->customer, 'customer');

        $answer = OrderManager::generateOrderAgain(Request::create('/', 'POST', ['order_id' => self::ORDER]));

        $this->assertSame(3, (int) DB::table('carts')->where('customer_id', $this->customer->id)->value('quantity'));
        $this->assertSame([1, 0], [$answer['add_to_cart_count'], $answer['failedAddToCartCount']]);
        $this->assertCount(1, $answer['fewerThanWanted']);
        $this->assertStringContainsString('3', $answer['fewerThanWanted'][0]);

        DB::table('products')->where('id', self::PRODUCT)->update(['current_stock' => 0]);
        $this->assertSame([0, 1], array_values(array_intersect_key(OrderManager::generateOrderAgain(Request::create('/', 'POST', ['order_id' => self::ORDER])), ['add_to_cart_count' => 0, 'failedAddToCartCount' => 0])));
    }

    public function test_orders_are_found_by_their_number_their_product_and_their_state(): void
    {
        DB::table('products')->where('id', self::PRODUCT)->update(['name' => 'Face cream']);
        $this->order(id: 600, state: 'canceled', wanted: 1, product: 2);
        $found = fn (?string $state, string $words): array => app(OrderHistory::class)->narrow(orders: Order::query()->where('customer_id', $this->customer->id), state: $state, words: $words)->orderBy('id')->pluck('id')->all();

        $this->assertSame([self::ORDER, 600], $found(null, ''));
        $this->assertSame([600], $found(null, '#600'));
        $this->assertSame([self::ORDER], $found(null, 'cream'));
        $this->assertSame([600], $found('canceled', ''));
        $this->assertSame([], $found('canceled', 'cream'));
    }

    public function test_the_chosen_address_stands_first_and_only_ones_own_can_be_chosen(): void
    {
        (require database_path('migrations/2027_06_01_100200_let_a_customer_name_the_address_offered_first.php'))->up();
        $address = fn (int $customer): int => (int) DB::table('shipping_addresses')->insertGetId(['customer_id' => $customer, 'is_guest' => 0, 'address' => 'A street', 'created_at' => now(), 'updated_at' => now()]);
        [$first, $second, $anothers] = [$address($this->customer->id), $address($this->customer->id), $address($this->customer->id + 1)];
        $own = fn () => ShippingAddress::query()->where('customer_id', $this->customer->id);
        $default = app(DefaultAddress::class);

        $this->assertTrue($default->choose(owned: $own(), addressId: $first));
        $this->assertTrue($default->choose(owned: $own(), addressId: $second));
        $this->assertFalse($default->choose(owned: $own(), addressId: $anothers));
        $this->assertSame([$second, $first], $default->first(addresses: $own())->orderBy('id')->pluck('id')->all());
        $this->assertSame([$second], ShippingAddress::query()->where('is_default', true)->pluck('id')->all());
    }

    public function test_reviews_are_sorted_and_only_a_real_purchase_is_marked(): void
    {
        Schema::dropIfExists('reviews');
        Schema::create('reviews', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('order_id')->nullable();
            $table->unsignedBigInteger('delivery_man_id')->nullable();
            $table->json('attachment')->nullable();
            $table->integer('rating');
            $table->boolean('status')->default(true);
            $table->timestamps();
        });
        $this->order(id: 700, state: 'delivered', wanted: 1, customer: $this->customer->id + 1);
        $row = fn (array $row): array => $row + ['product_id' => self::PRODUCT, 'customer_id' => $this->customer->id, 'order_id' => null, 'attachment' => '[]', 'created_at' => now(), 'updated_at' => now()];
        DB::table('reviews')->insert([
            $row(['id' => 1, 'rating' => 3, 'order_id' => self::ORDER]),
            $row(['id' => 2, 'rating' => 5, 'order_id' => 700]),
            $row(['id' => 3, 'rating' => 1, 'attachment' => '["a.webp"]']),
        ]);
        $sorted = static fn (string $sort): array => ReviewSort::asked(sort: $sort)->applyTo(reviews: Review::query())->orderByDesc('id')->pluck('id')->all();

        $this->assertSame([2, 1, 3], $sorted('most_stars'));
        $this->assertSame([3, 1, 2], $sorted('fewest_stars'));
        $this->assertSame([3, 2, 1], $sorted('with_photos'));
        $this->assertSame([3, 2, 1], $sorted('anything else'));
        $this->assertSame([1 => true], app(BoughtHere::class)->among(reviews: Review::query()->get()));
    }
}
