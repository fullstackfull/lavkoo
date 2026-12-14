<?php

namespace Tests\Feature\Security;

use App\Services\DeveloperPortal\Support\AuthResolver;
use App\Services\Platform\Policy;
use App\Http\Middleware\MonitorRequest;
use App\Http\Middleware\RecordAnalytics;
use App\Http\Middleware\RecordApiResponseShape;
use App\Http\Middleware\RecordHttpTelemetry;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * The ceiling the API enforces is the operator's own figure, it is a bucket per client, and no limiter is registered that nothing declares.
 *
 * `api_requests_per_minute` has been an operator setting since the policy registry was written, labelled
 * "api_requests_allowed_per_minute_per_client" and defaulting to 3,000. Until ROUND 20 it MOVED NOTHING. It was read by a limiter named
 * `global`, and the only occurrence of `throttle:global` anywhere in the tree was a COMMENT -- no route, no group, no module declared it --
 * while the `api` middleware group carried the literal `throttle:3000,1`. An operator who lowered the figure to pace a noisy integration
 * changed a number on a screen and nothing else happened. And the dead limiter carried no `->by()` at all, so had anything declared it, the
 * figure would have been one bucket for the WHOLE PLATFORM: the first client to spend it would have shut the API for everyone, which is the
 * opposite of what the setting's own label says.
 *
 * What these cases hold:
 *
 *  - the `api` group declares the named limiter and carries no literal ceiling of its own;
 *  - the figure is whatever the operator set, read at request time -- asked with TWO different figures, because one would also be passed by
 *    a literal;
 *  - the key is per client, and it is the partition Laravel's own numeric throttle used, so a platform on the default sees no change at all;
 *  - the group really refuses the request after the figure, driven over a route of this test's own that carries nothing but the group;
 *  - and, in both directions, that no limiter is registered which nothing declares and no route declares a limiter nothing registers. That
 *    census is the one that would have caught `global` on the day it was written.
 *
 * The FIGURE cases bind a Policy of their own into the container rather than writing a settings row: what the registry stores, clamps and
 * answers is `PolicyRegistryLegalSeparationTest`'s subject, and what this file is about is the figure reaching the door. The clamp means an
 * operator cannot in fact set this below 60 a minute per client; these cases use smaller numbers so that spending a bucket costs four
 * requests instead of sixty-one.
 */
class TheApiCeilingIsTheOperatorsFigureTest extends TestCase
{
    private const LIMITER = 'api-requests';

