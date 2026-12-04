<?php

namespace Tests\Feature\Storefront;

use App\Http\Middleware\DetectMobile;
use App\Http\Middleware\FileSessionPerStorefront;
use App\Http\Middleware\GuestMiddleware;
use App\Http\Middleware\Localization;
use App\Http\Middleware\LogUserBrowsingNavigationMiddleware;
use App\Http\Middleware\MaintenanceModeMiddleware;
use App\Http\Middleware\MonitorRequest;
use App\Http\Middleware\RecordAnalytics;
use App\Http\Middleware\RecordHttpTelemetry;
use App\Http\Middleware\ResolveStorefront;
use App\Services\Storefront\StorefrontContext;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * The website's own routes bind the storefront context through the one group that loads them (A-02, `RouteServiceProvider::mapBetaWebRoutes`).
 *
 * The tracker row for this criterion read `RouteServiceProvider::mapBetaWebRoutes adds the alias; no test asserts it on the web group`, which
 * was true, and which makes the criterion unfalsifiable: a middleware taken off one group in a provider breaks no test, because nothing was
 * reading that group.
 *
 * **Why none of this is asserted against a literal list I typed.** The group's middleware is a literal in the provider, so a test spelling the
 * same literal proves only that I can copy. Each case here reads the group OFF THE REGISTERED ROUTE TABLE instead -- the table the provider
 * actually built -- and the behavioural case runs a probe route under whatever middleware the real group carries. Take `storefront` out of the
 * provider and the probe inherits the shorter list, binds no context and fails, which is the thing worth knowing.
 *
 * Only `ResolveStorefront` ever binds a `StorefrontContext`; nothing else in `app/` or `Modules/` does. That is what makes the container a
 * witness of whether the middleware ran.
 */
class WebRoutesBindTheStorefrontThroughTheirGroupTest extends TestCase
{
    /** A route this installation certainly serves from `routes/web/routes.php`: the home page, `Route::get('/', 'index')->name('home')`. */
    private const ANCHOR = 'home';

    private const STOREFRONT = 'storefront';

    private const SESSION = 'storefront.session';

    /** The alias only this group carries, which is how the group is recognised without reading the list being asserted. */
    private const NAVIGATION = 'logUserBrowsingNavigation';

    private function routeServiceProvider(): string
    {
        return (string) file_get_contents(base_path('app/Providers/RouteServiceProvider.php'));
    }

    // ---- the behaviour: a request through this group arrives with a storefront ---------------------------------------

    /**
     * The rest of the `web` group, switched off around the one middleware this file is about -- the same list its sibling
     * `ThePreviewMarkIsWhereTheWebGroupPutsItTest` switches off, and for the same reason: each of these reads settings, writes telemetry or
     * records a visit, so a probe route carrying the real group needs the installation's tables for reasons that have nothing to do with
     * resolving a storefront. `ResolveStorefront` and `FileSessionPerStorefront` are left running, because they are the subject.
     */
    private function withoutTheGroupsOtherWork(): void
    {
        $this->withoutMiddleware([
            Localization::class, DetectMobile::class, RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class,
            GuestMiddleware::class, MaintenanceModeMiddleware::class, LogUserBrowsingNavigationMiddleware::class,
        ]);
    }

    /**
     * The group's own middleware, lifted off the route table and run over a probe. Nothing is typed here that the provider also types,
     * so this fails when the provider stops binding the context -- which is the only way to notice.
     */
    public function test_a_request_through_the_web_groups_middleware_arrives_with_a_storefront_context(): void
    {
        $this->withoutTheGroupsOtherWork();

        $theWebGroup = Route::getRoutes()->getByName(self::ANCHOR)?->middleware();

        $this->assertNotNull($theWebGroup, 'the home route is gone, so this is measuring the wrong route table');
        $this->assertFalse(app()->bound(StorefrontContext::class), 'the context must not already be bound, or this test witnesses nothing');

        Route::middleware($theWebGroup)->get('storefront-binding-probe', static fn (): string => 'reached')->name('storefront.binding.probe');

        $this->get('/storefront-binding-probe')->assertOk()->assertSee('reached');

        $this->assertTrue(app()->bound(StorefrontContext::class), 'a request served by the web group must arrive with a storefront bound');
        $this->assertInstanceOf(StorefrontContext::class, app(StorefrontContext::class));
    }

    /** The same probe without that group binds nothing: the context comes from the middleware and not from booting the application. */
    public function test_a_request_outside_that_group_binds_no_storefront_context(): void
    {
        $this->withoutTheGroupsOtherWork();

        Route::middleware(['web'])->get('plain-web-probe', static fn (): string => 'reached')->name('plain.web.probe');

        $this->get('/plain-web-probe')->assertOk();

        $this->assertFalse(app()->bound(StorefrontContext::class));
    }

    // ---- the whole group, not one route of it -----------------------------------------------------------------------

    /**
     * The website's route file is loaded by exactly ONE group, and that group binds the storefront.
     *
     * This is the hole the route table cannot show, and it is why the criterion says "through the web route group": a SECOND group loading
     * the same file without the aliases would register the same 175 paths again, with no storefront resolved, and every runtime census
     * below would still pass -- the routes carrying the navigation alias would all be correct and the duplicates would simply not carry it.
     * So this is read off the provider's source, which is the only place the answer lives.
     *
     * Asserted as a count rather than as a spelling: the group's own middleware is not matched against a literal, only the fact that both
     * aliases appear in the `Route::middleware([...])` that opens the one group loading this file.
     */
    public function test_the_web_route_file_is_loaded_by_one_group_and_that_group_binds_the_storefront(): void
    {
        $provider = $this->routeServiceProvider();

        $this->assertSame(
            1,
            substr_count($provider, "base_path('routes/web/routes.php')"),
            'the website route file is loaded more than once: a second group can serve every one of its paths with no storefront resolved',
        );

        preg_match("/Route::middleware\(\[([^\]]*)\]\)[^;]*base_path\('routes\/web\/routes\.php'\)/s", $provider, $theGroup);

        $this->assertNotEmpty($theGroup, 'the one group loading the website route file no longer opens with a middleware list');
        $this->assertStringContainsString("'" . self::STOREFRONT . "'", $theGroup[1]);
        $this->assertStringContainsString("'" . self::SESSION . "'", $theGroup[1]);
    }

    /** And read the other way round: no route carrying this group's navigation middleware is missing the storefront binding. */
    public function test_no_route_of_the_navigating_group_is_missing_the_storefront_binding(): void
    {
        $inTheGroup = 0;
        $without = [];

        foreach (Route::getRoutes() as $route) {
            $middleware = $route->middleware();

            if (!in_array(self::NAVIGATION, $middleware, true)) {
                continue;
            }

            $inTheGroup++;

            if (!in_array(self::STOREFRONT, $middleware, true) || !in_array(self::SESSION, $middleware, true)) {
                $without[] = $route->uri();
            }
        }

        $this->assertGreaterThan(100, $inTheGroup, 'the navigating group holds fewer routes than the website has');
        $this->assertSame([], $without);
    }

    // ---- naming is not reaching -------------------------------------------------------------------------------------

    /** An alias on a route is a string. These are the classes it has to reach, and an alias pointing nowhere runs nothing. */
    public function test_both_aliases_reach_the_middleware_they_name(): void
    {
        $aliases = app('router')->getMiddleware();

        $this->assertSame(ResolveStorefront::class, $aliases[self::STOREFRONT] ?? null);
        $this->assertSame(FileSessionPerStorefront::class, $aliases[self::SESSION] ?? null);
    }
}
