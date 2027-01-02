<?php

namespace Tests\Feature\Storefront;

use App\Http\Middleware\ResolveStorefront;
use App\Services\Storefront\StorefrontContext;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use InvalidArgumentException;
use Tests\TestCase;

class ResolveStorefrontMiddlewareTest extends TestCase
{
    public function test_the_storefront_alias_points_at_the_resolver_middleware(): void
    {
        $this->assertSame(ResolveStorefront::class, app(Router::class)->getMiddleware()['storefront'] ?? null);
    }

    /**
     * The alias is on the storefront-facing routes (the product, theme and cart routes), on the routes that start a new sale, which also
     * carry the sale gate (GCC-11), and on the three routes that answer a customer's own MONEY. It is in no named group, and it is not on
     * the storefront list or the config route, which must not depend on a storefront.
     *
     * The money routes were added last and start no sale: `customer/info`, `customer/wallet/*` and `customer/loyalty/*`. The balance and
     * the statement they answer belong to one market (E-01, E-04, J-09) and all three controllers already ask `MarketBalanceReader` -- but
     * they carried `auth:api` and nothing else, so the app's `X-Storefront` header never reached them, `StorefrontCatalog::country()`
     * answered null on every one, and the per-market read was wired and unreachable. They are named one by one here, and the rest of the
     * customer group is deliberately NOT bound: binding the group would also narrow the wish list, the comparison and the addresses, and
     * whether those belong to a market is not settled, so a wide bind could hide rows a customer already has.
     *
     * `notifications/*` is bound for the same reason as the money routes and is named here for the same reason: an admin broadcast may be
     * limited to markets (I1-04) and the app's inbox must list its own market's and the unmarked ones only, so `BroadcastMarkets` has to be
     * told which market is being served. Without this binding the header never reaches the controller and the narrowing is wired and
     * unreachable -- which is exactly how the three money routes came to be wired and unreachable.
     *
     * `shipping-method/*` is bound for the same reason again (H1-14): the app's shipping step lists methods and has one of them charged to a
     * cart group, both narrowed to the bound market, and the basket it charges is already the market's of the header.
     *
     * `newsletter` is bound because what it writes is a consent, and a consent is given in one market (`MarketingConsent`): without the binding
     * an address typed in the app of one market would be written down as nobody's, or as the default market's.
     */
    public function test_the_alias_resolves_the_storefront_only_on_storefront_facing_routes(): void
    {
        $router = app(Router::class);
        $kernel = app(HttpKernel::class);

        $this->assertNotContains(ResolveStorefront::class, $kernel->getGlobalMiddleware());
        foreach (['web', 'api'] as $groupName) {
            $this->assertNotContains('storefront', $router->getMiddlewareGroups()[$groupName] ?? [], "The {$groupName} group stays unchanged.");
        }

        $resolving = [];
        $startingASale = [];
        foreach (Route::getRoutes() as $route) {
            if (in_array('storefront', $route->middleware(), true)) {
                $resolving[] = $route->uri();
                if (in_array('storefront.sellable', $route->middleware(), true)) {
                    $startingASale[] = $route->uri();
                }
            }
        }

        $this->assertNotEmpty(array_filter($resolving, fn (string $uri) => str_starts_with($uri, 'api/v1/products')));
        $this->assertNotEmpty(array_filter($resolving, fn (string $uri) => str_starts_with($uri, 'api/v1/theme')));
        $this->assertNotEmpty(array_filter($resolving, fn (string $uri) => str_starts_with($uri, 'api/v1/cart')));
        $this->assertNotEmpty($startingASale);

        // The three money routes, each named: a revert that unbinds one fails here rather than leaving a per-market balance unreachable.
        $answersCustomerMoney = static fn (string $uri): bool => $uri === 'api/v1/customer/info'
            || str_starts_with($uri, 'api/v1/customer/wallet')
            || str_starts_with($uri, 'api/v1/customer/loyalty');
        // The app's inbox of broadcasts, named the same way and for the same reason.
        $listsTheMarketsBroadcasts = static fn (string $uri): bool => str_starts_with($uri, 'api/v1/notifications');
        $this->assertContains('api/v1/customer/info', $resolving, 'the profile answers the market\'s two balances');
        $this->assertNotEmpty(array_filter($resolving, fn (string $uri) => str_starts_with($uri, 'api/v1/customer/wallet')));
        $this->assertNotEmpty(array_filter($resolving, fn (string $uri) => str_starts_with($uri, 'api/v1/customer/loyalty')));
        $this->assertNotEmpty(array_filter($resolving, $listsTheMarketsBroadcasts), 'the app inbox lists this market\'s broadcasts');
        // The app's shipping step: every address of it, because one that is left out lists or charges another market's method.
        $isTheShippingStep = static fn (string $uri): bool => str_starts_with($uri, 'api/v1/shipping-method');
        $this->assertSame(
            [],
            array_values(array_diff(
                array_filter(array_map(static fn ($route): string => $route->uri(), Route::getRoutes()->getRoutes()), $isTheShippingStep),
                $resolving,
            )),
            'an address of the shipping step answers without knowing the market',
        );
        $this->assertNotEmpty(array_filter($resolving, $isTheShippingStep));
        $recordsAMarketsConsent = static fn (string $uri): bool => $uri === 'api/v1/newsletter';
        $this->assertNotEmpty(array_filter($resolving, $recordsAMarketsConsent), 'the consent of the newsletter is written for the market it was given in');
        $showsThePeopleOfTheShop = static fn (string $uri): bool => $uri === 'api/v1/profiles' || str_starts_with($uri, 'api/v1/profiles/');
        $this->assertNotEmpty(array_filter($resolving, $showsThePeopleOfTheShop), 'the page of a person of the shop lists goods of this market at its prices');
        $this->assertNotContains('api/v1/storefronts', $resolving);
        $this->assertNotContains('api/v1/config', $resolving);
        $showsTheWaysToPay = static fn (string $uri): bool => str_starts_with($uri, 'api/v1/pay-plans') || str_starts_with($uri, 'api/v1/payment-options');
        $this->assertNotEmpty(array_filter($resolving, $showsTheWaysToPay), 'the ways to pay and the plans beside a price are those of this market');
        // What a trader asks to be let in, and the group they are in, are of the shop of one market.
        $asksForWholesale = static fn (string $uri): bool => $uri === 'api/v1/customer/wholesale' || str_starts_with($uri, 'api/v1/customer/wholesale/');
        $this->assertNotEmpty(array_filter($resolving, $asksForWholesale));
        foreach ($resolving as $uri) {
            $isApi = str_starts_with($uri, 'api/');
            $isStorefrontFacing = str_starts_with($uri, 'api/v1/products') || str_starts_with($uri, 'api/v1/theme') || str_starts_with($uri, 'api/v1/cart');
            $this->assertTrue(
                !$isApi || $isStorefrontFacing || $answersCustomerMoney($uri) || $listsTheMarketsBroadcasts($uri) || $isTheShippingStep($uri)
                    || $recordsAMarketsConsent($uri) || $showsThePeopleOfTheShop($uri) || $showsTheWaysToPay($uri) || $asksForWholesale($uri) || in_array($uri, $startingASale, true),
                "API route [{$uri}] must not resolve a storefront unless it starts a new sale, answers the customer's own money, lists this market's"
                . ' broadcasts, records a consent given in it, shows the people of the shop with their goods or is the shipping step.',
            );
        }
    }

