<?php

namespace Tests\Feature\Geography\Address;

use App\Enums\Address\AddressAbility;
use App\Models\BusinessSetting;
use App\Services\Marketplace\ShippingRateService;
use App\Services\Shipping\DestinationShippingCost;
use App\Services\Shipping\ShippingOfAChangedAddress;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Mockery\MockInterface;

/** The shipping of a basket is the price of the address it goes to, also where the address was changed after the way of shipping was chosen. */
class ShippingFollowsTheAddressTest extends PlacesTestCase
{
    private const GROUP = 'a-basket';

    private const ADDRESS = 4;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('cart_shippings');
        Schema::create('cart_shippings', static function (Blueprint $table): void {
            $table->id();
            $table->string('cart_group_id')->nullable();
            $table->unsignedBigInteger('shipping_method_id')->nullable();
            $table->decimal('shipping_cost', 18, 12)->default(0);
            $table->string('rate_source')->nullable();
            $table->timestamps();
        });
        if (!Schema::hasTable('shipping_methods')) {
            Schema::create('shipping_methods', static function (Blueprint $table): void {
                $table->id();
                $table->string('title')->nullable();
                $table->decimal('cost', 8, 2)->default(0);
                $table->boolean('status')->default(true);
                $table->timestamps();
            });
        }
        DB::table('shipping_addresses')->insert(['id' => self::ADDRESS, 'country' => 'Kuwait', 'contact_person_name' => 'A customer', 'address' => 'Street 1', 'phone' => '50000000']);
        DB::table('shipping_methods')->insert(['id' => 91, 'title' => 'By road', 'cost' => 7]);
        DB::table('cart_shippings')->insert(['cart_group_id' => self::GROUP, 'shipping_method_id' => 91, 'shipping_cost' => 7, 'rate_source' => 'method:91']);
    }

    private function theRoadCosts(float $cost): void
    {
        BusinessSetting::query()->updateOrCreate(['type' => 'zone_wise_shipping'], ['value' => '1']);
        clearWebConfigCacheKeys();
        $rates = $this->mock(ShippingRateService::class, static fn (MockInterface $rates) => $rates->shouldReceive('rateFor')->andReturn(['cost' => $cost, 'zone' => (object) ['id' => 5]]));
        $this->app->instance(ShippingOfAChangedAddress::class, new ShippingOfAChangedAddress(new DestinationShippingCost($rates)));
    }

    private function workOutAgain(?int $addressId = self::ADDRESS): bool
    {
        return app(ShippingOfAChangedAddress::class)->workOutAgain(cartGroupIds: [self::GROUP], addressId: $addressId);
    }

    public function test_another_address_has_its_own_price_and_says_so_once(): void
    {
        $this->switchOn(AddressAbility::DeliveryOutsideMarkets);
        $this->theRoadCosts(5.125);

        $this->assertTrue($this->workOutAgain());
        $row = DB::table('cart_shippings')->first();
        $this->assertSame([5.125, 'zone:5', 91], [(float) $row->shipping_cost, $row->rate_source, (int) $row->shipping_method_id]);
        for ($again = 0; $again < 10; $again++) {
            $this->assertFalse($this->workOutAgain());
        }
    }

    public function test_switched_off_or_without_an_address_the_price_stays_and_nothing_is_asked(): void
    {
        $this->theRoadCosts(5.125);
        $this->assertFalse($this->workOutAgain());

        $this->switchOn(AddressAbility::DeliveryOutsideMarkets);
        $this->assertFalse($this->workOutAgain(addressId: null));
        $this->assertSame(7.0, (float) DB::table('cart_shippings')->value('shipping_cost'));
    }

    public function test_every_door_that_takes_money_asks_it(): void
    {
        foreach (['Customer/SystemController', 'Customer/PaymentController', 'RestAPI/v1/OrderController'] as $door) {
            $this->assertStringContainsString('app(ShippingOfAChangedAddress::class)->workOutAgain(', (string) file_get_contents(app_path("Http/Controllers/{$door}.php")), $door);
        }
    }
}
