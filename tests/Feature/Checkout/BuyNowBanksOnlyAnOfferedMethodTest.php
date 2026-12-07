<?php

namespace Tests\Feature\Checkout;

use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsStorefrontCart;
use Tests\Support\BuildsStorefrontCatalog;
use Tests\Support\RestoresLanguageFiles;

/**
 * The THIRD write of a cart-shipping row: adding to the cart with a method already chosen (H1-08, H1-14).
 *
 * `CartManager::addToCartProcess` builds the list of methods the basket may be charged -- `status = 1`, this storefront's, and the right
 * creator for the `shipping_method` setting and the product's seller -- and `addToCartPhysicalProduct` then banked a cart-shipping row for
 * whatever `ShippingMethod::find($request['shipping_method_id'])` returned, beside that list without consulting it. The order writes the
 * banked figure (`CartManager::get_shipping_cost`), so this is the same money decision the two shipping steps make, made a third time and
 * for a basket that has just come into existence.
 *
 * It now asks `ChosenShippingMethod::offeredFor()`, the one reader both steps ask, and takes the charge from
 * `DestinationShippingCost::quoteFor()`, the one rate both steps take, so a row banked here and a row banked at the shipping step cannot
 * disagree. No address has been chosen in most baskets at this point and the quote then falls back to the method's own cost, which is what
 * this path wrote before.
 */
class BuyNowBanksOnlyAnOfferedMethodTest extends ApiAddressTestCase
{
    use BuildsStorefrontCart;
    use BuildsStorefrontCatalog;
    use RestoresLanguageFiles;

    private const ADD = '/api/v1/cart/add';

    private const PRODUCT = 1;

    private const OFFERED = 7;

    private const OFFERED_COST = 25.0;

    private const SWITCHED_OFF = 8;

    private const OF_ANOTHER_SHOP = 20;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildStorefrontCartWorld();
        $this->seedTwoCountries();

        DB::table('shipping_types')->insert(['seller_id' => 0, 'shipping_type' => 'order_wise']);
        DB::table('shipping_methods')->insert([
            ['id' => self::OFFERED, 'creator_type' => 'admin', 'creator_id' => 1, 'title' => 'Standard', 'cost' => self::OFFERED_COST, 'status' => 1],
            ['id' => self::SWITCHED_OFF, 'creator_type' => 'admin', 'creator_id' => 1, 'title' => 'Withdrawn', 'cost' => 1, 'status' => 0],
            ['id' => self::OF_ANOTHER_SHOP, 'creator_type' => 'seller', 'creator_id' => 9, 'title' => 'Shop 9', 'cost' => 5, 'status' => 1],
        ]);
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    public function test_the_offered_method_is_banked_with_the_basket(): void
    {
        $this->addWithMethod(self::OFFERED)->assertOk()->assertJsonPath('status', 1);

        $this->assertSame(self::OFFERED_COST, $this->banked());
        $this->assertSame(self::OFFERED, $this->bankedMethod());
    }

    public function test_a_method_an_admin_switched_off_banks_nothing(): void
    {
        $this->addWithMethod(self::SWITCHED_OFF)->assertOk()->assertJsonPath('status', 0);

        $this->assertNull($this->banked(), 'a withdrawn method was banked with the basket');
    }

    /** The in-house setting of this world charges the admin's methods, so a shop's own method is not this basket's to be charged. */
    public function test_another_shops_method_banks_nothing(): void
    {
        $this->addWithMethod(self::OF_ANOTHER_SHOP)->assertOk()->assertJsonPath('status', 0);

        $this->assertNull($this->banked(), "another shop's method was banked with an in-house basket");
    }

    /** @return array<string, array{mixed}> */
    public static function idsThatNameNoOfferedMethod(): array
    {
        return [
            'a method that does not exist' => [404],
            'the switched-off one as a string' => ['8'],
            'a number with a leading zero' => ['07'],
            'a number with a trailing clause' => ['7 OR 1=1'],
            'a word' => ['standard'],
        ];
    }

    #[DataProvider('idsThatNameNoOfferedMethod')]
    public function test_an_id_that_names_no_offered_method_banks_nothing(mixed $methodId): void
    {
        $this->addWithMethod($methodId)->assertOk()->assertJsonPath('status', 0);

        $this->assertNull($this->banked());
    }

    /** Buying now without a chosen method is untouched: the basket is added, the methods are offered back and nothing is banked. */
    public function test_adding_without_a_chosen_method_banks_nothing_and_still_adds(): void
    {
        $this->asCustomer($this->customer())
            ->postJson(self::ADD, ['id' => self::PRODUCT, 'quantity' => 1, 'buy_now' => 1])
            ->assertOk()
            ->assertJsonPath('status', 2);

        $this->assertNull($this->banked());
    }

    public function test_the_add_path_reads_the_method_through_the_one_reader(): void
    {
        $source = (string) file_get_contents(app_path('Utils/CartManager.php'));

        $this->assertStringNotContainsString(
            "ShippingMethod::find(\$request['shipping_method_id'])",
            $source,
            'the add path looks the chosen method up without asking whether this basket may be charged it',
        );
        $this->assertStringContainsString('ChosenShippingMethod::class)->offeredFor(', $source);
        $this->assertStringContainsString('DestinationShippingCost::class)->quoteFor(', $source);
    }

    private function addWithMethod(mixed $methodId): TestResponse
    {
        return $this->asCustomer($this->customer())->postJson(self::ADD, [
            'id' => self::PRODUCT, 'quantity' => 1, 'buy_now' => 1, 'shipping_method_exist' => 1, 'shipping_method_id' => $methodId,
        ]);
    }

    private function customer(): \App\Models\User
    {
        return $this->theCustomer ??= $this->makeCustomer();
    }

    private ?\App\Models\User $theCustomer = null;

    private function banked(): ?float
    {
        $cost = DB::table('cart_shippings')->value('shipping_cost');

        return $cost === null ? null : (float) $cost;
    }

    private function bankedMethod(): ?int
    {
        $id = DB::table('cart_shippings')->value('shipping_method_id');

        return $id === null ? null : (int) $id;
    }
}