    private const PROBE = '_tests/the-api-ceiling';

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        RateLimiter::clear(self::LIMITER);
    }

    public function test_the_api_group_declares_the_limiter_and_carries_no_literal_ceiling_of_its_own(): void
    {
        $group = Route::getMiddlewareGroups()['api'] ?? [];

        $this->assertContains(
            'throttle:' . self::LIMITER,
            $group,
            'the api middleware group does not declare the limiter the operator\'s figure feeds, so api_requests_per_minute moves nothing',
        );

        $literals = array_values(array_filter(
            $group,
            static fn (mixed $item): bool => is_string($item) && preg_match('/^throttle:\d/', $item) === 1,
        ));

        $this->assertSame(
            [],
            $literals,
            'the api group carries a ceiling written as a number beside the operator\'s own, so which of the two applies depends on their order',
        );
    }

    public function test_the_ceiling_is_whatever_figure_the_operator_set(): void
    {
        foreach ([3, 7] as $figure) {
            $this->app->instance(Policy::class, $this->policyAnswering($figure));

            $this->assertSame(
                $figure,
                (int) $this->limitFor(request: Request::create('/api/v1/anything'))->maxAttempts,
                'the API ceiling is not the figure api_requests_per_minute answers with, so the operator\'s setting is decoration',
            );
        }
    }

    public function test_the_ceiling_is_a_bucket_each_and_not_one_for_the_whole_platform(): void
    {
        $this->app->instance(Policy::class, $this->policyAnswering(3));

        $first = $this->limitFor(request: Request::create('/api/v1/anything', server: ['REMOTE_ADDR' => '203.0.113.9']));
        $second = $this->limitFor(request: Request::create('/api/v1/anything', server: ['REMOTE_ADDR' => '198.51.100.4']));

        $this->assertNotSame(
            (string) $first->key,
            (string) $second->key,
            'two source addresses share one bucket, so the first client to spend the figure shuts the API for everyone',
        );

        $this->assertNotSame('', (string) $first->key, 'the limit carries no key at all, which is one bucket for the whole platform');

        $signedIn = Request::create('/api/v1/anything', server: ['REMOTE_ADDR' => '203.0.113.9']);
        $signedIn->setUserResolver(static fn (): Authenticatable => new class implements Authenticatable {
            public function getAuthIdentifierName(): string
            {
                return 'id';
            }

            public function getAuthIdentifier(): int
            {
                return 4242;
            }

            public function getAuthPassword(): string
            {
                return '';
            }

            public function getAuthPasswordName(): string
            {
                return 'password';
            }

            public function getRememberToken(): string
            {
                return '';
            }

            public function setRememberToken($value): void
            {
            }

            public function getRememberTokenName(): string
            {
                return '';
            }
        });

        $this->assertSame(
            '4242',
            (string) $this->limitFor(request: $signedIn)->key,
            'an authenticated caller is not counted by who they are, which is the partition Laravel\'s own numeric throttle used',
        );
    }

    public function test_the_group_refuses_the_request_after_the_operators_figure(): void
    {
        $this->app->instance(Policy::class, $this->policyAnswering(3));
        $this->withoutMiddleware([
            RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class, RecordApiResponseShape::class,
        ]);

        Route::middleware('api')->get(self::PROBE, static fn (): array => ['ok' => true]);

        for ($attempt = 1; $attempt <= 3; $attempt++) {
            $this->assertNotSame(
                429,
                $this->probeFrom('203.0.113.9')->getStatusCode(),
                'request ' . $attempt . ' of the operator\'s three was refused, so the door is tighter than the figure allows',
            );
        }

        $this->assertSame(
            429,
            $this->probeFrom('203.0.113.9')->getStatusCode(),
            'the request past the operator\'s figure was answered, so the ceiling is not enforced',
        );

        $this->assertNotSame(
            429,
            $this->probeFrom('198.51.100.4')->getStatusCode(),
            'another address was refused because the first had spent the figure, which is one bucket for everyone',
        );
    }

    public function test_every_limiter_this_platform_registers_is_declared_by_something(): void
    {
        $declared = $this->middlewareTheApplicationDeclares();
        $orphans = [];

        foreach ($this->limitersRegistered() as $limiter => $where) {
            if (!in_array('throttle:' . $limiter, $declared, true)) {
                $orphans[$limiter] = $where;
            }
        }

        $this->assertSame(
            [],
            $orphans,
            "a limiter is registered that no route and no middleware group declares, so whatever figure it reads moves nothing. This is\n"
            . 'exactly what `global` was: it read api_requests_per_minute, and the only `throttle:global` in the tree was a comment',
        );
    }

    public function test_every_named_limiter_a_route_declares_is_registered(): void
    {
        $registered = array_keys($this->limitersRegistered());
        $missing = [];

        foreach ($this->middlewareTheApplicationDeclares() as $item) {
            if (preg_match('/^throttle:([A-Za-z][A-Za-z0-9_-]*)$/', $item, $named) !== 1) {
                continue;
            }

            if (!in_array($named[1], $registered, true)) {
                $missing[] = $named[1];
            }
        }

        $this->assertSame(
            [],
            array_values(array_unique($missing)),
            'a route declares a named limiter that no provider registers, which is a 500 on the first request to it',
        );
    }

    public function test_the_portal_reports_a_named_limiters_figure_and_not_only_its_name(): void
    {
        $this->app->instance(Policy::class, $this->policyAnswering(7));

        $route = new \Illuminate\Routing\Route(['GET'], self::PROBE, []);
        $route->middleware('throttle:' . self::LIMITER);

        $reported = (new AuthResolver())->rateLimit($route);

        $this->assertSame(
            ['limiter' => self::LIMITER, 'requests' => 7, 'minutes' => 1],
            $reported,
            "the portal reports a named limiter by name with no figure, so its rate-limit section and the 429 of the OpenAPI document\n"
            . 'drop every endpoint whose only limit is the api group\'s -- both skip an endpoint with no `requests`',
        );
    }

    /** The limit the registered limiter answers with for one request. */
    private function limitFor(Request $request): Limit
    {
        $callback = RateLimiter::limiter(self::LIMITER);

        $this->assertNotNull($callback, self::LIMITER . ' is not registered at all, so every request to the api group is a 500');

        $limit = $callback($request);

        $this->assertInstanceOf(Limit::class, $limit, self::LIMITER . ' answers with something that is not a Limit');

        return $limit;
    }

    private function probeFrom(string $address): \Illuminate\Testing\TestResponse
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $address])->getJson('/' . self::PROBE);
    }

    /** A Policy that answers the API figure and nothing else, so the cases above do not depend on how a setting is stored. */
    private function policyAnswering(int $figure): Policy
    {
        return new class($figure) extends Policy {
            public function __construct(private readonly int $figure)
            {
                parent::__construct();
            }

            public function int(string $key): int
            {
                return $key === 'api_requests_per_minute' ? $this->figure : parent::int($key);
            }
        };
    }

    /**
     * Every limiter the application registers, by name, with the file that registers it.
     *
     * Read from the providers' source rather than from the RateLimiter, which keeps its list private.
     *
     * @return array<string, string>
     */
    private function limitersRegistered(): array
    {
        $found = [];

        foreach ($this->providerSources() as $path => $source) {
            preg_match_all("/RateLimiter::for\(\s*'([^']+)'/", $source, $names, PREG_SET_ORDER);

            foreach ($names as $name) {
                $found[$name[1]] = $path;
            }
        }

        $this->assertGreaterThan(
            5,
            count($found),
            'the scan found ' . count($found) . ' registered limiters, which is too few to be the real set: these cases would pass by being empty',
        );

        return $found;
    }

    /** @return array<string, string> */
    private function providerSources(): array
    {
        $sources = [];
        $paths = array_merge(
            glob(base_path('app/Providers/*.php')) ?: [],
            glob(base_path('Modules/*/Providers/*.php')) ?: [],
            glob(base_path('Modules/*/app/Providers/*.php')) ?: [],
        );

        foreach ($paths as $path) {
            $sources[str_replace(base_path() . '/', '', $path)] = (string) file_get_contents($path);
        }

        return $sources;
    }

    /**
     * Every middleware string this application declares: on a route or in a middleware group.
     *
     * The group half matters here -- the api group is where the API's own ceiling is declared, and a route never spells it. The route half
     * is `middleware()` and NOT `gatherMiddleware()` on purpose: gathering instantiates each route's controller to read the middleware it
     * declares in its constructor, which boots a hundred controllers and reads settings out of the database. No controller in this
     * application declares a throttle, so the two halves below are the whole set.
     *
     * @return list<string>
     */
    private function middlewareTheApplicationDeclares(): array
    {
        $declared = [];

        foreach (Route::getRoutes() as $route) {
            foreach ($route->middleware() as $item) {
                $declared[] = is_string($item) ? $item : '';
            }
        }

        foreach (Route::getMiddlewareGroups() as $group) {
            foreach ($group as $item) {
                $declared[] = is_string($item) ? $item : '';
            }
        }

        return array_values(array_unique(array_filter($declared)));
    }
}