    /**
     * A2-02: not one route of the customer API's `auth` group resolves a storefront, so none of them can answer differently per market.
     *
     * Asked of the ROUTER and derived from the prefix rather than from a list of endpoint names, because the hazard is a route added
     * later: `register`, `login`, the one-time-code pair and the password-reset chain all write or read the one `users` row, which has
     * no market and must not acquire one through a middleware. The group is also asserted to be non-empty, so a rename of the prefix
     * fails this test instead of making it vacuously true -- the way a scan over a mistyped path passes while watching nothing.
     *
     * TEETH, measured: adding `'storefront'` to the auth group's middleware list in `routes/rest_api/v1/api.php` fails this test.
     */
    public function test_no_route_of_the_api_auth_group_resolves_a_storefront(): void
    {
        $authRoutes = [];
        $resolvingAuthRoutes = [];

        foreach (Route::getRoutes() as $route) {
            if (!str_starts_with($route->uri(), 'api/v1/auth/')) {
                continue;
            }

            $authRoutes[] = $route->uri();

            if (in_array('storefront', $route->middleware(), true) || in_array(ResolveStorefront::class, $route->middleware(), true)) {
                $resolvingAuthRoutes[] = $route->uri();
            }
        }

        $this->assertNotEmpty($authRoutes, 'the auth group was renamed or unmounted: this scan is watching nothing');
        $this->assertContains('api/v1/auth/login', $authRoutes);
        $this->assertContains('api/v1/auth/register', $authRoutes);
        $this->assertSame([], $resolvingAuthRoutes, 'an auth route resolves a storefront, so sign-in or sign-up can differ by market');
    }

