<?php

namespace Tests\Feature\Storefront;

use App\Models\ProductDestinationPermission as PermissionRow;
use App\Models\User;
use App\Services\Shipping\CrossBorderPolicy;
use App\Services\Shipping\ProductDestinationPermission;
use App\Services\Shipping\RegulatedShippingGate;
use App\Services\Shipping\ShippingRefusal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\Support\BuildsAddressSchema;
use Tests\Support\BuildsApiAddressSchema;
use Tests\Support\NamesACarrierAcrossTheBorder;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * D1-17's last criterion: a visitor outside every active market may buy when the DELIVERY ADDRESS is eligible, and is refused when it is
 * not. Where the buyer is is not an input.
 *
 * **Why the question is not already answered by the gate's own tests.** `ShippingEligibility` composes the storefront's permission to
 * trade into a country, the product's own destination permission, the carrier's route and the regulated clearance, and
 * `CheckoutAsksOneDestinationGateTest` proves every checkout asks it. What none of that says is whose COUNTRY decides the answer. The
 * criterion's own wording is about the buyer: a person in a country this platform serves no market in reaches the default storefront, and
 * the question is whether they are refused for being there. Nothing in the repository tested that, and the card's gap text claimed there
 * was "no product or provider by destination check" at all, which stopped being true when H1-03 and H1-02 landed.
 *
 * **What the platform actually does, measured here.** It never infers where a visitor is: `StorefrontChoice` says so in its own
 * docblock -- a market is a CHOICE, through the header, the path or the query, and a market the platform does not serve is not kept at
 * all. So the answer is decided by the address, and these tests pin that by asking the SAME question three ways -- no market named, a
 * market named, and a market named that the platform does not serve -- and getting one answer each time.
 *
 * **The dormancy is first**, as everywhere else in this family: with the cross-border engine off, which is how the platform ships, every
 * one of these baskets is placed exactly as it is today.
 *
 * Engines: SQLite (PHP 8.3) and MariaDB 10.11.14 (`phpunit.mysql.xml`, database `pharmacy_testing_id`).
 */
class ABuyerOutsideEveryMarketIsJudgedByTheirAddressTest extends TestCase
{
    use BuildsAddressSchema;
    use BuildsApiAddressSchema;
    use NamesACarrierAcrossTheBorder;
    use RestoresLanguageFiles;

    private const ELIGIBLE_DESTINATION = 'Kuwait';

    private const ELIGIBLE_CODE = 'KW';

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        Http::preventStrayRequests();

        $this->buildAddressSchema();
        $this->createApiStoreTables();
        $this->createOrderPipelineTables();
        $this->useThrowawayPassportKeys();
        $this->useTaxIncludedPrices();

        (require database_path('migrations/2026_12_20_100000_create_product_destination_permissions_table.php'))->up();
        (require database_path('migrations/2026_12_20_100300_add_clearance_reference_to_product_destination_permissions.php'))->up();
        ProductDestinationPermission::forget();
        RegulatedShippingGate::forget();
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('product_destination_permissions');
        ProductDestinationPermission::forget();
        RegulatedShippingGate::forget();
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    // ---- dormancy ---------------------------------------------------------------------------------------------------------------------

    public function test_with_the_cross_border_engine_off_a_buyer_anywhere_places_the_order_they_place_today(): void
    {
        self::assertFalse((bool) config('gcc.shipping.cross_border.enabled'));

        $this->placeOrderFor($this->aBuyer(), to: self::ELIGIBLE_DESTINATION)->assertOk();

        self::assertSame(1, DB::table('orders')->count());
    }

    // ---- the address decides, and the buyer's own market does not ----------------------------------------------------------------------

    public function test_a_buyer_who_names_no_market_may_buy_when_their_address_is_eligible(): void
    {
        $this->openTheBorderTo(self::ELIGIBLE_CODE);
        $this->theProductMayGoTo(self::ELIGIBLE_CODE);

        $buyer = $this->aBuyer();
        $this->aCarrierTakesTheGoodsTo(self::ELIGIBLE_CODE);
        $this->placeOrderFor($buyer, to: self::ELIGIBLE_DESTINATION)->assertOk();

        self::assertSame(1, DB::table('orders')->count(), 'the delivery address is eligible, so the sale goes through');
    }

