<?php

namespace Tests\Feature\Address;

use App\Models\ShippingZone;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * H1-08: the destination rate the app is quoted is rated against an address the caller owns.
 *
 * The shipping charge is DECIDED at the shipping step and BANKED on the cart group's `cart_shippings` row; the order writes that stored
 * figure and never asks the question again (`CartManager::get_shipping_cost`). So whichever address rated the basket at the shipping step
 * is the address the customer is charged for, whatever address the order is finally placed to.
 *
 * The website reads `session('address_id')` for that, which is the address its own checkout will place the order with. The app sends an
 * id, and `DestinationShippingCost` resolves it with `ShippingAddress::find()` -- by key alone, no owner -- so any id a caller could name
 * rated their basket: a cheap domestic address of their own while the order went abroad, or a stranger's address found by counting. The
 * mirror image of the checkout-gate defect, where the website was the wrong half and the REST API the right one.
 *
 * `OrderAddressService::owned()` is the platform's answer to "may this caller order with this address", and this is the same question one
 * step earlier, so the shipping step asks it too -- scoped the way the CART is scoped (`CartManager::get_cart_group_ids`): the token's
 * customer, or the guest identifier that was issued. An address that is not the caller's rates nothing, and the chosen method's own cost
 * stands, which is what a shop with no zones is charged anyway.
 */
class AShippingQuoteIsRatedAgainstTheCallersOwnAddressTest extends ApiAddressTestCase
{
    private const CHOOSE = '/api/v1/shipping-method/choose-for-order';

    private const METHOD = 7;

    private const METHOD_COST = 25.0;

    private const KUWAITI_RATE = 5.0;

    private const GUEST = 7001;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createOrderPipelineTables();
        $this->createShippingZoneWorld();
        DB::table('shipping_methods')->insert(['id' => self::METHOD, 'title' => 'Standard', 'cost' => self::METHOD_COST]);
        $this->aZoneRating('Kuwait', self::KUWAITI_RATE);
        $this->zoneShippingIs(true);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('shipping_zones');
        Cache::flush();