    public function test_while_switched_off_a_query_choice_and_a_path_prefix_resolve_to_saudi(): void
    {
        $this->registerProbeRoutes();

        $this->probe('/__storefront-probe?storefront=AE')->assertExactJson(['country' => 'SA', 'currency' => 'SAR']);
        $this->probe('/ae/__storefront-probe')->assertExactJson(['country' => 'SA', 'currency' => 'SAR']);
    }

    public function test_switched_on_with_the_country_inactive_still_resolves_to_saudi(): void
    {
        config(['gcc.storefronts.enabled' => true]);
        $this->registerProbeRoutes();

        $this->probe('/__storefront-probe?storefront=AE')->assertExactJson(['country' => 'SA', 'currency' => 'SAR']);
        $this->probe('/ae/__storefront-probe')->assertExactJson(['country' => 'SA', 'currency' => 'SAR']);
    }

    public function test_switched_on_with_the_country_active_resolves_to_that_country(): void
    {
        config(['gcc.storefronts.enabled' => true, 'gcc.storefronts.countries.AE.active' => true]);
        $this->registerProbeRoutes();

        $this->probe('/__storefront-probe?storefront=AE')->assertExactJson(['country' => 'AE', 'currency' => 'AED']);
        $this->probe('/ae/__storefront-probe')->assertExactJson(['country' => 'AE', 'currency' => 'AED']);
    }

    public function test_an_unknown_code_falls_back_to_the_default_country(): void
    {
        config(['gcc.storefronts.enabled' => true, 'gcc.storefronts.countries.AE.active' => true]);
        $this->registerProbeRoutes();

        $this->probe('/__storefront-probe?storefront=ZZ')->assertExactJson(['country' => 'SA', 'currency' => 'SAR']);
    }

    public function test_an_array_choice_is_ignored_and_the_path_prefix_applies(): void
    {
        config(['gcc.storefronts.enabled' => true, 'gcc.storefronts.countries.AE.active' => true]);
        $this->registerProbeRoutes();

        $this->probe('/ae/__storefront-probe?storefront[]=sa')
            ->assertOk()
            ->assertExactJson(['country' => 'AE', 'currency' => 'AED']);
    }

    public function test_a_keyed_array_choice_is_ignored_and_the_default_applies(): void
    {
        config(['gcc.storefronts.enabled' => true, 'gcc.storefronts.countries.AE.active' => true]);
        $this->registerProbeRoutes();

        $this->probe('/__storefront-probe?storefront[x]=ae')
            ->assertOk()
            ->assertExactJson(['country' => 'SA', 'currency' => 'SAR']);
    }

