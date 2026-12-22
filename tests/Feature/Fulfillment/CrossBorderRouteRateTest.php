<?php

namespace Tests\Feature\Fulfillment;

use App\Services\Shipping\CrossBorderRouteRate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The small check of the cross-border route rate (H1-07) — code-completion phase: it covers that the table is dormant, that a route is
 * directional, that the band that fits is the one used, and that three decimals survive. A real checkout is verification's.
 */
class CrossBorderRouteRateTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        (require database_path('migrations/2027_02_04_100000_create_cross_border_shipping_rates_table.php'))->up();
        app(CrossBorderRouteRate::class)->forget();
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists(CrossBorderRouteRate::TABLE);

        parent::tearDown();
    }

    private function rate(array $row): void
    {
        DB::table(CrossBorderRouteRate::TABLE)->insert($row + [
            'currency' => 'KWD',
            'min_weight' => 0,
            'min_order_value' => 0,
            'base_cost' => 0,
            'per_kg_cost' => 0,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        app(CrossBorderRouteRate::class)->forget();
    }

    public function test_it_answers_nothing_while_it_is_switched_off(): void
    {
        config(['gcc.shipping.cross_border_rates.enabled' => false]);
        $this->rate(['source' => 'SA', 'destination' => 'KW', 'base_cost' => '5.250']);

        $this->assertNull(app(CrossBorderRouteRate::class)->quote('SA', 'KW', 'KWD', '1', '100'), 'a rate was read while the switch is off, so a basket would be charged differently before anybody turned it on');
    }

    public function test_a_route_is_directional_and_a_currency_is_not_assumed(): void
    {
        config(['gcc.shipping.cross_border_rates.enabled' => true]);
        $this->rate(['source' => 'SA', 'destination' => 'KW', 'base_cost' => '5.250']);
        $service = app(CrossBorderRouteRate::class);

        $this->assertSame('5.250', $service->quote('SA', 'KW', 'KWD', '0', '0')['cost']);
        $this->assertNull($service->quote('KW', 'SA', 'KWD', '0', '0'), 'the other direction of the route was priced from this one');
        $this->assertNull($service->quote('SA', 'KW', 'SAR', '0', '0'), 'a rate typed in dinars was served to a riyal storefront');
        $this->assertNull($service->quote('SA', 'SA', 'KWD', '0', '0'), 'a market was given a cross-border rate to itself');
    }

    public function test_a_second_shop_in_a_country_is_charged_the_route_of_its_country(): void
    {
        config([
            'gcc.shipping.cross_border_rates.enabled' => true,
            'gcc.storefronts.countries.XA' => ['path' => 'sa-outlet', 'currency' => 'SAR', 'active' => true, 'country' => 'SA'],
        ]);
        $this->rate(['source' => 'SA', 'destination' => 'KW', 'base_cost' => '5.250']);
        $service = app(CrossBorderRouteRate::class);

        $this->assertSame('5.250', $service->quote('XA', 'KW', 'KWD', '0', '0')['cost']);
        $this->assertNull($service->quote('XA', 'SA', 'KWD', '0', '0'), 'and its own country is no route at all');
    }

    public function test_the_band_that_fits_is_the_one_used_and_the_fils_survives(): void
    {
        config(['gcc.shipping.cross_border_rates.enabled' => true]);
        $this->rate(['source' => 'SA', 'destination' => 'KW', 'max_weight' => '5.000', 'base_cost' => '2.000', 'per_kg_cost' => '0.250']);
        $this->rate(['source' => 'SA', 'destination' => 'KW', 'min_weight' => '5.000', 'base_cost' => '4.000', 'per_kg_cost' => '0.125']);
        $service = app(CrossBorderRouteRate::class);

        $this->assertSame('2.500', $service->quote('SA', 'KW', 'KWD', '2', '0')['cost'], '2.000 + 0.250 x 2');
        $this->assertSame('5.000', $service->quote('SA', 'KW', 'KWD', '8', '0')['cost'], 'the heavier band: 4.000 + 0.125 x 8');
        $this->assertSame('2.030', $service->quote('SA', 'KW', 'KWD', '0.12', '0')['cost'], 'a fils must survive: 2.000 + 0.250 x 0.12 is 2.030, not 2.03 of a float');
    }

    public function test_free_over_a_threshold_is_free_and_an_unpriced_parcel_answers_nothing(): void
    {
        config(['gcc.shipping.cross_border_rates.enabled' => true]);
        $this->rate(['source' => 'SA', 'destination' => 'KW', 'max_weight' => '5.000', 'base_cost' => '2.000', 'free_over' => '100.000']);
        $service = app(CrossBorderRouteRate::class);

        $quote = $service->quote('SA', 'KW', 'KWD', '1', '100');
        $this->assertSame('0.000', $quote['cost']);
        $this->assertTrue($quote['free']);
        $this->assertSame('2.000', $service->quote('SA', 'KW', 'KWD', '1', '99.999')['cost'], 'a basket a fils below the threshold is not free');
        $this->assertNull($service->quote('SA', 'KW', 'KWD', '9', '10'), 'a parcel outside every band was priced from a band that does not cover it');
    }
}
