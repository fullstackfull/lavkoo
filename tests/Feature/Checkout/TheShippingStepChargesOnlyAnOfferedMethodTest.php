<?php

namespace Tests\Feature\Checkout;

use App\Models\ShippingMethod;
use App\Models\User;
use App\Services\Shipping\ChosenShippingMethod;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;

/**
 * H1-08 and H1-14: the shipping charge a checkout banks is a method the platform offered it.
 *
 * The chosen method's cost is written on the cart group's `cart_shippings` row and the order writes that stored figure
 * (`CartManager::get_shipping_cost`), so the id a device sends at the shipping step decides money. Every listing the platform offers a
 * method from is `status = 1` and this storefront's: `Helpers::getShippingMethods`, the list `CartManager` puts on a cart line when a
 * product is added, the range `ProductManager` shows on a product page. Both shipping steps -- the website's and the app's -- resolved the
 * id with `ShippingMethod::find()` instead, so a method an admin had switched off could still be charged, and an id no method has read a
 * cost off nothing at all.
 *
 * Those same listings ask a second thing: WHOSE method it is. `creator_type` and `creator_id` are decided by the `shipping_method` setting
 * and the cart group's own seller, so under `sellerwise_shipping` each shop's groups are charged that shop's methods and under in-house
 * shipping only the admin's are. Neither step asked, so one seller's cheap method could be charged to another seller's basket.
 *
 * `ChosenShippingMethod::offeredFor()` is the one reader now, asked of each cart group by both surfaces before either writes anything. A
 * cart group HAS one seller -- that is what a cart group is -- so the question is asked of the group and not of the request, and under
 * `all_cart_group` one refused group refuses the lot.
 */
class TheShippingStepChargesOnlyAnOfferedMethodTest extends ApiAddressTestCase
{
    private const APP = '/api/v1/shipping-method/choose-for-order';

    private const OFFERED = 7;

    private const OFFERED_COST = 25.0;

    private const SWITCHED_OFF = 8;

    private const SWITCHED_OFF_COST = 1.0;

    private const SELLING_SHOP = 9;

    private const ANOTHER_SHOP = 8;

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createOrderPipelineTables();
        DB::table('shipping_methods')->insert([
            ['id' => self::OFFERED, 'title' => 'Standard', 'cost' => self::OFFERED_COST, 'status' => 1],
            ['id' => self::SWITCHED_OFF, 'title' => 'Withdrawn', 'cost' => self::SWITCHED_OFF_COST, 'status' => 0],
        ]);

