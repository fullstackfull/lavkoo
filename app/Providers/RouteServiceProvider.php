<?php

namespace App\Providers;

use App\Services\Address\MapLookup;
use App\Services\Platform\Policy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use App\Services\Monitoring\VisitorsBehindOneServer;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

class RouteServiceProvider extends ServiceProvider
{
    private const SIGN_IN_PAGES_PER_MINUTE = 60;

    private const ATTEMPTS_AT_AN_ACCOUNT = 30;

    private const MINUTES_OF_AN_ACCOUNT = 10;

    private const STEPS_OF_AN_ACCOUNT_PER_MINUTE = 15;

    /**
     * This namespace is applied to your controller routes.
     *
     * In addition, it is set as the URL generator's root namespace.
     *
     * @var string
     */
    protected $namespace = 'App\Http\Controllers';

    /**
     * The path to the "home" route for your application.
     *
     * @var string
     */
    public const HOME = '/home';

    /**
     * Define your route model bindings, pattern filters, etc.
     *
     * @return void
     */
    public function boot()
    {
        //

        parent::boot();
        $this->configureRateLimiting();
    }

    /**
     * Define the routes for the application.
     *
     * @return void
     */
    public function map()
    {
        $this->mapApiRoutes();
        $this->mapApiv2Routes();
        $this->mapApiv3Routes();
        $this->mapDeliverySyriaRoutes();
        $this->mapFulfillmentWebhookRoutes();
        $this->mapMyFatoorahWebhookRoutes();
        $this->mapPlatformAdminRoutes();

        //$this->mapInstallRoutes();
        //$this->mapUpdateRoutes();

        $this->mapBetaAdminRoutes();
        $this->mapFulfillmentAdminRoutes();
        $this->mapAddressAdminRoutes();
        $this->mapGeographyAdminRoutes();
        $this->mapStorefrontAdminRoutes();
        $this->mapNotificationAccountAdminRoutes();
        $this->mapBetaVendorRoutes();
        $this->mapSellerCenterRoutes();
        $this->mapMemberRoutes();
        $this->mapBetaWebRoutes();
    }

    /**
     * Define the "web" routes for the application.
     *
     * These routes all receive session state, CSRF protection, etc.
     *
     * @return void
     */

    protected function mapInstallRoutes()
    {
        Route::middleware('web')
            ->namespace($this->namespace)
            ->group(base_path('routes/install.php'));
    }

    protected function mapUpdateRoutes()
    {
        Route::middleware('web')
            ->namespace($this->namespace)
            ->group(base_path('routes/update.php'));
    }

    /**
     * Define the "api" routes for the application.
     *
     * These routes are typically stateless.
     *
     * @return void
     */
    protected function mapApiRoutes()
    {
        Route::prefix('api')
            ->middleware('api')
            ->namespace($this->namespace)
            ->group(base_path('routes/rest_api/v1/api.php'));
    }

    protected function mapApiv2Routes()
    {
        Route::prefix('api')
            ->middleware('api')
            ->namespace($this->namespace)
            ->group(base_path('routes/rest_api/v2/api.php'));
    }

    protected function mapApiv3Routes()
    {
        Route::prefix('api')
            ->middleware('api')
            ->namespace($this->namespace)
            ->group(base_path('routes/rest_api/v3/seller.php'));

        Route::prefix('api')
            ->middleware('api')
            ->group(base_path('routes/rest_api/v3/member.php'));
    }

    /**
     * Delivery Syria inbound status webhook (optional courier integration).
     *
     * Kept in its own file, outside the versioned v1/v2/v3 groups, so the courier's exact spec URL
     * resolves — POST /api/delivery-syria/orders/update-status — with no version segment.
     */
    protected function mapDeliverySyriaRoutes(): void
    {
        Route::prefix('api')
            ->middleware('api')
            ->namespace($this->namespace)
            ->group(base_path('routes/rest_api/delivery_syria.php'));
    }

    /**
     * Provider fulfillment webhooks. Under the `api` prefix but outside the `api` middleware group —
     * see routes/rest_api/fulfillment_webhooks.php for why.
     */
    protected function mapFulfillmentWebhookRoutes(): void
    {
        Route::prefix('api')
            ->namespace($this->namespace)
            ->group(base_path('routes/rest_api/fulfillment_webhooks.php'));
    }

    /**
     * The MyFatoorah payment webhook. Same reasoning as the fulfillment webhooks: under the `api`
     * prefix, outside the `api` middleware group, authenticated by a signature in the controller.
     */
    protected function mapMyFatoorahWebhookRoutes(): void
    {
        Route::prefix('api')
            ->namespace($this->namespace)
            ->group(base_path('routes/rest_api/myfatoorah_webhook.php'));
    }

