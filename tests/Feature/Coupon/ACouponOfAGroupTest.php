<?php

namespace Tests\Feature\Coupon;

use App\Http\Middleware\AdminMiddleware;
use App\Http\Middleware\ModulePermissionMiddleware;
use App\Models\CustomerSegment;
use App\Models\User;
use App\Services\Audience\Audiences;
use App\Services\Coupon\CouponsOfAGroup;
use App\Services\Storefront\CouponCountry;
use App\Services\Storefront\StorefrontContext;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsSixStorefrontCheckoutWorld;
use Tests\Support\BuildsStorefrontCart;
use Tests\Support\BuildsStorefrontCatalog;
use Tests\Support\BuildsStorefrontCouponWorld;
use Tests\Support\BuildsStorefrontMoneyWorld;

/** A coupon for a group of customers is shown to and taken from those who stand in the group, and from nobody else, whatever its switch says. */
class ACouponOfAGroupTest extends ApiAddressTestCase
{
    use BuildsSixStorefrontCheckoutWorld;
    use BuildsStorefrontCart;
    use BuildsStorefrontCatalog;
    use BuildsStorefrontCouponWorld;
    use BuildsStorefrontMoneyWorld;

    private const CODE = 'BUYERS';

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildSixStorefrontCheckoutWorld();
        $this->setSetting(type: 'minimum_order_amount_status', value: '0');
        $this->buildTheCouponsOfTheCheckout();
        if (!Schema::hasColumn('orders', 'currency_code')) {
            Schema::table('orders', static fn (Blueprint $table) => $table->string('currency_code')->nullable());
        }
        Schema::dropIfExists('customer_segments');
        Schema::create('customer_segments', static function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('key');
            $table->text('rules')->nullable();
            $table->boolean('status')->default(true);
            $table->timestamps();
        });
        (require database_path('migrations/2027_06_01_100300_create_the_messages_to_a_group.php'))->up();
        CustomerSegment::query()->forceCreate(['name' => 'Buyers', 'key' => 'buyers', 'status' => true, 'rules' => [['field' => 'orders_count', 'operator' => 'greater_than_or_equal', 'value' => 1]]]);
        Cache::flush();
    }

    protected function tearDown(): void
    {
        CouponCountry::flush();
        Schema::dropIfExists('customer_segments');

        parent::tearDown();
    }

    public function test_only_who_stands_in_the_group_sees_it_and_can_use_it_also_while_the_switch_is_off(): void
    {
        $this->giveCoupon(code: self::CODE, country: null, attributes: ['discount' => 10, 'min_purchase' => 20, 'audience' => Audiences::SEGMENT . 'buyers']);
        [$buyer, $stranger] = [$this->aCustomerWithACart(), $this->aCustomerWithACart()];
        DB::table('orders')->insert(['customer_id' => $buyer->id, 'is_guest' => 0, 'order_status' => 'delivered', 'order_amount' => 50, 'created_at' => now(), 'updated_at' => now()]);

        $this->assertSame([self::CODE], $this->listOf($buyer));
        $this->assertSame([], $this->listOf($stranger));
        $this->assertSame(200, $this->applies($buyer));
        $this->assertSame(202, $this->applies($stranger));
    }

    public function test_the_form_keeps_the_group_only_while_the_switch_is_on(): void
    {
        $this->withoutMiddleware([AdminMiddleware::class, ModulePermissionMiddleware::class]);

        $this->typesACoupon(code: 'BEFORE');
        $this->assertNull(DB::table('coupons')->where('code', 'BEFORE')->value('audience'));

        $this->setSetting(type: CouponsOfAGroup::SWITCH, value: '1');
        $this->typesACoupon(code: 'AFTER');
        $this->assertSame(Audiences::SEGMENT . 'buyers', DB::table('coupons')->where('code', 'AFTER')->value('audience'));
    }

    private function typesACoupon(string $code): void
    {
        $this->postJson(uri: route('admin.coupon.add'), data: [
            'coupon_type' => 'discount_on_purchase', 'title' => 'For who bought', 'code' => $code, 'start_date' => now()->subDay()->toDateString(), 'expire_date' => now()->addDay()->toDateString(),
            'coupon_bearer' => 'inhouse', 'seller_id' => 'inhouse', 'customer_id' => 0, 'limit' => 2, 'discount_type' => 'amount', 'discount' => 5, 'min_purchase' => 20, 'max_discount' => 5,
            'audience' => Audiences::SEGMENT . 'buyers',
        ])->assertOk()->assertJsonPath('status', 1);
    }

    private function aCustomerWithACart(): User
    {
        $customer = $this->makeCustomer();
        $this->fillTheCartFrom(customer: $customer, country: 'SA', productId: 1);

        return $customer;
    }

    /** @return list<string> */
    private function listOf(User $customer): array
    {
        $this->serveAfresh(uri: '/api/v1/coupon/list');

        return array_column($this->asCustomer($customer)->getJson(uri: '/api/v1/coupon/list?limit=50&offset=1', headers: $this->storefrontHeader('SA'))->assertOk()->json('coupons'), 'code');
    }

    private function applies(User $customer): int
    {
        $this->serveAfresh(uri: '/api/v1/coupon/apply');

        return $this->asCustomer($customer)->getJson(uri: '/api/v1/coupon/apply?code=' . self::CODE, headers: $this->storefrontHeader('SA'))->status();
    }

    private function serveAfresh(string $uri): void
    {
        app()->forgetInstance(StorefrontContext::class);
        $this->serveAsHttpRequest(uri: $uri);
    }
}
