<?php

namespace Tests\Feature\Security;

use Illuminate\Support\Facades\Route;
use Tests\Support\ReadsRouteMiddleware;

/**
 * Which rule applies to a vendor URL is the question of its ROUTE, not of the path the client typed.
 *
 * `SellerStaffAccessMiddleware` is deny-by-default over the whole `/vendor` tree, and it picks the rule from the area -- the segment
 * after `vendor/`. It read that area off the REQUEST (`$request->segment(2)`), while the money rule beside it deliberately reads the
 * route's own address, with a comment saying why: *"a value the client puts in a parameter ({id}, {status}) that the handler ignores
 * must not decide which rule applies."* The same sentence is true of the area, and `VendorStaffRouteParametersTest` could not reach it,
 * because it varies parameters and no route of the tree has a parameter in that position.
 *
 * That last fact is the only reason reading the request was safe, and nothing wrote it down. The first test here writes it down. The
 * second makes it unnecessary: with the area taken from the route, a route added later with a parameter there cannot be used to pick a
 * mapped area, and a staff member holding nothing is refused rather than let through on `dashboard`.
 */
class VendorStaffAreaComesFromTheRouteTest extends VendorPanelTestCase
{
    use ReadsRouteMiddleware;

    /** The areas whose rule turns on the segment AFTER the area: a payout request, an auction product, the staff screen. */
    private const AREAS_THAT_READ_THE_NEXT_SEGMENT = ['profile', 'auction', 'business-settings'];

    private int $holdsNothing;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildStaffTables();
        $this->holdsNothing = $this->insertStaffMember(name: 'nothing', permissions: []);
    }

    /**
     * The invariant the old reading rested on, pinned: today every segment the gate READS is a literal, so route and request agree.
     *
     * Both positions, because the gate reads both: the area at 2, and at 3 the one segment that decides `profile`'s payout rule,
     * `auction`'s product rule and `business-settings`'s staff rule. A parameter in either place is a segment the client fills in.
     */
    public function test_every_segment_the_gate_reads_is_a_literal_today(): void
    {
        $behindTheGate = 0;
        $chosenByTheClient = [];

        foreach (Route::getRoutes() as $route) {
            // Read as DECLARED, never gathered: gathering builds the route's controller, and a controller built outside the world its
            // constructor needs takes the whole application's providers with it -- here Firebase's, which has no service account in a
            // test and raises a TypeError. `ReadsRouteMiddleware` exists for this and says so in its own docblock.
            if (!in_array('seller_staff_access', $this->declaredMiddleware(route: $route), true)) {
                continue;
            }

            $behindTheGate++;
            $segments = explode('/', trim($route->uri(), '/'));

            if (str_contains($segments[1] ?? '', '{')) {
                $chosenByTheClient[] = $route->uri();

                continue;
            }

            if (in_array($segments[1] ?? '', self::AREAS_THAT_READ_THE_NEXT_SEGMENT, true) && str_contains($segments[2] ?? '', '{')) {
                $chosenByTheClient[] = $route->uri();
            }
        }

        $this->assertGreaterThan(100, $behindTheGate, 'the gate was read off fewer routes than the vendor panel has, so this is measuring the wrong table');
        $this->assertSame([], $chosenByTheClient);
    }

    /**
     * And the reading no longer depends on it. A route with a parameter where the area goes is served at `/vendor/dashboard/...`, which
     * reads as the dashboard -- an area allowed to any active staff member -- while the route itself is mapped by nothing and must be
     * refused.
     */
    public function test_a_parameter_where_the_area_goes_cannot_choose_the_area(): void
    {
        Route::middleware(['seller', 'seller_staff_access'])
            ->get('vendor/{area}/area-probe', static fn (): string => 'reached')
            ->name('vendor.area-probe');

        $this->signInAsStaff($this->holdsNothing)->get('/vendor/dashboard/area-probe')->assertForbidden();
    }

    /** The owner is not a staff member and the gate does not apply to them: the same route answers. */
    public function test_the_owner_still_reaches_a_route_the_map_does_not_name(): void
    {
        Route::middleware(['seller', 'seller_staff_access'])
            ->get('vendor/{area}/area-probe-owner', static fn (): string => 'reached')
            ->name('vendor.area-probe-owner');

        $this->signInAs(self::SELLER)->get('/vendor/dashboard/area-probe-owner')->assertOk();
    }
}