        $this->customer = $this->makeCustomer();
        $this->putOneProductInTheCart($this->customer->id);
    }

    private function cartGroup(): string
    {
        return 'group-' . $this->customer->id . 'c';
    }

    private function banked(): ?float
    {
        $cost = DB::table('cart_shippings')->where('cart_group_id', $this->cartGroup())->value('shipping_cost');

        return $cost === null ? null : (float) $cost;
    }

    /** The app's shipping step, signed in as a mobile app signs in. */
    private function appChooses(mixed $methodId, ?string $cartGroupId = null): \Illuminate\Testing\TestResponse
    {
        return $this->asCustomer($this->customer)
            ->postJson(self::APP, ['cart_group_id' => $cartGroupId ?? $this->cartGroup(), 'id' => $methodId]);
    }

    /** The website's shipping step, which is a GET on a customer session. */
    private function websiteChooses(mixed $methodId): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->customer, 'customer')
            ->getJson(route('customer.set-shipping-method', ['cart_group_id' => $this->cartGroup(), 'id' => $methodId]));
    }

    // ---- the positive controls, first: an offered method is charged on both surfaces ------------------------------------------------

    public function test_the_app_charges_an_offered_method(): void
    {
        $this->appChooses(self::OFFERED)->assertOk();

        $this->assertSame(self::OFFERED_COST, $this->banked());
        $this->assertSame(self::OFFERED, (int) DB::table('cart_shippings')->where('cart_group_id', $this->cartGroup())->value('shipping_method_id'));
    }

    public function test_the_website_charges_an_offered_method(): void
    {
        $this->websiteChooses(self::OFFERED)->assertOk()->assertJsonPath('status', 1);

        $this->assertSame(self::OFFERED_COST, $this->banked());
    }

    // ---- a method no listing offers -------------------------------------------------------------------------------------------------

    public function test_the_app_refuses_a_method_an_admin_switched_off(): void
    {
        $this->appChooses(self::SWITCHED_OFF)->assertStatus(403);

        $this->assertNull($this->banked(), 'a withdrawn method was charged for');
    }

    public function test_the_website_refuses_a_method_an_admin_switched_off(): void
    {
        $this->websiteChooses(self::SWITCHED_OFF)->assertOk()->assertJsonPath('status', 0);

        $this->assertNull($this->banked(), 'a withdrawn method was charged for');
    }

    /**
     * An offered method is charged AFTER a withdrawn one was refused, so the refusal is about the method and not about the request:
     * nothing of the first attempt is left behind to make the second one look different.
     */
    public function test_the_refusal_leaves_the_next_choice_free_to_be_made(): void
    {
        $this->appChooses(self::SWITCHED_OFF)->assertStatus(403);
        $this->appChooses(self::OFFERED)->assertOk();

        $this->assertSame(self::OFFERED_COST, $this->banked());
    }

    /** @return list<array{0: mixed}> */
    public static function idsThatNameNoMethod(): array
    {
        return [
            'an id nobody has' => [999999],
            'a word' => ['express'],
            'a number with something after it' => ['7 OR 1=1'],
            'a number with a leading zero' => ['07'],
            'nothing at all' => [null],
            'zero' => [0],
            'a negative number' => [-7],
            'a list' => [[7, 8]],
        ];
    }

    #[DataProvider('idsThatNameNoMethod')]
    public function test_the_app_refuses_an_id_that_names_no_offered_method(mixed $methodId): void
    {
        $response = $this->appChooses($methodId);

        $this->assertContains($response->status(), [403, 200], 'the request was answered, not crashed');
        $this->assertNull($this->banked(), 'a cost was banked for a method that does not exist');
    }

    #[DataProvider('idsThatNameNoMethod')]
    public function test_the_website_refuses_an_id_that_names_no_offered_method(mixed $methodId): void
    {
        $this->websiteChooses($methodId)->assertOk()->assertJsonPath('status', 0);

        $this->assertNull($this->banked(), 'a cost was banked for a method that does not exist');
    }

    // ---- the reader itself ----------------------------------------------------------------------------------------------------------

    public function test_the_reader_answers_only_an_active_method_of_this_storefront(): void
    {
        $reader = app(ChosenShippingMethod::class);

        $this->assertSame(self::OFFERED, $reader->offeredFor(cartGroupId: $this->cartGroup(), methodId: self::OFFERED)?->id);
        $this->assertNull(
            $reader->offeredFor(cartGroupId: $this->cartGroup(), methodId: self::SWITCHED_OFF),
            'a method an admin switched off is offered to nobody'
        );
        $this->assertNull($reader->offeredFor(cartGroupId: $this->cartGroup(), methodId: 999999));
        $this->assertNull($reader->offeredFor(cartGroupId: 'a-group-nobody-has', methodId: self::OFFERED), 'there is no such group to charge');

        $source = (string) file_get_contents(app_path('Services/Shipping/ChosenShippingMethod.php'));
        $this->assertStringContainsString("->forStorefront()", $source, 'and it is narrowed to the storefront, as every listing is');
    }

    public function test_neither_shipping_step_reads_the_method_out_of_the_request(): void
    {
        foreach ([
            'Http/Controllers/RestAPI/v1/ShippingMethodController.php',
            'Http/Controllers/Customer/SystemController.php',
        ] as $file) {
            $source = (string) file_get_contents(app_path($file));

            $this->assertStringNotContainsString(
                "ShippingMethod::find(\$request['id'])",
                $source,
                $file . ' looks the chosen method up without asking whether it is offered',
            );
            $this->assertStringContainsString('ChosenShippingMethod::class)->offeredFor(', $source, $file . ' asks the one reader');
            $this->assertStringContainsString('cartGroupId: $groupId', $source, $file . ' asks it of the cart group being charged');
        }
    }

    // ---- whose method it is: the creator clause of the same listings --------------------------------------------------------------

    /** Under `sellerwise_shipping` a shop's basket is charged that shop's own methods, so another shop's cheaper one is not chargeable. */
    public function test_the_app_refuses_another_shops_method_when_each_shop_charges_its_own(): void
    {
        $this->eachShopChargesItsOwn();
        $this->theCartGroupBelongsToSeller(self::SELLING_SHOP);
        $this->insertMethodOf(creator: self::SELLING_SHOP, id: 20, cost: 50.0);
        $this->insertMethodOf(creator: self::ANOTHER_SHOP, id: 21, cost: 5.0);

        $this->appChooses(21)->assertStatus(403);
        $this->assertNull($this->banked(), "another shop's method was charged to this basket");

        $this->appChooses(20)->assertOk();
        $this->assertSame(50.0, $this->banked());
    }

    public function test_the_website_refuses_another_shops_method_when_each_shop_charges_its_own(): void
    {
        $this->eachShopChargesItsOwn();
        $this->theCartGroupBelongsToSeller(self::SELLING_SHOP);
        $this->insertMethodOf(creator: self::SELLING_SHOP, id: 20, cost: 50.0);
        $this->insertMethodOf(creator: self::ANOTHER_SHOP, id: 21, cost: 5.0);

        $this->websiteChooses(21)->assertOk()->assertJsonPath('status', 0);
        $this->assertNull($this->banked(), "another shop's method was charged to this basket");
    }

    /** The admin's own methods are not a shop's methods either: under `sellerwise_shipping` the shop's basket is charged the shop's. */
    public function test_the_admins_method_is_not_charged_to_a_shops_basket_when_each_shop_charges_its_own(): void
    {
        $this->eachShopChargesItsOwn();
        $this->theCartGroupBelongsToSeller(self::SELLING_SHOP);

        $this->appChooses(self::OFFERED)->assertStatus(403);
        $this->assertNull($this->banked(), "the admin's method was charged to a shop's basket");
    }

    /** And the other way round: with in-house shipping every basket is charged the admin's methods, whoever is selling. */
    public function test_in_house_shipping_charges_the_admins_method_for_a_shops_basket(): void
    {
        $this->theAdminChargesForEverything();
        $this->theCartGroupBelongsToSeller(self::SELLING_SHOP);
        $this->insertMethodOf(creator: self::SELLING_SHOP, id: 20, cost: 5.0);

        $this->appChooses(20)->assertStatus(403);
        $this->assertNull($this->banked(), "a shop's own method was charged while the admin ships everything");

        $this->appChooses(self::OFFERED)->assertOk();
        $this->assertSame(self::OFFERED_COST, $this->banked());
    }

    /** One method id cannot be right for two shops, so the whole choice is refused and the cart is left as it was. */
    public function test_all_cart_group_refuses_the_lot_when_one_group_may_not_be_charged(): void
    {
        $this->eachShopChargesItsOwn();
        $this->insertMethodOf(creator: self::SELLING_SHOP, id: 20, cost: 50.0);
        $otherGroup = $this->aSecondCartGroupOf(self::SELLING_SHOP);

        $this->appChooses(methodId: 20, cartGroupId: 'all_cart_group')->assertStatus(403);

        $this->assertNull($this->banked(), 'the admin group was charged a shop method');
        $this->assertNull($this->bankedFor($otherGroup), "the shop's group was charged while the other group was refused");
    }

    public function test_all_cart_group_charges_every_group_the_admin_ships_for(): void
    {
        $this->theAdminChargesForEverything();
        $otherGroup = $this->aSecondCartGroupOf(self::SELLING_SHOP);

        $this->appChooses(methodId: self::OFFERED, cartGroupId: 'all_cart_group')->assertOk();

        $this->assertSame(self::OFFERED_COST, $this->banked());
        $this->assertSame(self::OFFERED_COST, $this->bankedFor($otherGroup));
    }

    private function eachShopChargesItsOwn(): void
    {
        $this->shippingIsPaidFor('sellerwise_shipping');
    }

    private function theAdminChargesForEverything(): void
    {
        $this->shippingIsPaidFor('inhouse_shipping');
    }

    private function shippingIsPaidFor(string $setting): void
    {
        DB::table('business_settings')->updateOrInsert(['type' => 'shipping_method'], ['value' => $setting]);
        Cache::flush();
    }

    private function theCartGroupBelongsToSeller(int $sellerId): void
    {
        DB::table('carts')->where('cart_group_id', $this->cartGroup())->update(['seller_id' => $sellerId, 'seller_is' => 'seller']);
    }

    private function insertMethodOf(int $creator, int $id, float $cost): void
    {
        DB::table('shipping_methods')->insert([
            'id' => $id, 'creator_id' => $creator, 'creator_type' => 'seller', 'title' => 'Shop ' . $creator, 'cost' => $cost, 'status' => 1,
        ]);
    }

    /** A second basket in the same cart, belonging to a shop, so `all_cart_group` has two groups to answer for. */
    private function aSecondCartGroupOf(int $sellerId): string
    {
        $groupId = 'group-' . $this->customer->id . '-shop-' . $sellerId;
        DB::table('carts')->insert([
            'customer_id' => $this->customer->id, 'is_guest' => 0, 'cart_group_id' => $groupId, 'product_id' => 1, 'quantity' => 1,
            'price' => 100, 'seller_id' => $sellerId, 'seller_is' => 'seller', 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $groupId;
    }

    private function bankedFor(string $cartGroupId): ?float
    {
        $cost = DB::table('cart_shippings')->where('cart_group_id', $cartGroupId)->value('shipping_cost');

        return $cost === null ? null : (float) $cost;
    }

    public function test_an_offered_method_is_what_the_model_says_it_is(): void
    {
        $this->assertSame(1, (int) ShippingMethod::query()->whereKey(self::OFFERED)->value('status'));
        $this->assertSame(0, (int) ShippingMethod::query()->whereKey(self::SWITCHED_OFF)->value('status'));
    }
}