    public function test_an_array_choice_resolves_to_saudi_while_switched_off(): void
    {
        $this->registerProbeRoutes();

        $this->probe('/ae/__storefront-probe?storefront[]=ae')
            ->assertOk()
            ->assertExactJson(['country' => 'SA', 'currency' => 'SAR']);
    }

    public function test_an_invalid_string_choice_falls_back_to_the_path_and_then_the_default(): void
    {
        config(['gcc.storefronts.enabled' => true, 'gcc.storefronts.countries.AE.active' => true]);
        $this->registerProbeRoutes();

        $this->probe('/ae/__storefront-probe?storefront=XX')->assertOk()->assertExactJson(['country' => 'AE', 'currency' => 'AED']);
        $this->probe('/__storefront-probe?storefront=%00')->assertOk()->assertExactJson(['country' => 'SA', 'currency' => 'SAR']);
        $this->probe('/__storefront-probe?storefront=')->assertOk()->assertExactJson(['country' => 'SA', 'currency' => 'SAR']);
    }

    public function test_while_switched_off_the_header_resolves_to_saudi(): void
    {
        config(['gcc.storefronts.countries.AE.active' => true]);
        $this->registerProbeRoutes();

        $this->probe('/__storefront-probe', ['X-Storefront' => 'AE'])->assertExactJson(['country' => 'SA', 'currency' => 'SAR']);
        $this->probe('/ae/__storefront-probe?storefront=AE', ['X-Storefront' => 'AE'])
            ->assertExactJson(['country' => 'SA', 'currency' => 'SAR']);
    }

    public function test_switched_on_an_active_header_country_is_resolved(): void
    {
        config(['gcc.storefronts.enabled' => true, 'gcc.storefronts.countries.AE.active' => true]);
        $this->registerProbeRoutes();

        $this->probe('/__storefront-probe', ['X-Storefront' => 'ae'])->assertExactJson(['country' => 'AE', 'currency' => 'AED']);
    }

    public function test_the_header_beats_the_path_prefix(): void
    {
        config(['gcc.storefronts.enabled' => true, 'gcc.storefronts.countries.AE.active' => true, 'gcc.storefronts.countries.KW.active' => true]);
        $this->registerProbeRoutes();

        $this->probe('/ae/__storefront-probe', ['X-Storefront' => 'KW'])->assertExactJson(['country' => 'KW', 'currency' => 'KWD']);
    }

    public function test_query_choice_beats_header(): void
    {
        config(['gcc.storefronts.enabled' => true, 'gcc.storefronts.countries.AE.active' => true, 'gcc.storefronts.countries.KW.active' => true]);
        $this->registerProbeRoutes();

        $this->probe('/__storefront-probe?storefront=KW', ['X-Storefront' => 'AE'])->assertExactJson(['country' => 'KW', 'currency' => 'KWD']);
        $this->probe('/__storefront-probe?storefront=XX', ['X-Storefront' => 'AE'])->assertExactJson(['country' => 'AE', 'currency' => 'AED']);
    }

    public function test_unknown_or_inactive_header_falls_back_to_path_then_default(): void
    {
        config(['gcc.storefronts.enabled' => true, 'gcc.storefronts.countries.AE.active' => true]);
        $this->registerProbeRoutes();

        foreach (['ZZ', 'KW', '', '   '] as $headerValue) {
            $this->probe('/ae/__storefront-probe', ['X-Storefront' => $headerValue])
                ->assertExactJson(['country' => 'AE', 'currency' => 'AED']);
            $this->probe('/__storefront-probe', ['X-Storefront' => $headerValue])
                ->assertExactJson(['country' => 'SA', 'currency' => 'SAR']);
        }
    }

