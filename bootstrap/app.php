<?php

use App\Http\Middleware\ActivationCheckMiddleware;
use App\Http\Middleware\AdminMiddleware;
use App\Http\Middleware\APIGuestMiddleware;
use App\Http\Middleware\APILocalizationMiddleware;
use App\Http\Middleware\CustomerMiddleware;
use App\Http\Middleware\DatabaseRefreshMiddleware;
use App\Http\Middleware\DeliveryManAuth;
use App\Http\Middleware\EnsureLegacySellerTokenIsApproved;
use App\Http\Middleware\GuestMiddleware;
use App\Http\Middleware\InstallationMiddleware;
use App\Http\Middleware\MaintenanceModeMiddleware;
use App\Http\Middleware\ModulePermissionMiddleware;
use App\Http\Middleware\SellerApiAuthMiddleware;
use App\Http\Middleware\SellerMiddleware;
use App\Services\Http\OutsideServiceDidNotAnswer;
use App\Services\Seo\AddressNotFound;
use App\Services\Staff\AdminStepUp;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\Middleware\CheckForMaintenanceMode;
use Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull;
use Illuminate\Foundation\Http\Middleware\TrimStrings;
use Illuminate\Foundation\Http\Middleware\ValidatePostSize;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/*
| Asset-path mode for CLI / queue context.
|
| The web entry scripts (public/index.php, index.php) define DOMAIN_POINTED_DIRECTORY
| per deployment *before* requiring this file. Console processes (queue:work,
| schedule:run) never load those entry scripts, so the constant was undefined in
| CLI — and any asset-URL generation off the queue (e.g. a queued notification
| building a product thumbnail URL via dynamicStorage()) fatally errored. Define
| the conventional default here when a web entry hasn't already set it, so CLI
| matches web. Deployments that point the domain at the project root can override
| this by exporting DOMAIN_POINTED_DIRECTORY in the worker environment.
*/
if (!defined('DOMAIN_POINTED_DIRECTORY')) {
    define('DOMAIN_POINTED_DIRECTORY', env('DOMAIN_POINTED_DIRECTORY', 'public'));
}

