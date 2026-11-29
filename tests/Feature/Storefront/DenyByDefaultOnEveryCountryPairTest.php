<?php

namespace Tests\Feature\Storefront;

use App\Models\ProductDestinationPermission as PermissionRow;
use App\Services\Shipping\CrossBorderPolicy;
use App\Services\Shipping\CustomsDuty;
use App\Services\Shipping\EligibilityDecision;
use App\Services\Shipping\ProductDestinationPermission;
use App\Services\Shipping\RegulatedShippingGate;
use App\Services\Shipping\ShippingEligibility;
use App\Services\Shipping\ShippingRefusal;
use App\Services\Storefront\StorefrontCatalog;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * M2-09's last criterion: deny by default, for EVERY ordered pair of the six markets, local and cross-border.
 *
 * Each of the four facts the engine composes has its own file, and each is proven on one pair -- Saudi Arabia to Kuwait.
 * {@see ShippingEligibilityTest} drives the engine on SA:KW, {@see \Tests\Unit\Storefront\CrossBorderPolicyTest} reads the pair list on
 * SA:KW and SA:BH. A default that has been checked on one of thirty routes is not a default: the failure this guards against is a rule that
 * is closed for the route somebody tested and open for one of the other twenty-nine, which is exactly the shape of the H1-13 defect (a
 * country's NAME compared with its CODE, dormant and correct-looking until the day the switch was turned on).
 *
 * So every case here is the whole matrix: the six markets' 36 routes, 30 of which cross a border and 6 of which do not. The four refusals
 * are asked one at a time, each with everything else in order, so a route that is open for the wrong reason cannot hide behind a route that
 * is closed for the right one:
 *
 *  - the engine OFF, as the platform ships: all 36 routes local and allowed, which is the Saudi platform of today;
 *  - the engine ON with the owner's pair list EMPTY, as it ships: the 6 local routes allowed, and all 30 borders closed though the product
 *    carries all three permissions and the carrier declares the route;
 *  - one border opened: the product with no record is refused on all 30;
 *  - one border opened and the product permitted: a carrier that does not serve the route is refused on all 30;
 *  - one border opened, the product permitted and the carrier willing: a regulated line with no recorded clearance is refused on all 30;
 *  - and one border opened in ONE direction opens that direction only, on all 30, because a pair is a direction.
 *
 * Nothing here decides WHICH products may cross WHICH border (owner question Q-13, open): it decides that until somebody writes that down,
 * every answer is no.
 */
class DenyByDefaultOnEveryCountryPairTest extends TestCase
{
    private const GROUP = 'cart-group-1';

    /** The six markets of `gcc.storefronts.countries`, which is what "each ordered pair of the six countries" means. */
    private const MARKETS = ['SA', 'AE', 'KW', 'QA', 'BH', 'OM'];

    /** A carrier that declares nothing until a case gives it a route, so "the carrier is willing" is something a case has to say. */
    private const CARRIER = 'courier_abroad';

    private const REGULATED_CATEGORY = '7';

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildCartWorld();
        (require database_path('migrations/2026_12_20_100000_create_product_destination_permissions_table.php'))->up();
        (require database_path('migrations/2026_12_20_100300_add_clearance_reference_to_product_destination_permissions.php'))->up();
        ProductDestinationPermission::forget();
        RegulatedShippingGate::forget();
        StorefrontCatalog::flush();
    }

    protected function tearDown(): void
    {
        foreach (['product_destination_permissions', 'carts', 'products'] as $table) {
            Schema::dropIfExists($table);
        }
        ProductDestinationPermission::forget();
        RegulatedShippingGate::forget();

        parent::tearDown();
    }

    /** @return array<string, array{string, string}> the 36 routes of the six markets, the 6 local ones included */
    public static function everyRoute(): array
    {
        $routes = [];

        foreach (self::MARKETS as $source) {
            foreach (self::MARKETS as $destination) {
                $routes["{$source} to {$destination}"] = [$source, $destination];
            }
        }

        return $routes;
    }

    /** @return array<string, array{string, string}> the 30 routes that cross a border */
    public static function everyBorder(): array
    {
        return array_filter(self::everyRoute(), static fn (array $route): bool => $route[0] !== $route[1]);
    }

    /** @return array<string, array{string}> */
    public static function everyMarket(): array
    {
        return array_combine(self::MARKETS, array_map(static fn (string $market): array => [$market], self::MARKETS));
    }

    public function test_the_matrix_is_the_six_markets_thirty_borders_and_six_local_routes(): void
    {
        $this->assertSame(array_keys((array) config('gcc.storefronts.countries')), self::MARKETS, 'the matrix is the markets the platform configures, not a list typed beside them');
        $this->assertCount(36, self::everyRoute());
        $this->assertCount(30, self::everyBorder());
        $this->assertCount(6, self::everyMarket());
    }

    // ---- the platform as it ships ---------------------------------------------------------------------------------------------

    #[DataProvider('everyRoute')]
    public function test_with_the_engine_off_every_route_is_local_and_allowed(string $source, string $destination): void
    {
        $this->assertFalse(ShippingEligibility::isOn(), 'the engine ships off, and this case is what that means');

        $this->aLineOf(market: $source);

        $decision = $this->decide($destination);

        $this->assertTrue($decision->allowed);
        $this->assertFalse($decision->isCrossBorder(), 'a platform that asks no cross-border question records no border crossing');
        $this->assertSame([], $decision->reasons);
    }

    #[DataProvider('everyMarket')]
    public function test_with_the_engine_on_a_sale_inside_a_market_is_local_and_allowed(string $market): void
    {
        config(['gcc.shipping.cross_border.enabled' => true]);
        $this->aLineOf(market: $market);

        $decision = $this->decide($market);

        $this->assertTrue($decision->allowed, 'a sale inside one country is not a cross-border sale and no cross-border rule may refuse it');
        $this->assertFalse($decision->isCrossBorder());
    }

    #[DataProvider('everyBorder')]
    public function test_every_border_is_closed_as_the_platform_ships_however_permitted_the_product_and_however_willing_the_carrier(string $source, string $destination): void
    {
        config(['gcc.shipping.cross_border.enabled' => true]);
        $this->assertSame([], config('gcc.shipping.cross_border.pairs'), 'the owner\'s pair list ships empty, which is what closed means');

        $this->theCarrierServes($source, $destination);
        $this->aLineOf(market: $source, provider: self::CARRIER);
        $this->permit($destination);

        $decision = $this->decide($destination);

        $this->assertFalse($decision->allowed, "{$source} to {$destination} was open with no pair recorded for it");
        $this->assertSame([CrossBorderPolicy::REFUSAL], $decision->reasons);
        $this->assertTrue($decision->isCrossBorder());
    }

    // ---- one fact at a time, with everything else in order --------------------------------------------------------------------

    #[DataProvider('everyBorder')]
    public function test_an_open_border_still_refuses_a_product_no_record_permits(string $source, string $destination): void
    {
        $this->theBorderIsOpen($source, $destination);
        $this->theCarrierServes($source, $destination);
        $this->aLineOf(market: $source, provider: self::CARRIER);

        $decision = $this->decide($destination);

        $this->assertFalse($decision->allowed, "{$source} to {$destination} shipped a product nothing permits");
        $this->assertSame([ShippingRefusal::NOT_PERMITTED_ABROAD], $decision->reasons);
    }

    #[DataProvider('everyBorder')]
    public function test_an_open_border_and_a_permitted_product_still_refuse_a_carrier_that_does_not_serve_the_route(string $source, string $destination): void
    {
        $this->theBorderIsOpen($source, $destination);
        $this->aLineOf(market: $source, provider: self::CARRIER);
        $this->permit($destination);

        $decision = $this->decide($destination);

        $this->assertFalse($decision->allowed, "{$source} to {$destination} was carried by a carrier that declares no such route");
        $this->assertSame([ShippingRefusal::NO_CARRIER_SERVES_THIS_ROUTE], $decision->reasons);
    }

    #[DataProvider('everyBorder')]
    public function test_an_open_border_a_permitted_product_and_a_willing_carrier_still_refuse_a_regulated_line_with_no_clearance(string $source, string $destination): void
    {
        $this->theBorderIsOpen($source, $destination);
        $this->theCarrierServes($source, $destination);
        config([
            'gcc.shipping.regulated.mode' => RegulatedShippingGate::MODE_STRICT,
            'gcc.shipping.regulated.category_ids' => [self::REGULATED_CATEGORY],
        ]);
        RegulatedShippingGate::forget();
        $this->aLineOf(market: $source, provider: self::CARRIER, categoryIds: json_encode([['id' => self::REGULATED_CATEGORY, 'position' => 1]]));
        $this->permit($destination);

        $decision = $this->decide($destination);

        $this->assertFalse($decision->allowed, "a regulated product crossed {$source} to {$destination} with no clearance on file");
        $this->assertSame([RegulatedShippingGate::NEEDS_CLEARANCE], $decision->reasons, 'the pair, the permission and the carrier are all in order');
    }

    /**
     * A pair is a DIRECTION. Opening the one route this case is about leaves the opposite route closed, which is the half of the rule a
     * matrix finds and a single pair cannot: a reader that normalised a pair into an unordered set would pass every case above.
     */
    #[DataProvider('everyBorder')]
    public function test_opening_one_border_opens_that_direction_and_leaves_the_other_closed(string $source, string $destination): void
    {
        $this->theBorderIsOpen($source, $destination);
        $this->theCarrierServes($source, $destination);
        $this->theCarrierServes($destination, $source);
        $this->aLineOf(market: $source, provider: self::CARRIER);
        $this->aLineOf(market: $destination, provider: self::CARRIER, productId: 2, group: 'cart-group-2');
        $this->permit($destination);
        $this->permit($source, productId: 2);

        $this->assertTrue($this->decide($destination)->allowed, "{$source} to {$destination} was opened and is refused");

        $backwards = app(ShippingEligibility::class)->decide(['cart-group-2'], $source);

        $this->assertFalse($backwards->allowed, "opening {$source} to {$destination} opened {$destination} to {$source} as well");
        $this->assertSame([CrossBorderPolicy::REFUSAL], $backwards->reasons);
    }

    // ---- the world ------------------------------------------------------------------------------------------------------------

    private function buildCartWorld(): void
    {
        Schema::dropIfExists('carts');
        Schema::dropIfExists('products');

        Schema::create('products', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->nullable();
            $table->string('brand_id')->nullable();
            $table->text('category_ids')->nullable();
            $table->string(StorefrontCatalog::COLUMN, 2)->nullable();
            $table->string('fulfillment_provider')->nullable();
            $table->timestamps();
        });
        Schema::create('carts', function (Blueprint $table): void {
            $table->id();
            $table->string('cart_group_id')->nullable();
            $table->unsignedBigInteger('product_id');
            $table->boolean('is_checked')->default(1);
            $table->timestamps();
        });
    }

    private function aLineOf(string $market, ?string $provider = null, int $productId = 1, ?string $categoryIds = null, string $group = self::GROUP): void
    {
        DB::table('products')->insert([
            'id' => $productId, 'name' => 'Product ' . $productId, 'category_ids' => $categoryIds,
            StorefrontCatalog::COLUMN => $market, 'fulfillment_provider' => $provider,
        ]);
        DB::table('carts')->insert(['cart_group_id' => $group, 'product_id' => $productId, 'is_checked' => 1]);
    }

    /** The engine on and this one route recorded by the owner, and no other. */
    private function theBorderIsOpen(string $source, string $destination): void
    {
        config([
            'gcc.shipping.cross_border.enabled' => true,
            'gcc.shipping.cross_border.pairs' => [$source => [$destination]],
        ]);
    }

    /** Adds this route to the carrier's declared routes, keeping whatever it already declares. */
    private function theCarrierServes(string $source, string $destination): void
    {
        $declared = (array) config('fulfillment.providers.' . self::CARRIER . '.routes', []);
        $declared[] = $source . ':' . $destination;

        config(['fulfillment.providers.' . self::CARRIER . '.routes' => array_values(array_unique($declared))]);
    }

    private function permit(string $destination, int $productId = 1): void
    {
        PermissionRow::create([
            'product_id' => $productId, 'destination_country' => $destination,
            'may_ship' => true, 'may_export' => true, 'may_import' => true,
        ]);
    }

    private function decide(?string $destination): EligibilityDecision
    {
        $this->assertSame(CustomsDuty::MODE_OFF, CustomsDuty::mode(), 'the duty rule is a refusal of its own and is off in every case here');

        return app(ShippingEligibility::class)->decide([self::GROUP], $destination);
    }
}
