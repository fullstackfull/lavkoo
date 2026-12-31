<?php

namespace Tests\Feature\Vendor;

use App\Events\VendorRegistrationEvent;
use App\Http\Controllers\Admin\Vendor\VendorController;
use App\Http\Controllers\Web\Shop\ShopFollowerController;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Security\VendorPanelTestCase;

/** What a public page about a shop rests on: one address for one shop, a status the platform knows, and a follower who counts once. */
class EveryShopHasAnAddressOfItsOwnTest extends VendorPanelTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::table('sellers', static function (Blueprint $table): void {
            $table->decimal('minimum_order_amount', 24, 2)->default(0);
            $table->text('auth_token')->nullable();
        });
        Schema::dropIfExists('shop_followers');
        Schema::create('shop_followers', static function (Blueprint $table): void {
            $table->id();
            $table->integer('shop_id');
            $table->integer('user_id');
            $table->timestamps();
        });
        Event::fake([VendorRegistrationEvent::class]);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('shop_followers');
        parent::tearDown();
    }

    public function test_a_shop_that_brings_no_slug_or_a_taken_one_is_given_its_own(): void
    {
        $none = Shop::create(['seller_id' => 7, 'name' => 'Rose House']);
        $taken = Shop::create(['seller_id' => 8, 'name' => 'Rose House', 'slug' => $none->slug]);
        $free = Shop::create(['seller_id' => 9, 'name' => 'Rose House', 'slug' => 'a-free-one']);

        $this->assertStringStartsWith('rose-house-', $none->slug);
        $this->assertStringStartsWith('rose-house-', $taken->slug);
        $this->assertNotSame($none->slug, $taken->slug);
        $this->assertSame('a-free-one', $free->slug);
    }

    public function test_of_two_shops_on_one_address_the_older_keeps_it(): void
    {
        DB::table('shops')->whereIn('id', [self::SELLERS_SHOP, self::OTHER_SELLERS_SHOP])->update(['slug' => 'en']);
        $migration = require database_path('migrations/2027_05_01_100000_give_every_shop_an_address_of_its_own.php');

        $migration->up();
        $migration->up();

        $this->assertSame('en', DB::table('shops')->where('id', self::OTHER_SELLERS_SHOP)->value('slug'));
        $this->assertStringStartsWith('alpha-pharmacy-', DB::table('shops')->where('id', self::SELLERS_SHOP)->value('slug'));
        $this->assertTrue(Schema::hasIndex('shops', 'shops_of_one_slug_index'));
        $this->assertTrue(Schema::hasIndex('shop_followers', 'shop_followers_of_one_shop_index'));

        $migration->down();
        $this->assertFalse(Schema::hasIndex('shops', 'shops_of_one_slug_index'));
        $this->assertFalse(Schema::hasIndex('shop_followers', 'shop_followers_of_one_customer_index'));
    }

    /** @return array<string, array{mixed, string}> */
    public static function statuses(): array
    {
        return [
            'a status the page offers' => ['suspended', 'suspended'],
            'a word nobody knows' => ['whatever', 'approved'],
            'no word at all' => [null, 'approved'],
            'a list of words' => [['suspended'], 'approved'],
        ];
    }

    #[DataProvider('statuses')]
    public function test_a_vendor_is_given_only_a_status_the_platform_knows(mixed $asked, string $kept): void
    {
        app(VendorController::class)->updateStatus(new Request(['id' => self::SELLER, 'status' => $asked]));

        $this->assertSame($kept, DB::table('sellers')->where('id', self::SELLER)->value('status'));
        Event::assertDispatchedTimes(VendorRegistrationEvent::class, $kept === 'approved' ? 0 : 1);
    }

    public function test_the_app_is_shown_only_the_shop_of_an_approved_seller(): void
    {
        $this->getJson('/api/v1/seller?slug=shop-' . self::SELLERS_SHOP)->assertOk();

        DB::table('sellers')->where('id', self::SELLER)->update(['status' => 'suspended']);

        $this->getJson('/api/v1/seller?slug=shop-' . self::SELLERS_SHOP)->assertNotFound()->assertJsonPath('errors.0.code', 'shop-001');
    }

    public function test_a_customer_written_down_twice_counts_once_and_leaves_with_one_press(): void
    {
        foreach ([1, 1, 2] as $customer) {
            DB::table('shop_followers')->insert(['shop_id' => self::SELLERS_SHOP, 'user_id' => $customer]);
        }
        $press = function (int $customer): array {
            auth('customer')->setUser((new User())->forceFill(['id' => $customer]));

            return app(ShopFollowerController::class)->followOrUnfollowShop(new Request(['shop_id' => self::SELLERS_SHOP]))->getData(true);
        };

        $this->assertSame(3, $press(3)['followers']);
        $left = $press(1);

        $this->assertSame([2, 2], [$left['value'], $left['followers']]);
        $this->assertSame([2, 3], DB::table('shop_followers')->orderBy('user_id')->pluck('user_id')->map(intval(...))->all());
    }
}
