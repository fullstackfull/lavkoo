<?php

namespace Tests\Feature\Geography\Address;

use App\Enums\Address\AddressAbility;
use App\Events\CustomerRegistrationEvent;
use App\Http\Controllers\RestAPI\v3\seller\OrderController;
use App\Http\Controllers\RestAPI\v3\seller\POSController;
use App\Models\BusinessSetting;
use App\Models\Seller;
use App\Services\Address\AddressSchema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Address\ApiAddressTestCase;

/**
 * What the seller's app sends once its forms begin with the country: the country of an order's address, and the address of a customer
 * who is written down at the counter. Switched off, both endpoints do what they did for the app that stands.
 */
final class TheSellersAppWritesAPlaceTest extends ApiAddressTestCase
{
    private const SELLER_ID = 5;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([CustomerRegistrationEvent::class]);
        AddressSchema::setMode(AddressSchema::MODE_SOFT);
        foreach (['password', 'street_address', 'country', 'city', 'zip'] as $column) {
            if (!Schema::hasColumn('users', $column)) {
                Schema::table('users', static fn (Blueprint $table) => $table->string($column)->nullable());
            }
        }
        if (!Schema::hasTable('password_resets')) {
            Schema::create('password_resets', static function (Blueprint $table): void {
                $table->id();
                $table->string('identity')->nullable();
                $table->string('token')->nullable();
                $table->string('user_type')->default('customer');
                $table->timestamps();
            });
        }
    }

    private function switchOn(): void
    {
        BusinessSetting::query()->updateOrCreate(['type' => AddressAbility::PlacesForm->value], ['value' => '1']);
        clearWebConfigCacheKeys();
    }

    /** @param array<string, mixed> $input */
    private function request(array $input): Request
    {
        $request = Request::create('/api/v3/seller', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json'], (string) json_encode($input));
        $request['seller'] = (new Seller())->forceFill(['id' => self::SELLER_ID]);

        return $request;
    }

    /** @param array<string, mixed> $input */
    private function editsTheAddress(array $input): JsonResponse
    {
        return app(OrderController::class)->address_update($this->request(['order_id' => 100, 'address_type' => 'shipping'] + $input));
    }

    /** @param array<string, mixed> $input */
    private function addsACustomer(array $input = []): JsonResponse
    {
        return app(POSController::class)->customer_store($this->request($input + [
            'f_name' => 'Huda', 'l_name' => 'Example', 'email' => 'huda@example.test', 'phone' => '+96550000001', 'country' => 'Kuwait', 'city' => 'Sample Area', 'address' => 'Sample Street 4',
        ]));
    }

    private function anOrderTo(string $country): void
    {
        $copy = ['contact_person_name' => 'Huda', 'phone' => '+96550000001', 'country' => $country, 'city' => 'Sample Area', 'address' => 'Sample Street 4'];
        $this->insertOrder(100, ['seller_id' => self::SELLER_ID, 'seller_is' => 'seller', 'shipping_address_data' => json_encode($copy)]);
    }

    private function countryOfTheOrder(): string
    {
        return json_decode((string) DB::table('orders')->where('id', 100)->value('shipping_address_data'), true)['country'];
    }

    public function test_the_country_of_an_orders_address_is_changed_only_where_the_form_asks_for_it(): void
    {
        $this->anOrderTo('Kuwait');

        $this->assertSame(200, $this->editsTheAddress(['country' => 'Germany', 'city' => 'Musterstadt'])->getStatusCode());
        $this->assertSame('Kuwait', $this->countryOfTheOrder());

        $this->switchOn();
        $this->assertSame(200, $this->editsTheAddress(['country' => 'Germany', 'city' => 'Musterstadt'])->getStatusCode());
        $this->assertSame('Germany', $this->countryOfTheOrder());
    }

    public function test_a_city_of_another_country_is_refused_and_the_order_keeps_its_address(): void
    {
        $this->switchOn();
        $this->anOrderTo('Kuwait');

        $this->assertSame(403, $this->editsTheAddress(['country' => 'Germany', 'city' => 'x', 'region_id' => $this->ids['region_RUH'], 'city_id' => $this->ids['riyadh']])->getStatusCode());
        $this->assertSame('Kuwait', $this->countryOfTheOrder());
    }

    public function test_switched_off_a_postcode_is_asked_for_and_no_address_is_kept(): void
    {
        $this->assertSame(403, $this->addsACustomer()->getStatusCode());
        $this->assertSame(200, $this->addsACustomer(['zip_code' => '12345'])->getStatusCode());
        $this->assertSame(0, DB::table('shipping_addresses')->count());
    }

    public function test_switched_on_a_customer_is_written_down_with_their_address_and_without_a_postcode(): void
    {
        $this->switchOn();

        $this->assertSame(200, $this->addsACustomer()->getStatusCode());
        $customer = DB::table('users')->where('email', 'huda@example.test')->sole();
        $address = DB::table('shipping_addresses')->sole();
        $this->assertSame([(int) $customer->id, 'Kuwait', 'Sample Area', null], [(int) $address->customer_id, $address->country, $address->city, $address->zip]);
    }

    public function test_a_customer_is_not_written_down_where_their_address_is_refused(): void
    {
        $this->switchOn();

        $this->assertSame(403, $this->addsACustomer(['region_id' => $this->ids['region_RUH'], 'city_id' => $this->ids['riyadh']])->getStatusCode());
        $this->assertSame(0, DB::table('users')->where('email', 'huda@example.test')->count());
    }

    public function test_the_customers_list_names_the_place_of_an_address_only_while_the_form_is_on(): void
    {
        $customer = $this->makeCustomer();
        $this->makeStructuredAddress($this->ids, $customer->id);
        $first = fn (): array => $this->asCustomer($customer)->getJson('/api/v1/customer/address/list')->assertOk()->json(0);

        $asItWas = $first();
        $this->assertArrayNotHasKey('place_id', $asItWas);

        $this->switchOn();
        $this->assertSame($asItWas + ['place_id' => $this->ids['riyadh']], $first());
    }
}