    public function test_a_non_string_header_is_ignored(): void
    {
        config(['gcc.storefronts.enabled' => true, 'gcc.storefronts.countries.AE.active' => true, 'gcc.storefronts.countries.KW.active' => true]);
        $this->registerProbeRoutes();

        $this->probe('/ae/__storefront-probe', ['X-Storefront' => ['KW', 'KW']])
            ->assertOk()
            ->assertExactJson(['country' => 'AE', 'currency' => 'AED']);
        $this->probe('/__storefront-probe', ['X-Storefront' => ['KW', 'AE']])
            ->assertOk()
            ->assertExactJson(['country' => 'SA', 'currency' => 'SAR']);
    }

    public function test_while_switched_on_every_api_v1_answer_says_it_varies_by_storefront_even_where_the_storefront_middleware_is_not_bound(): void
    {
        config(['gcc.storefronts.enabled' => true]);

        $response = $this->getJson('/api/v1/storefronts')->assertOk();

        $this->assertContains('X-Storefront', array_map('trim', explode(',', implode(',', $response->headers->all('vary')))));
    }

    public function test_a_route_with_both_storefront_middlewares_says_it_varies_by_storefront_once(): void
    {
        config(['gcc.storefronts.enabled' => true]);
        Route::middleware(['storefront', 'storefront.vary'])->get('/__vary-twice-probe', fn () => response()->json([])->header('Vary', 'Accept-Encoding'));

        $response = $this->getJson('/__vary-twice-probe')->assertOk();

        $listed = array_map('trim', explode(',', implode(',', $response->headers->all('vary'))));
        $this->assertSame(['Accept-Encoding', 'X-Storefront'], $listed);
    }

    public function test_an_answer_that_already_varies_on_everything_is_left_alone(): void
    {
        config(['gcc.storefronts.enabled' => true]);
        Route::middleware(['storefront', 'storefront.vary'])->get('/__vary-star-probe', fn () => response()->json([])->header('Vary', '*'));

        $this->getJson('/__vary-star-probe')->assertOk()->assertHeader('Vary', '*');
    }

    public function test_while_switched_off_no_api_v1_answer_varies_by_storefront(): void
    {
        $response = $this->getJson('/api/v1/storefronts')->assertOk();

        $this->assertNotContains('X-Storefront', array_map('trim', explode(',', implode(',', $response->headers->all('vary')))));
    }

    public function test_while_switched_off_a_missing_or_broken_configuration_still_serves_saudi(): void
    {
        $this->registerProbeRoutes();

        $broken = [
            'no gcc configuration at all (a cached config that predates it)' => null,
            'an unknown default country' => ['storefronts' => ['enabled' => false, 'default_country' => 'XX', 'countries' => ['SA' => ['path' => 'sa', 'currency' => 'SAR', 'active' => true]]]],
            'no countries' => ['storefronts' => ['enabled' => false, 'default_country' => 'SA', 'countries' => []]],
            'an inactive default country' => ['storefronts' => ['enabled' => false, 'default_country' => 'SA', 'countries' => ['SA' => ['path' => 'sa', 'currency' => 'SAR', 'active' => false]]]],
            'only the flag' => ['storefronts' => ['enabled' => false]],
            'a default country without a currency' => ['storefronts' => ['enabled' => false, 'default_country' => 'SA', 'countries' => ['SA' => ['path' => 'sa', 'active' => true]]]],
            'a default country with a null currency' => ['storefronts' => ['enabled' => false, 'default_country' => 'SA', 'countries' => ['SA' => ['path' => 'sa', 'currency' => null, 'active' => true]]]],
            'a default country with a blank currency' => ['storefronts' => ['enabled' => false, 'default_country' => 'SA', 'countries' => ['SA' => ['path' => 'sa', 'currency' => ' ', 'active' => true]]]],
            'a default country without a path' => ['storefronts' => ['enabled' => false, 'default_country' => 'SA', 'countries' => ['SA' => ['currency' => 'SAR', 'active' => true]]]],
            'a default country that is not an array' => ['storefronts' => ['enabled' => false, 'default_country' => 'SA', 'countries' => ['SA' => 'sa']]],
        ];

        foreach ($broken as $case => $gcc) {
            config(['gcc' => $gcc]);

            $this->probe('/__storefront-probe')->assertExactJson(['country' => 'SA', 'currency' => 'SAR']);
            $this->assertSame('SA', StorefrontResolver::fromConfig()->defaultCountry(), $case);
        }
    }