    public function test_the_same_buyer_is_refused_when_the_product_may_not_go_there(): void
    {
        $this->openTheBorderTo(self::ELIGIBLE_CODE);

        $response = $this->placeOrderFor($this->aBuyer(), to: self::ELIGIBLE_DESTINATION);

        $response->assertStatus(403);
        self::assertContains(
            translate(ShippingRefusal::NOT_PERMITTED_ABROAD),
            (array) $response->json('reasons'),
            'no permission record for this product and destination is a refusal and not a gap (H1-03)',
        );
        self::assertSame(0, DB::table('orders')->count());
    }

    /**
     * The criterion's own sentence, asked three ways.
     *
     * A buyer who names no market, one who names the default market, and one who names a market this platform does not serve all get the
     * SAME answer for the same address -- which is what "not on the visitor's country" means. The third is the one the criterion is
     * really about: a person in a country with no storefront of its own.
     */
    public function test_where_the_buyer_says_they_are_changes_nothing_about_whether_they_may_buy(): void
    {
        $this->openTheBorderTo(self::ELIGIBLE_CODE);
        $this->theProductMayGoTo(self::ELIGIBLE_CODE);

        foreach ([null, 'SA', 'GB'] as $marketTheBuyerNames) {
            DB::table('orders')->delete();
            DB::table('order_details')->delete();

            $buyer = $this->aBuyer();
            $this->aCarrierTakesTheGoodsTo(self::ELIGIBLE_CODE);
            $this->placeOrderFor($buyer, to: self::ELIGIBLE_DESTINATION, naming: $marketTheBuyerNames)
                ->assertOk();

            self::assertSame(
                1,
                DB::table('orders')->count(),
                'a buyer is judged by their delivery address, not by the market they say they are in: ' . ($marketTheBuyerNames ?? 'none'),
            );
        }
    }

    public function test_and_the_refusal_is_the_same_three_ways_too(): void
    {
        $this->openTheBorderTo(self::ELIGIBLE_CODE);

        foreach ([null, 'SA', 'GB'] as $marketTheBuyerNames) {
            $this->placeOrderFor($this->aBuyer(), to: self::ELIGIBLE_DESTINATION, naming: $marketTheBuyerNames)
                ->assertStatus(403);
        }

        self::assertSame(0, DB::table('orders')->count(), 'an ineligible address is refused wherever the buyer says they are');
    }

    public function test_a_market_the_platform_does_not_serve_is_not_remembered_rather_than_remembered_and_ignored(): void
    {
        config(['gcc.storefronts.enabled' => true]);

        self::assertFalse(
            app(\App\Services\Storefront\StorefrontChoice::class)->remember('GB'),
            'a market this platform does not serve is refused by the keeper, so no later page reads it',
        );
        self::assertNull(app(\App\Services\Storefront\StorefrontChoice::class)->remembered());
    }

    // ---- the world --------------------------------------------------------------------------------------------------------------------

    private function openTheBorderTo(string $destination): void
    {
        config([
            'gcc.storefronts.enabled' => true,
            'gcc.shipping.cross_border.enabled' => true,
            'gcc.shipping.cross_border.closed' => false,
            'gcc.shipping.cross_border.pairs' => ['SA' => [$destination]],
        ]);
        CrossBorderPolicy::forget();
    }

    private function theProductMayGoTo(string $destination, int $productId = 1): void
    {
        PermissionRow::create([
            'product_id' => $productId,
            'destination_country' => $destination,
            'may_ship' => true,
            'may_export' => true,
            'may_import' => true,
        ]);
        ProductDestinationPermission::forget();
    }

    private function aBuyer(): User
    {
        $customer = $this->makeCustomer();
        $this->putOneProductInTheCart(callerId: $customer->id);

        return $customer;
    }

    private function placeOrderFor(User $customer, string $to, ?string $naming = null): TestResponse
    {
        $address = $this->makeLegacyAddress(customerId: $customer->id, overrides: ['country' => $to]);

        $this->actingAs($customer, 'api');
        $request = $this->withHeader('Authorization', 'Bearer test-token');

        if ($naming !== null) {
            $request = $request->withHeader('X-Storefront', $naming);
        }

        return $request->getJson(
            '/api/v1/customer/order/place?address_id=' . $address->id . '&billing_address_id=' . $address->id,
        );
    }
}