    /**
     * The platform admin API (GCC-20). Under the `api` prefix but outside the `api` middleware group, which records a telemetry row and a
     * response shape for every request; its own middleware decide whether the API exists at all.
     */
    protected function mapPlatformAdminRoutes(): void
    {
        Route::prefix('api')
            ->namespace($this->namespace)
            ->group(base_path('routes/rest_api/platform_admin.php'));
    }

    /**
     * Define the "beta" routes for the application.
     *
     * These routes all receive session state, CSRF protection, etc.
     *
     * @return void
     */

    /**
     * The Seller Center, the redesigned screens the seller operates the shop from.
     *
     * Mounted on `/vendor` beside the classic panel rather than on a prefix of its own, because
     * there is one seller panel and not two.
     *
     * **Loaded after the classic panel, deliberately.** Both files mount on the same prefix, and
     * the first matching route wins — so this order is what makes the redesign additive: a new
     * screen here can never shadow a page that already works. The reverse order would mean every
     * route added to a later wave silently taking over whatever classic URL it happened to
     * resemble. `SellerCenterRouteCollisionTest` holds the line.
     *
     * Still before the web routes, so the panel's prefix wins over any catch-all the storefront
     * declares.
     */
    protected function mapSellerCenterRoutes(): void
    {
        Route::middleware('web')
            ->namespace($this->namespace)
            ->group(base_path('routes/seller/routes.php'));
    }

    /** The own page of a person who recommends and does not sell: a door and a guard of their own, beside the panel of the sellers and never inside it. */
    protected function mapMemberRoutes(): void
    {
        Route::middleware('web')->group(base_path('routes/member/routes.php'));
    }

    protected function mapBetaAdminRoutes(): void
    {
        Route::middleware('web')
            ->namespace($this->namespace)
            ->group(base_path('routes/admin/routes.php'));
    }
    /** Integration Center and the M5AZN / Torod Point admin pages. */
    protected function mapFulfillmentAdminRoutes(): void
    {
        Route::middleware('web')
            ->namespace($this->namespace)
            ->group(base_path('routes/admin/fulfillment.php'));
    }

    /** The unified Saudi address: mode, regions, cities, the review of old addresses and the data import. */
    protected function mapAddressAdminRoutes(): void
    {
        Route::middleware('web')
            ->namespace($this->namespace)
            ->group(base_path('routes/admin/addresses.php'));
    }

    /** The directory of places: the world from a country down to a quarter, and how it comes in. */
    protected function mapGeographyAdminRoutes(): void
    {
        Route::middleware('web')
            ->namespace($this->namespace)
            ->group(base_path('routes/admin/geography.php'));
    }

    /** The storefronts of the platform: their lifecycle and their legal texts. */
    protected function mapStorefrontAdminRoutes(): void
    {
        Route::middleware('web')
            ->namespace($this->namespace)
            ->group(base_path('routes/admin/storefronts.php'));
    }

    /** The mail, SMS, WhatsApp and push accounts of each market, and the test send that proves one works. */
    protected function mapNotificationAccountAdminRoutes(): void
    {
        Route::middleware('web')
            ->namespace($this->namespace)
            ->group(base_path('routes/admin/notification-accounts.php'));
    }

    protected function mapBetaVendorRoutes(): void
    {
        Route::middleware('web')
            ->namespace($this->namespace)
            ->group(base_path('routes/vendor/routes.php'));
    }
    protected function mapBetaWebRoutes(): void
    {
        Route::middleware(['web', 'storefront', 'storefront.session', 'logUserBrowsingNavigation'])
            ->namespace($this->namespace)
            ->group(base_path('routes/web/routes.php'));
    }