return Application::configure(basePath: dirname(__DIR__))
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->use([
            TrustProxies::class,
            \App\Http\Middleware\SayHowAPageMayBeUsed::class,
            \App\Http\Middleware\KeepTheSignInOnHttps::class,
            CheckForMaintenanceMode::class,
            ValidatePostSize::class,
            TrimStrings::class,
            ConvertEmptyStringsToNull::class,
            DatabaseRefreshMiddleware::class,
            // Before routing, because that is the only moment a path can still be changed: it serves `/kw/...` as the Kuwaiti storefront's
            // own page by taking the market's segment off and letting the router match the rest against the one route table (A1-05). Before
            // CORS and the monitor as well, so both see the path the route was matched on rather than the market in front of it. It does
            // nothing at all while GCC_STOREFRONT_PATHS is off.
            \App\Http\Middleware\ServeStorefrontPathPrefix::class,
            \Illuminate\Http\Middleware\HandleCors::class,
            // Global, not group-scoped: a request that matches no route never enters the web or api
            // group, so every 404 — a broken link, a scanner sweeping the site — was invisible to
            // monitoring, and the __unmatched__ series the recorder documents could not be reached.
            // Out here it also measures the whole pipeline rather than the part inside the group.
            // It binds a context on first pass and skips on the second, so the group entries below
            // cost a container lookup and record nothing twice.
            \App\Http\Middleware\MonitorRequest::class,
        ]);
        $middleware->group('web', [
            \App\Http\Middleware\EncryptCookies::class,
            \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
            \App\Http\Middleware\StartSessionThatStaysEnded::class,
            \Illuminate\View\Middleware\ShareErrorsFromSession::class,
            \App\Http\Middleware\VerifyCsrfToken::class,
            // A GET is asked no token, so the few that write are refused when the page of another site asks for them.
            \App\Http\Middleware\RefuseAForeignAskForAChange::class,
            \Illuminate\Routing\Middleware\SubstituteBindings::class,
            \App\Http\Middleware\Localization::class,
            \App\Http\Middleware\DetectMobile::class,
            // Before the operator's own redirect rules: a market paused in mode "redirect" has no page at either end of such a rule, so its
            // visitors are taken to the same page on the default storefront and that storefront's rules apply there (I2-15). It answers
            // nothing while storefronts are off or while no market is paused in that mode.
            \App\Http\Middleware\RedirectStoppedStorefront::class,
            \App\Http\Middleware\ApplySeoRedirects::class,
            // A previewed draft is a real storefront response with an unpublished page in it. This
            // keeps that page out of search results and shared caches for as long as the token
            // that summoned it is alive.
            \App\Http\Middleware\NoIndexThemePreview::class,
            // Theme Studio shows a draft in the other language and direction without changing the language of the admin beside it.
            \App\Http\Middleware\PreviewThemeInLanguage::class,
            // A storefront that is switched on but not yet allowed to sell is a market being prepared. It stays reachable to whoever
            // is preparing it and stays out of search results until it is live (B-17).
            \App\Http\Middleware\NoIndexUnlaunchedStorefront::class,
            \App\Http\Middleware\RecordHttpTelemetry::class,
            // Operational monitoring. Separate from RecordHttpTelemetry on purpose: that one keeps
            // a row per request for visits and sources, this one only ever increments counters in
            // the current minute and never writes a row on the request path.
            \App\Http\Middleware\MonitorRequest::class,
            // Behavioural analytics. The request log above knows how much traffic there was and
            // how fast it was served; this knows what a person did, on which visit, and whether it
            // led to a sale. Both writes happen after the response has been sent.
            \App\Http\Middleware\RecordAnalytics::class,
            // The auction pages come from an add-on whose routes carry none of the storefront's own middleware, so the market is asked here (B-02).
            // Last, because it can answer 404: that answer is then marked as a preview, and recorded, like any other.
            \App\Http\Middleware\EnsureAuctionsAreOffered::class,
            // A list that leaves a panel as a file leaves a line in the audit trail.
            \App\Http\Middleware\RecordWhatIsDownloaded::class,
            // Prices are worked out in the name of who is signed in, on the website and in the app of the customers and at no other door.
            \App\Http\Middleware\SellAtTheCustomersPrices::class,
        ]);
        $middleware->group('api', [
            // The operator's own ceiling, `api_requests_per_minute`, read at request time and keyed per
            // client. It was the literal `throttle:3000,1` until ROUND 20, while the setting of that name
            // fed a limiter no route declared; the limiter's docblock in RouteServiceProvider says what
            // changed and what deliberately did not.
            'throttle:api-requests',
            \Illuminate\Routing\Middleware\SubstituteBindings::class,
            \App\Http\Middleware\EnsureAuctionsAreOffered::class,
            \App\Http\Middleware\RecordHttpTelemetry::class,
            \App\Http\Middleware\MonitorRequest::class,
            \App\Http\Middleware\RecordAnalytics::class,
            // What each endpoint answers with, learned from what it answers with. The API returns
            // JSON directly rather than through Resource classes, so there is no type to reflect —
            // this is the only way the portal can describe a response without somebody typing it.
            \App\Http\Middleware\RecordApiResponseShape::class,
            \App\Http\Middleware\SellAtTheCustomersPrices::class,
        ]);
        /*
        |--------------------------------------------------------------------------
        | Route Middleware (Aliases)
        |--------------------------------------------------------------------------
        */
        $middleware->alias([
            'auth' => \App\Http\Middleware\Authenticate::class,
            'auth.basic' => \Illuminate\Auth\Middleware\AuthenticateWithBasicAuth::class,
            'bindings' => SubstituteBindings::class,
            'cache.headers' => \Illuminate\Http\Middleware\SetCacheHeaders::class,
            'can' => \Illuminate\Auth\Middleware\Authorize::class,
            'guest' => \App\Http\Middleware\RedirectIfAuthenticated::class,
            'password.confirm' => \Illuminate\Auth\Middleware\RequirePassword::class,
            'signed' => \Illuminate\Routing\Middleware\ValidateSignature::class,
            'throttle' => \Illuminate\Routing\Middleware\ThrottleRequests::class,
            'verified' => \Illuminate\Auth\Middleware\EnsureEmailIsVerified::class,
            'admin' => AdminMiddleware::class,
            'seller' => SellerMiddleware::class,
            'member' => \App\Http\Middleware\MemberMiddleware::class,
            // The same person in the app of the sellers, by a token that opens nothing else.
            'member_api' => \App\Http\Middleware\MemberApiMiddleware::class,
            'seller_staff_access' => \App\Http\Middleware\SellerStaffAccessMiddleware::class,
            // Puts the web session's seller principal on the request, so the API's permission gate
            // and audit actor serve the panel too rather than a second authorization system.
            'seller_center' => \App\Http\Middleware\SellerCenterContext::class,
            'customer' => CustomerMiddleware::class,
            'module' => ModulePermissionMiddleware::class,
            'installation-check' => InstallationMiddleware::class,
            'actch' => ActivationCheckMiddleware::class,
            'api_lang' => APILocalizationMiddleware::class,
            'maintenance_mode' => MaintenanceModeMiddleware::class,
            'delivery_man_auth' => DeliveryManAuth::class,
            'seller_api_auth' => SellerApiAuthMiddleware::class,
            'legacy_seller_approved' => EnsureLegacySellerTokenIsApproved::class,
            // Enforced on the route, never by hiding a menu item.
            'seller_can' => \App\Http\Middleware\EnsureSellerPermission::class,
            // Leads the owner of a shop to the words they sell under when the owner of the platform wants them agreed to again.
            'seller_agrees' => \App\Http\Middleware\AskASellerToAgreeAgain::class,
            'seller_owner' => \App\Http\Middleware\EnsureSellerIsOwner::class,
            // Any person of the shop while each has phones of their own, and the owner alone while the shop has one.
            'seller_phone' => \App\Http\Middleware\EnsureSellerMayRegisterAPhone::class,
            // Declared on the authenticated seller group, so a market a request names is checked against the grant on every
            // route inside it rather than on the ones somebody remembered (K-09).
            'seller_market' => \App\Http\Middleware\EnforceSellerMarketScope::class,
            // The same grant on the vendor web PANEL, whose session requests carry no API principal and so were never narrowed on
            // their reads (M2-03). It binds the panel's own grant, which the global scopes of the models read.
            'seller_panel_market' => \App\Http\Middleware\ScopeVendorPanelToSellerMarkets::class,
            // The shop-wide actions: beside `seller_owner`, never instead of it (K-V2).
            'seller_all_markets' => \App\Http\Middleware\EnsureSellerHoldsEveryMarket::class,
            // The acts on the whole shop that a shop of one market needs too: every market the SHOP holds, not every one there is.
            'seller_shop_markets' => \App\Http\Middleware\EnsureSellerHoldsTheMarketsOfTheShop::class,
            // The old seller API names no market anywhere, so a shop limited to some of them is refused at its door.
            'legacy_seller_market' => \App\Http\Middleware\EnsureLegacySellerIsLimitedToNoMarket::class,
            'seller_market_named' => \App\Http\Middleware\EnsureSellerHoldsTheMarketNamed::class,
            'deliverysyria_auth' => \App\Http\Middleware\DeliverySyriaWebhookAuthMiddleware::class,
            'guestCheck' => GuestMiddleware::class,
            'apiGuestCheck' => APIGuestMiddleware::class,
            'logUserBrowsingNavigation' => \App\Http\Middleware\LogUserBrowsingNavigationMiddleware::class,
            'detectMobile' => \App\Http\Middleware\DetectMobile::class,
            // Adopted only by the new-sale routes the storefront legal gate covers (GCC-11). Elsewhere the Saudi storefront is untouched.
            'storefront' => \App\Http\Middleware\ResolveStorefront::class,
            'storefront.vary' => \App\Http\Middleware\VaryByStorefront::class,
            // Files the visitor's coupon, currency, address and cart-checkout session keys under the market they were chosen in (A1-12).
            // Only the website carries a session, so only the web group adopts it; it writes nothing while storefronts are off.
            'storefront.session' => \App\Http\Middleware\FileSessionPerStorefront::class,
            'storefront.sellable' => \App\Http\Middleware\EnsureStorefrontMaySell::class,
            // The platform admin API (GCC-20): the door in front of every route of it, and the check of its own bearer token.
            'platform_admin' => \App\Http\Middleware\PlatformAdminGate::class,
            'platform_admin_auth' => \App\Http\Middleware\AuthenticatePlatformAdmin::class,
            'platform_admin_can' => \App\Http\Middleware\EnsurePlatformAdminCapability::class,
            // The CLASS of act a grant may make, asked before the capability: level 1 monitors, level 2 is daily operations (GCC-20).
            'platform_admin_level' => \App\Http\Middleware\EnsurePlatformAdminLevel::class,
            // Asks a session that already holds a token to have proved the second factor again minutes ago, which only the export carries (L-15).
            'platform_admin_step_up' => \App\Http\Middleware\EnsurePlatformAdminStepUp::class,
            'platform_admin_act_limit' => \App\Http\Middleware\LimitPlatformAdminActs::class,
            'platform_admin_language' => \App\Http\Middleware\AnswerInTheOperatorsLanguage::class,
            // Adopted only by the routes that browse a storefront, never by the ones that serve what a customer already has (I2-14, I2-16).
            'storefront.available' => \App\Http\Middleware\EnsureStorefrontIsAvailable::class,
            // Adopted by the addresses of the website whose page only some themes have.
            'theme.has' => \App\Http\Middleware\EnsureTheThemeHasThePage::class,
            'storefront.wallet' => \App\Http\Middleware\EnsureWalletIsOpenInStorefront::class,
            // Names the way to pay a route takes (storefront.method:cash_on_delivery) and refuses it in a storefront that has switched it off (D2-V2).
            'storefront.method' => \App\Http\Middleware\EnsureStorefrontOffersPaymentMethod::class,
            // Refuses an order or a payment of a customer whose e-mail is unknown, in a market that asks for one. No market does until the panel says so.
            'storefront.email' => \App\Http\Middleware\EnsureTheCustomersEmailIsKnown::class,
            // Adopted by the admin screens that work on the products of one country, so their money is that country's (GCC-05).
            'money.market' => \App\Http\Middleware\ScopeMoneyToMarket::class,
            // Asks an employee to type their own password again before an action that changes who may do what (G-14). Off by default.
            'admin_step_up' => \App\Http\Middleware\EnsureAdminStepUp::class,
            // Asks a second administrator to approve a critical action before it changes anything, where the shop's policy says so (G-14).
            // Named with the action it guards, `second_approver:role_change`, and always after `admin_step_up`. Every policy ships off.
            'second_approver' => \App\Http\Middleware\EnsureSecondApprover::class,
            // The vendor panel's till, which two switches open: the platform's `seller_pos` and the seller's own `pos_status`.
            // Adopted by the whole `pos` route group, because the controller that read them only warned and served the till anyway.
            // The doors of the sellers while the shop sells alone, and the pages of their shops for customers.
            'outside_sellers' => \App\Http\Middleware\EnsureOutsideSellersAreOn::class,
            'outside_sellers.shop' => \App\Http\Middleware\EnsureTheShopIsShown::class,
            'vendor.till' => \App\Http\Middleware\EnsureTheTillIsOpenToThisSeller::class,
        ]);
    })
    // The schedule itself lives in App\Console\ScheduleDefinition, so the monitoring page can
    // read what is defined without starting a console process. Laravel invokes this from
    // `Artisan::starting`, which a web request never reaches.
    ->withSchedule(fn (\Illuminate\Console\Scheduling\Schedule $schedule) => \App\Console\ScheduleDefinition::define($schedule))
    ->withExceptions(function (Exceptions $exceptions) {
        // Provider credentials posted by the Integration Center and the sales-channel account form (its `secrets[...]` inputs), and the
        // employee's own password where a form asks for it again. A failed validation flashes the submitted input to the session store;
        // these must never be part of it. (The `app/Exceptions/Handler.php` that used to carry such a list was never the handler in use,
        // and round 19 deleted it.)
        $exceptions->dontFlash([
            'fulfillment_username', 'fulfillment_password', 'lastmile_email', 'lastmile_password', 'secrets', 'api_key',
            \App\Services\Staff\AdminStepUp::PASSWORD_FIELD,
        ]);

        // The broken-link log an operator reads, and the redirect they write on a line of it. The platform has had the screen, the
        // controller, the repository and the table since 2024 and NOTHING EVER WROTE A ROW: the only writer was
        // `App\Exceptions\Handler::render`, which stopped being the handler the day this file replaced `app/Http/Kernel.php`. Wired here,
        // where the handler actually is, and asked of `NotFoundHttpException` because `prepareException` has already turned an
        // `abort(404)` and a missing model into one by the time a render callback is reached. Answers null -- the platform's own 404 page --
        // unless an operator has both switched `gcc.not_found.recorded` on and written a redirect for that address IN THAT MARKET.
        $exceptions->render(static fn (NotFoundHttpException $e, Request $request): ?RedirectResponse => app(AddressNotFound::class)
            ->answer(request: $request, statusCode: $e->getStatusCode()));

        $exceptions->render(static fn (ConnectionException $e, Request $request): JsonResponse|RedirectResponse|null => app(OutsideServiceDidNotAnswer::class)
            ->answer(request: $request));
    })
    ->create();