    public function test_while_switched_off_a_valid_configuration_keeps_its_own_default_country(): void
    {
        config(['gcc.storefronts.default_country' => 'AE', 'gcc.storefronts.countries.AE.active' => true]);

        $this->assertSame('AE', StorefrontResolver::fromConfig()->defaultCountry());
    }

    public function test_switched_on_a_country_without_a_path_or_a_usable_currency_fails_loudly(): void
    {
        foreach ([['path' => 'ae', 'active' => false], ['path' => 'ae', 'currency' => null, 'active' => false], ['path' => 'ae', 'currency' => '  ', 'active' => false], ['currency' => 'AED', 'active' => false], 'ae'] as $country) {
            config(['gcc.storefronts.enabled' => true, 'gcc.storefronts.countries.AE' => $country]);

            try {
                StorefrontResolver::fromConfig();
                $this->fail('a country that cannot be served was accepted: ' . json_encode($country));
            } catch (InvalidArgumentException $refusal) {
                $this->assertStringContainsString('[AE]', $refusal->getMessage());
            }
        }
    }

    public function test_switched_on_a_missing_configuration_still_fails_loudly(): void
    {
        config(['gcc' => ['storefronts' => ['enabled' => true]]]);

        $this->expectException(InvalidArgumentException::class);

        StorefrontResolver::fromConfig();
    }

    public function test_switched_on_an_inactive_default_country_fails_the_request_instead_of_serving_another_storefront(): void
    {
        config(['gcc.storefronts.enabled' => true, 'gcc.storefronts.countries.SA.active' => false]);
        $this->registerProbeRoutes();

        $this->expectException(InvalidArgumentException::class);

        $this->probe('/__storefront-probe');
    }

    public function test_no_session_cookie_or_currency_is_written_while_switched_off(): void
    {
        $this->assertWritesNothingToTheVisitor();
    }

    public function test_no_session_cookie_or_currency_is_written_while_switched_on(): void
    {
        config(['gcc.storefronts.enabled' => true, 'gcc.storefronts.countries.AE.active' => true]);

        $this->assertWritesNothingToTheVisitor();
    }

    private function assertWritesNothingToTheVisitor(): void
    {
        $this->registerProbeRoutes();
        $sessionBefore = session()->all();

        $response = $this->probe('/ae/__storefront-probe?storefront=AE');

        $response->assertOk();
        $this->assertSame([], $response->headers->getCookies());
        $this->assertSame($sessionBefore, session()->all());
        $this->assertFalse(session()->has('currency_code'));

        config(['gcc.storefronts.enabled' => true, 'gcc.storefronts.countries.AE.active' => true]);

        $headerResponse = $this->probe('/__storefront-probe', ['X-Storefront' => 'AE']);

        $headerResponse->assertExactJson(['country' => 'AE', 'currency' => 'AED']);
        $this->assertSame([], $headerResponse->headers->getCookies());
        $this->assertSame($sessionBefore, session()->all());
        $this->assertFalse(session()->has('currency_code'));
    }

    private function probe(string $uri, array $headers = []): TestResponse
    {
        return $this->withoutExceptionHandling()->get($uri, $headers);
    }

    private function registerProbeRoutes(): void
    {
        $describeStorefront = fn () => response()->json([
            'country' => app(StorefrontContext::class)->country,
            'currency' => app(StorefrontContext::class)->currency,
        ]);

        Route::middleware('storefront')->get('/__storefront-probe', $describeStorefront);
        Route::middleware('storefront')->get('/ae/__storefront-probe', $describeStorefront);
    }
}
