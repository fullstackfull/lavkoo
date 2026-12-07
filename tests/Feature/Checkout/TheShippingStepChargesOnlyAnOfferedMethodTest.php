<?php

namespace Tests\Feature\Checkout;

use App\Models\ShippingMethod;
use App\Models\User;
use App\Services\Shipping\ChosenShippingMethod;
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
 * `ChosenShippingMethod::offered()` is the one reader now, asked by both surfaces before either writes anything. WHOSE method it is -- the
 * admin's or the selling seller's, which the `shipping_method` setting and each seller's `ShippingType` decide together -- is the creator
 * clause of those same listings and is a second increment, not claimed here.
 */
class TheShippingStepChargesOnlyAnOfferedMethodTest extends ApiAddressTestCase
{
    private const APP = '/api/v1/shipping-method/choose-for-order';

    private const OFFERED = 7;

    private const OFFERED_COST = 25.0;

    private const SWITCHED_OFF = 8;

    private const SWITCHED_OFF_COST = 1.0;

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
    private function appChooses(mixed $methodId): \Illuminate\Testing\TestResponse
    {
        return $this->asCustomer($this->customer)
            ->postJson(self::APP, ['cart_group_id' => $this->cartGroup(), 'id' => $methodId]);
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

        $this->assertSame(self::OFFERED, $reader->offered(self::OFFERED)?->id);
        $this->assertNull($reader->offered(self::SWITCHED_OFF), 'a method an admin switched off is offered to nobody');
        $this->assertNull($reader->offered(999999));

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
            $this->assertStringContainsString('ChosenShippingMethod::class)->offered(', $source, $file . ' asks the one reader');
        }
    }

    public function test_an_offered_method_is_what_the_model_says_it_is(): void
    {
        $this->assertSame(1, (int) ShippingMethod::query()->whereKey(self::OFFERED)->value('status'));
        $this->assertSame(0, (int) ShippingMethod::query()->whereKey(self::SWITCHED_OFF)->value('status'));
    }
}