    /**
     * Configure the rate limiters for the application.
     */
    /**
     * The two limiters the whole platform throttles by.
     *
     * Both used to be literals — `throttle:20,1` repeated across six route files and a global
     * `perMinute(3000)` that v1's own routes described as "effectively none". Tightening the login
     * limiter while under attack is a posture change an operator makes in minutes, so it is a
     * setting, read at request time rather than baked into the route table at boot.
     */
    protected function configureRateLimiting(): void
    {
        // MyFatoorah retries a delivery up to five times over three minutes, and a busy store can have
        // many invoices changing state at once, so the limit is generous: it is here to stop a flood,
        // not to pace a provider that is behaving.
        RateLimiter::for('myfatoorah-webhooks', static fn (Request $request): Limit => Limit::perMinute(600)->by($request->ip()));

        // A company's own notification address (D2-09) gets a limiter of its own, with TWO limits.
        //
        // Deliveries arrive from the gateway's own hosts, so every company's address and the platform's are a handful of source addresses between them.
        // Under one bucket keyed by address alone, one market's retry storm spends the allowance of all the others and of the platform address with it.
        // The per-account limit gives each address its own allowance, so a storm at one is bounded to that one. Naming this limiter separately is what
        // takes the platform address out of the shared bucket: a named limiter's key carries its own name.
        //
        // The per-address limit stays at 600, the same ceiling as before, and that is deliberate: it is the limit a prober would meet, and a prober
        // chooses the token in the path. Keyed by the token ALONE, varying it would buy an unlimited number of requests from one address, so the
        // address ceiling is kept and the token limit sits inside it. Whether that ceiling should be raised so six markets' simultaneous retries do not
        // share one 600 is a posture number, and posture is the owner's; it is recorded on the pull request rather than chosen here.
        RateLimiter::for('payment-account-webhooks', static fn (Request $request): array => [
            Limit::perMinute(600)->by('account:' . (string) $request->route('account')),
            Limit::perMinute(600)->by('ip:' . (string) $request->ip()),
        ]);

        // A buy-now-pay-later provider's notification address (D2-09). Two buckets, as the per-company address above
        // has: one per provider, so a storm from one does not spend another's allowance, and one per source address.
        // The route refuses every delivery while `gcc.payments.bnpl.mode` is `off`, which is how it ships, so this
        // limit protects a path nothing reaches yet -- registered now because a limiter added at the same time as
        // the adapter is a limiter somebody has to remember.
        RateLimiter::for('bnpl-notifications', static fn (Request $request): array => [
            Limit::perMinute(600)->by('bnpl:' . (string) $request->route('provider')),
            Limit::perMinute(600)->by('ip:' . (string) $request->ip()),
        ]);

        // The payment-status endpoint the app polls. The `api` group allows the operator's figure, 3000 a
        // minute by default, which is far too generous for a route that can cost one MyFatoorah read per
        // request. The app's own polling tops out near ten requests per payment, so this leaves plenty of
        // room for several customers behind one address while cutting the ceiling by a factor of thirty.
        RateLimiter::for('myfatoorah-status', static fn (Request $request): Limit => Limit::perMinute(90)->by($request->ip()));

        /*
         * THE GATEWAY RETURN AND CALLBACK ROUTES. Forty-nine of them sit in one group in
         * routes/web/routes.php -- one `pay`, `success`, `failed`, `cancel` or `callback` per gateway
         * -- and NOT ONE carried a limit. Twelve are POST routes that stand the CSRF check down,
         * because the caller is a gateway and not a browser holding a session, so they were reachable
         * by anyone at any rate.
         *
         * 600 a minute per source address, the same posture number this file already uses for the
         * MyFatoorah webhook, and for the same reason: it is here to stop a flood, not to pace a
         * gateway that is behaving. A customer coming back from a gateway makes one or two requests; a
         * gateway retrying a callback makes a handful. Several customers behind one carrier address
         * stay far under it.
         *
         * KEYED BY SOURCE ADDRESS AND BY NOTHING THE CALLER CHOOSES. A key taken from the path or the
         * body -- the gateway name, a payment id -- would let one prober vary it and buy an unlimited
         * number of requests from one address, which is the opposite of a limit.
         */
        RateLimiter::for('public-payment-endpoints', static fn (Request $request): Limit => Limit::perMinute(600)->by($request->ip()));

        /*
         * THE API's OWN CEILING, and the operator's figure for it.
         *
         * `api_requests_per_minute` has been an operator setting since the policy registry was written, labelled
         * "api_requests_allowed_per_minute_per_client" and defaulting to 3,000. Until ROUND 20 it moved NOTHING: it was
         * read by a limiter named `global` that NO ROUTE DECLARED -- the only mention of `throttle:global` in the tree
         * was a comment -- while the `api` middleware group carried the literal `throttle:3000,1`. An operator who
         * lowered it to pace a noisy integration changed a number on a screen and nothing else. And had anything ever
         * declared that limiter, it carried no `->by()` at all, so it would have been ONE BUCKET FOR THE WHOLE
         * PLATFORM: the first client to spend the figure would have shut the API for everyone, which is the opposite of
         * what its own label says.
         *
         * The `api` group now declares this limiter, so the figure a person sets is the figure the API enforces.
         *
         * THE PARTITION IS THE ONE LARAVEL'S OWN NUMERIC THROTTLE USED, deliberately and to the letter: the
         * authenticated identifier where there is one, otherwise the route's domain and the source address, which is
         * `ThrottleRequests::resolveRequestSignature()` written out. A platform on the default 3,000 therefore sees no
         * change of any kind -- same ceiling, same buckets -- and what changed is only that the operator's figure now
         * reaches the door. The figure cannot be set below 60 a minute per client (`PolicyRegistry`), so the tightest
         * an operator can make this is one request a second each.
         */
        RateLimiter::for('api-requests', static fn (Request $request): Limit => Limit::perMinute(
            $request->user() ? app(Policy::class)->int('api_requests_per_minute') : self::ofAnAddress($request, app(Policy::class)->int('api_requests_per_minute')),
        )->by($request->user()?->getAuthIdentifier() ?? $request->route()?->getDomain() . '|' . $request->ip()));

        // The map questions of the apps, each paid for with the shop's own key. The installed apps read an empty answer of the map and break on a refusal, so a
        // visitor over the limit is told what the map itself says when it has nothing.
        //
        // Many people may stand behind one address (a mobile network, a proxy the shop does not name), so an address has a much higher figure, and the lower one
        // belongs to the customer or the installed app that asks.
        RateLimiter::for('map-lookups', static function (Request $request): array {
            $policy = app(Policy::class);
            $nothingFound = static fn (Request $request): JsonResponse => match (true) {
                $request->is('*/place-api-autocomplete') => response()->json(['suggestions' => []]),
                $request->is('*/geocode-api') => response()->json(['results' => [], 'status' => 'OVER_QUERY_LIMIT']),
                default => response()->json(['errors' => [['code' => 'limit', 'message' => translate('too_many_requests')]]], 429),
            };
            $visitor = MapLookup::visitorOf(request: $request);

            return [
                ...($visitor === null ? [] : [
                    Limit::perMinute($policy->int(MapLookup::PER_MINUTE))->by('minute|' . $visitor)->response($nothingFound),
                    Limit::perDay($policy->int(MapLookup::PER_DAY))->by('day|' . $visitor)->response($nothingFound),
                ]),
                Limit::perMinute($policy->int(MapLookup::OF_AN_ADDRESS_PER_MINUTE))->by('minute|ip:' . $request->ip())->response($nothingFound),
                Limit::perDay($policy->int(MapLookup::OF_AN_ADDRESS_PER_DAY))->by('day|ip:' . $request->ip())->response($nothingFound),
            ];
        });

        // Reading a place follows a search that was counted, and the installed app waits for ever where it is refused: only the figure of an address holds it, in a count of its own.
        RateLimiter::for('map-places', static fn (Request $request): array => [
            Limit::perMinute(app(Policy::class)->int(MapLookup::OF_AN_ADDRESS_PER_MINUTE))->by('minute|' . $request->ip()),
            Limit::perDay(app(Policy::class)->int(MapLookup::OF_AN_ADDRESS_PER_DAY))->by('day|' . $request->ip()),
        ]);

        // Opening the form is not an attempt: counted together, a person who opened it and mistyped twice was shut out. The pages keep a limit of their own, because the address of the
        // administration's form is itself something to be guessed.
        //
        // An account has a limit of its own beside that of the address, because a guess sent from many addresses is under every one of theirs.
        RateLimiter::for('auth', static function (Request $request): Limit|array {
            $attempts = app(Policy::class)->int('auth_attempts_per_minute');

            if ($request->isMethodSafe()) {
                return Limit::perMinute(self::ofAnAddress($request, max(self::SIGN_IN_PAGES_PER_MINUTE, $attempts)))->by('pages|' . $request->ip());
            }

            return self::besideTheAccount(request: $request, ofTheAddress: Limit::perMinute(self::ofAnAddress($request, $attempts))->by($request->ip()));
        });

        // The other steps of an account on the website: registering, a code, a new password. More than signing in is allowed, because one registration
        // takes several of them; the account that is named has the same limit of its own.
        RateLimiter::for('auth-steps', static fn (Request $request): Limit|array => $request->isMethodSafe() ? Limit::none() : self::besideTheAccount(
            request: $request,
            ofTheAddress: Limit::perMinute(self::ofAnAddress($request, max(self::STEPS_OF_AN_ACCOUNT_PER_MINUTE, app(Policy::class)->int('auth_attempts_per_minute'))))->by($request->ip()),
        ));
    }

    private static function ofAnAddress(Request $request, int $ofOneVisitor): int
    {
        return app(VisitorsBehindOneServer::class)->limitOfAnAddress(request: $request, ofOneVisitor: $ofOneVisitor);
    }

    /** @return Limit|list<Limit> the limit of the address, and one of the account where the request names one */
    private static function besideTheAccount(Request $request, Limit $ofTheAddress): Limit|array
    {
        $account = collect(['email', 'email_or_phone', 'phone', 'user_id', 'user_identity', 'identity'])
            ->map(static fn (string $field): mixed => $request->input($field))
            ->first(static fn (mixed $name): bool => is_scalar($name) && $name !== '');

        return $account === null ? $ofTheAddress : [
            $ofTheAddress,
            Limit::perMinutes(self::MINUTES_OF_AN_ACCOUNT, self::ATTEMPTS_AT_AN_ACCOUNT)
                ->by('account|' . $request->path() . '|' . hash('sha256', mb_strtolower(trim((string) $account)))),
        ];
    }
}