        parent::tearDown();
    }

    /**
     * `shipping_zones` has no migration in this repository -- it is one of the tables the platform restores from its installation dump --
     * so a test that rates a destination has to build it, at the columns `ShippingRateService` reads.
     */
    private function createShippingZoneWorld(): void
    {
        Schema::dropIfExists('shipping_zones');
        Schema::create('shipping_zones', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->nullable();
            $table->text('countries')->nullable();
            $table->text('regions')->nullable();
            $table->decimal('base_cost', 24, 2)->default(0);
            $table->decimal('per_kg_cost', 24, 2)->default(0);
            $table->decimal('free_over', 24, 2)->nullable();
            $table->integer('priority')->default(0);
            $table->string('status')->default(ShippingZone::STATUS_ACTIVE);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });
    }

    private function aZoneRating(string $country, float $cost): void
    {
        ShippingZone::create([
            'name' => $country, 'countries' => [$country], 'regions' => [], 'base_cost' => $cost, 'per_kg_cost' => 0,
            'free_over' => null, 'priority' => 0, 'status' => ShippingZone::STATUS_ACTIVE,
        ]);
    }

    private function zoneShippingIs(bool $on): void
    {
        DB::table('business_settings')->updateOrInsert(['type' => 'zone_wise_shipping'], ['value' => $on ? '1' : '0']);
        Cache::flush();
    }

    private function cartGroupOf(int $callerId, bool $isGuest = false): string
    {
        return 'group-' . $callerId . ($isGuest ? 'g' : 'c');
    }

    private function quotedFor(string $cartGroupId): float
    {
        return (float) DB::table('cart_shippings')->where('cart_group_id', $cartGroupId)->value('shipping_cost');
    }

    // ---- a signed-in customer -------------------------------------------------------------------------------------------------------

    public function test_a_strangers_address_does_not_rate_the_basket(): void
    {
        $customer = $this->makeCustomer();
        $this->putOneProductInTheCart($customer->id);
        $this->makeLegacyAddress($customer->id);
        $somebodyElse = $this->makeLegacyAddress($this->makeCustomer()->id, overrides: ['country' => 'Kuwait']);

        $this->asCustomer($customer)->postJson(self::CHOOSE, [
            'cart_group_id' => $this->cartGroupOf($customer->id), 'id' => self::METHOD, 'address_id' => $somebodyElse->id,
        ])->assertOk();

        $this->assertSame(
            self::METHOD_COST,
            $this->quotedFor($this->cartGroupOf($customer->id)),
            'a basket was rated against an address its owner has never seen',
        );
    }

    /** The lever this file measures with: the Kuwaiti zone really is cheaper, and the caller's OWN Kuwaiti address reaches it. */
    public function test_the_callers_own_address_rates_the_basket(): void
    {
        $customer = $this->makeCustomer();
        $this->putOneProductInTheCart($customer->id);
        $theirs = $this->makeLegacyAddress($customer->id, overrides: ['country' => 'Kuwait']);

        $this->asCustomer($customer)->postJson(self::CHOOSE, [
            'cart_group_id' => $this->cartGroupOf($customer->id), 'id' => self::METHOD, 'address_id' => $theirs->id,
        ])->assertOk();

        $this->assertSame(self::KUWAITI_RATE, $this->quotedFor($this->cartGroupOf($customer->id)));
    }

    public function test_a_customer_cannot_rate_against_an_address_of_the_guest_they_never_were(): void
    {
        $customer = $this->makeCustomer();
        $this->putOneProductInTheCart($customer->id);
        $guestsOwn = $this->makeLegacyAddress(self::GUEST, isGuest: true, overrides: ['country' => 'Kuwait']);

        $this->asCustomer($customer)->postJson(self::CHOOSE, [
            'cart_group_id' => $this->cartGroupOf($customer->id), 'id' => self::METHOD, 'address_id' => $guestsOwn->id,
            'guest_id' => self::GUEST,
        ])->assertOk();

        $this->assertSame(
            self::METHOD_COST,
            $this->quotedFor($this->cartGroupOf($customer->id)),
            'the cart is scoped to the signed-in customer, so the rate is too',
        );
    }

    // ---- and a guest ----------------------------------------------------------------------------------------------------------------

    public function test_a_guests_own_address_rates_the_basket(): void
    {
        $this->putOneProductInTheCart(self::GUEST, isGuest: true);
        $theirs = $this->makeLegacyAddress(self::GUEST, isGuest: true, overrides: ['country' => 'Kuwait']);

        $this->postJson(self::CHOOSE, [
            'cart_group_id' => $this->cartGroupOf(self::GUEST, isGuest: true), 'id' => self::METHOD,
            'address_id' => $theirs->id, 'guest_id' => self::GUEST,
        ])->assertOk();

        $this->assertSame(self::KUWAITI_RATE, $this->quotedFor($this->cartGroupOf(self::GUEST, isGuest: true)));
    }

    public function test_a_guest_cannot_rate_against_a_signed_in_customers_address(): void
    {
        $this->putOneProductInTheCart(self::GUEST, isGuest: true);
        $theirs = $this->makeLegacyAddress(self::GUEST, isGuest: true);
        $customersOwn = $this->makeLegacyAddress($this->makeCustomer()->id, overrides: ['country' => 'Kuwait']);

        $this->postJson(self::CHOOSE, [
            'cart_group_id' => $this->cartGroupOf(self::GUEST, isGuest: true), 'id' => self::METHOD,
            'address_id' => $customersOwn->id, 'guest_id' => self::GUEST,
        ])->assertOk();

        $this->assertSame(self::METHOD_COST, $this->quotedFor($this->cartGroupOf(self::GUEST, isGuest: true)));
        $this->assertSame(self::GUEST, (int) $theirs->customer_id, 'the guest does have an address of their own');
    }

    public function test_a_guest_cannot_rate_against_another_guests_address(): void
    {
        $this->putOneProductInTheCart(self::GUEST, isGuest: true);
        $anotherGuests = $this->makeLegacyAddress(self::GUEST + 1, isGuest: true, overrides: ['country' => 'Kuwait']);

        $this->postJson(self::CHOOSE, [
            'cart_group_id' => $this->cartGroupOf(self::GUEST, isGuest: true), 'id' => self::METHOD,
            'address_id' => $anotherGuests->id, 'guest_id' => self::GUEST,
        ])->assertOk();

        $this->assertSame(self::METHOD_COST, $this->quotedFor($this->cartGroupOf(self::GUEST, isGuest: true)));
    }

    // ---- the ids that are not ids, and the shop that has no zones -------------------------------------------------------------------

    /** @return list<array{0: mixed}> */
    public static function idsThatAreNotIds(): array
    {
        return [
            'no address chosen yet' => [null],
            'an empty string' => [''],
            'a word' => ['nine'],
            'a number with something after it' => ['1 OR 1=1'],
            'a negative number' => [-1],
            'an id nobody has' => [999999],
        ];
    }

    #[DataProvider('idsThatAreNotIds')]
    public function test_an_address_that_is_not_one_rates_nothing(mixed $addressId): void
    {
        $customer = $this->makeCustomer();
        $this->putOneProductInTheCart($customer->id);
        $this->makeLegacyAddress($customer->id, overrides: ['country' => 'Kuwait']);

        $this->asCustomer($customer)->postJson(self::CHOOSE, [
            'cart_group_id' => $this->cartGroupOf($customer->id), 'id' => self::METHOD, 'address_id' => $addressId,
        ])->assertOk();

        $this->assertSame(self::METHOD_COST, $this->quotedFor($this->cartGroupOf($customer->id)));
    }

    /** The platform as it ships: no zone rule at all, so no address of anybody's changes the charge. */
    public function test_with_zone_shipping_off_a_strangers_address_changes_nothing_either(): void
    {
        $this->zoneShippingIs(false);
        $customer = $this->makeCustomer();
        $this->putOneProductInTheCart($customer->id);
        $theirs = $this->makeLegacyAddress($customer->id, overrides: ['country' => 'Kuwait']);
        $somebodyElse = $this->makeLegacyAddress($this->makeCustomer()->id, overrides: ['country' => 'Kuwait']);

        foreach ([$theirs->id, $somebodyElse->id] as $addressId) {
            DB::table('cart_shippings')->delete();
            $this->asCustomer($customer)->postJson(self::CHOOSE, [
                'cart_group_id' => $this->cartGroupOf($customer->id), 'id' => self::METHOD, 'address_id' => $addressId,
            ])->assertOk();

            $this->assertSame(self::METHOD_COST, $this->quotedFor($this->cartGroupOf($customer->id)));
        }
    }

    // ---- every group of the basket, not only the first ------------------------------------------------------------------------------

    /**
     * `all_cart_group` rates each of the caller's groups in turn, so the ownership question has to be answered once for the request and
     * not once per group -- and above all before the loop starts rewriting the request it is reading.
     */
    public function test_rating_the_whole_basket_asks_the_same_question_for_every_group(): void
    {
        $customer = $this->makeCustomer();
        $this->putOneProductInTheCart($customer->id);
        DB::table('carts')->insert([
            'customer_id' => $customer->id, 'is_guest' => false, 'cart_group_id' => 'group-second', 'product_id' => 1,
            'quantity' => 1, 'price' => 100, 'seller_id' => 1, 'seller_is' => 'admin', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $somebodyElse = $this->makeLegacyAddress($this->makeCustomer()->id, overrides: ['country' => 'Kuwait']);

        $this->asCustomer($customer)->postJson(self::CHOOSE, [
            'cart_group_id' => 'all_cart_group', 'id' => self::METHOD, 'address_id' => $somebodyElse->id,
        ])->assertOk();

        $this->assertSame(self::METHOD_COST, $this->quotedFor($this->cartGroupOf($customer->id)));
        $this->assertSame(self::METHOD_COST, $this->quotedFor('group-second'));
        $this->assertSame(2, DB::table('cart_shippings')->count(), 'both groups were rated');
    }

    public function test_the_shipping_step_never_hands_a_request_address_to_the_rate(): void
    {
        $source = (string) file_get_contents(app_path('Http/Controllers/RestAPI/v1/ShippingMethodController.php'));

        $this->assertStringContainsString(
            'addressId: $destinationId',
            $source,
            'the rate is given the address the caller was found to own',
        );
        $this->assertSame(
            1,
            substr_count($source, "\$request['address_id']"),
            'the id a device sent is read in one place only, the one that asks whose address it is',
        );
    }
}
