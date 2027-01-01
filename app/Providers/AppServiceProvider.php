<?php

namespace App\Providers;

use App\Enums\PagedList;
use App\Enums\GlobalConstant;
use App\Http\Middleware\LimitRequestsOfAnAddress;
use App\Listeners\Security\EndTheSessionsOfAnOldPassword;
use App\Services\Marketplace\ProductReview\ProductChangeReview;
use App\Services\Marketplace\InsightsInTheGrant;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Lang;
use App\Listeners\Security\RecordAuthenticationEvents;
use App\Models\BusinessSetting;
use App\Models\Contact;
use App\Models\Currency;
use App\Models\LoginSetup;
use App\Models\Order;
use App\Models\Product;
use App\Models\RefundRequest;
use App\Models\Setting;
use App\Models\Shop;
use App\Models\SocialMedia;
use App\Models\StockClearanceProduct;
use App\Models\SupportTicket;
use App\Models\User;
use App\Traits\AddonHelper;
use App\Traits\CacheManagerTrait;
use App\Traits\FileManagerTrait;
use App\Traits\ThemeHelper;
use App\Services\AuditLogger;
use App\Services\Documents\SheetWriter;
use App\Services\Documents\LongSheets;
use App\Services\Localization\LanguageFileOfTheReader;
use App\Services\Profiles\ProfileSettings;
use App\Services\Refund\MoneyOwedAfterACancellation;
use App\Services\Staff\StaffCountryScope;
use App\Services\Staff\StaffModuleAccess;
use App\Services\Seo\StorefrontPageMeta;
use App\Services\Seo\WordsOfTheShop;
use App\Services\Storefront\AccountAtAGlance;
use App\Services\Theme\StorefrontBrand;
use App\Services\SellerIntelligence\Producers\BrandComplianceProducer;
use App\Services\SellerIntelligence\Producers\CatalogIntegrityProducer;
use App\Services\SellerIntelligence\Producers\FinanceIntegrityProducer;
use App\Services\SellerIntelligence\Producers\InventoryRiskProducer;
use App\Services\SellerIntelligence\Producers\OrderStateProducer;
use App\Services\SellerIntelligence\Producers\OrderStuckProducer;
use App\Services\SellerIntelligence\Producers\PricingRiskProducer;
use App\Services\SellerIntelligence\Producers\ReturnsRiskProducer;
use App\Services\SellerIntelligence\Producers\ShippingExceptionProducer;
use App\Services\SellerIntelligence\Producers\StaleInventoryProducer;
use App\Services\SellerIntelligence\Producers\ListingQualityProducer;
use App\Services\SellerIntelligence\Producers\OrderSlaProducer;
use App\Services\Marketplace\PricingPolicyService;
use App\Services\Markets\MarketRegister;
use App\Services\Payments\Bnpl\Providers\TabbyProvider;
use App\Services\Payments\Bnpl\Providers\TamaraProvider;
use App\Services\SellerAutomation\Actions\HideListingAction;
use App\Services\SellerAutomation\Actions\PublishListingAction;
use App\Services\SellerAutomation\Actions\SetDiscountAction;
use App\Services\SellerAutomation\AutomationRegistry;
use App\Services\SellerAutomation\Triggers\LowStockTrigger;
use App\Services\SellerAutomation\Triggers\OutOfStockTrigger;
use App\Services\SellerAutomation\Triggers\RestockedTrigger;
use App\Services\SellerAutomation\Triggers\StaleStockTrigger;
use App\Services\SellerIntelligence\SellerInsightEngine;
use App\Services\SellerIntelligence\Severity\SellerBaselineProvider;
use App\Services\SellerIntelligence\Severity\SeverityEngine;
use App\Services\Catalog\NamesOfTheColours;
use App\Services\Geography\Address\CarrierPlacesOfTheStandingLinks;
use App\Services\Geography\Address\PlacesOfTheStandingLists;
use App\Services\Geography\Contracts\FindsPlaces;
use App\Services\Geography\Contracts\ResolvesPlacesForCarriers;
use App\Services\Settings\SettingsInHand;
use App\Services\Settings\TablesOfTheShop;
use App\Services\Storefront\MarketsAnOperatorHasOpened;
use App\Services\Storefront\MultiCountryMode;
use App\Services\Storefront\StorefrontDefault;
use App\Traits\UpdateClass;
use App\Utils\Helpers;
use App\Utils\ProductManager;
use App\Utils\RequestArea;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Exception;
use Illuminate\Cache\Events\CacheFlushed;
use Illuminate\Cache\Events\KeyForgetFailed;
use Illuminate\Cache\Events\KeyForgotten;
use Illuminate\Cache\Events\KeyWritten;
use Illuminate\Cache\Repository;
use Illuminate\Database\Events\MigrationsEnded;
use Illuminate\Foundation\AliasLoader;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\LazyCollection;
use Illuminate\Support\ServiceProvider;
use Maatwebsite\Excel\Writer;

ini_set('memory_limit', -1);
ini_set('upload_max_filesize', '180M');
ini_set('post_max_size', '200M');

class AppServiceProvider extends ServiceProvider
{
    use AddonHelper;
    use CacheManagerTrait;
    use FileManagerTrait;
    use ThemeHelper;
    use UpdateClass;

    private bool $areViewsTold = false;

    /**
     * Register any application services.
     *
     * @return void
     */
    public function register(): void
    {
        // Services take the logger as `?AuditLogger $audit = null` so a test can
        // construct them bare. Laravel's container returns a parameter's default
        // without attempting resolution unless the class is explicitly bound, so
        // without this line every one of those constructors received null and
        // every `$this->audit?->record()` in the marketplace was a silent no-op.
        $this->app->singleton(AuditLogger::class);
        $this->app->bind(ThrottleRequests::class, LimitRequestsOfAnAddress::class);
        $this->app->bind(Writer::class, SheetWriter::class);
        // The lists of regions and cities that stand answer for the directory of places until that is bound by its own part.
        $this->app->bindIf(FindsPlaces::class, PlacesOfTheStandingLists::class);
        $this->app->bindIf(ResolvesPlacesForCarriers::class, CarrierPlacesOfTheStandingLinks::class);

        // One read of the markets an operator has opened, for one request or one queued job and no longer: a worker that kept its first
        // answer would go on serving the markets of the hour it was started in. `StorefrontResolver::fromConfig()` is built on 169
        // call sites, so a reader rebuilt each time would be 169 queries where one answers them all -- and none at all while
        // `gcc.storefronts.lifecycle.opens_a_market` is off, which is how the platform ships: the switch is answered before the
        // reader is asked anything.
        $this->app->scoped(MarketsAnOperatorHasOpened::class);
        $this->app->scoped(SettingsInHand::class);
        $this->app->scoped(ProductChangeReview::class);
        $this->app->scoped(TablesOfTheShop::class);
        $this->app->scoped(NamesOfTheColours::class);
        $this->app->scoped(AccountAtAGlance::class);
        $this->app->scoped(ProfileSettings::class);

        // One engine, one ordered set of producers. Registered here rather than discovered, so the
        // order the Action Center falls back on is explicit and a new producer is a deliberate act.
        $this->app->singleton(SellerInsightEngine::class, fn ($app) => new SellerInsightEngine(
            producers: [
                // Ordered by how much a seller can lose by not knowing. Finance first: uncredited
                // money is the only finding here that is unambiguously theirs and unambiguously
                // wrong. Then the deadlines, then the catalogue, then the slow-burning ones.
                $app->make(FinanceIntegrityProducer::class),
                $app->make(OrderSlaProducer::class),
                $app->make(OrderStuckProducer::class),
                $app->make(OrderStateProducer::class),
                $app->make(ReturnsRiskProducer::class),
                $app->make(ShippingExceptionProducer::class),
                $app->make(InventoryRiskProducer::class),
                $app->make(PricingRiskProducer::class),
                $app->make(ListingQualityProducer::class),
                $app->make(CatalogIntegrityProducer::class),
                $app->make(BrandComplianceProducer::class),
                $app->make(StaleInventoryProducer::class),
            ],
            // Severity is measured against the seller's own business rather than declared, so both
            // of these are load-bearing: without them a detector's own guess stands, which is the
            // pre-Phase-3 behaviour and the reason a rare product's stockout ranked with a best
            // seller's.
            severity: $app->make(SeverityEngine::class),
            baselines: $app->make(SellerBaselineProvider::class),
            grant: $app->make(InsightsInTheGrant::class),
        ));

        // What a seller may build a rule out of. Registered rather than discovered for the same
        // reason as the producers: adding a way for the marketplace to change a shop unattended
        // should be a deliberate line in a file somebody reviews, not a class appearing in a folder.
        $this->app->singleton(AutomationRegistry::class, fn ($app) => new AutomationRegistry(
            triggers: [
                $app->make(OutOfStockTrigger::class),
                $app->make(LowStockTrigger::class),
                $app->make(RestockedTrigger::class),
                $app->make(StaleStockTrigger::class),
            ],
            actions: [
                $app->make(HideListingAction::class),
                $app->make(PublishListingAction::class),
                $app->make(SetDiscountAction::class),
            ],
        ));

        // One instance, so its per-request cache is worth having: a bulk price change asks about
        // the same shop's floor once per product, and a service resolved fresh each time would
        // turn that into one query per row.
        $this->app->singleton(PricingPolicyService::class);

        // One measurement of each seller's size per sweep, shared by every detector.
        $this->app->singleton(SellerBaselineProvider::class);

        // The two companies a customer may pay later through, each under the name of its gateway, which is how `BnplAdapters` finds it. Neither is
        // offered to anybody by being here: that takes a company's own account with it, and what it agreed to for that account. One that is bound
        // already keeps its place, because this method runs again wherever a provider is registered a second time.
        $this->app->bindIf('bnpl.provider.' . TabbyProvider::GATEWAY, TabbyProvider::class);
        $this->app->bindIf('bnpl.provider.' . TamaraProvider::GATEWAY, TamaraProvider::class);

        $loader = AliasLoader::getInstance();
        $loader->alias('Helper', \App\Utils\Helpers::class);
        $loader->alias('Madzipper', \Madnest\Madzipper\Madzipper::class);
        $loader->alias('Excel', \Maatwebsite\Excel\Facades\Excel::class);
    }

    /** A list that not every page shows, read from the database by the first page that goes through it. */
    private function readWhenAsked(callable $read): LazyCollection
    {
        return LazyCollection::make(static function () use ($read) {
            yield from $read();
        })->remember();
    }

    /** What every view of a request may ask for: the shop as its settings describe it and, on the storefront, what its frame shows. Told once in a request. */
    private function tellTheViews(bool $hasPublishingHouses, bool $hasAuthors): void
    {
        if ($this->areViewsTold) {
            return;
        }
        $this->areViewsTold = true;

        $web = $this->cacheBusinessSettingsTable();

        $firebaseOTPVerification = getWebConfig(name: 'firebase_otp_verification');
        $firebaseOTPVerificationStatus = (int)($firebaseOTPVerification && $firebaseOTPVerification['status'] && $firebaseOTPVerification['web_api_key']);

        $headerPublishingHouses = $hasPublishingHouses ? Cache::remember(storefrontCacheKey(key: CACHE_PROVIDER_PUBLISHING_HOUSES_COUNT), 3600, fn() => ProductManager::getPublishingHouseList(type: 'count')) : null;
        $publishingHouses = $hasPublishingHouses ? Cache::remember(storefrontCacheKey(key: CACHE_PROVIDER_PUBLISHING_HOUSES_LIST), 3600, fn() => ProductManager::getPublishingHouseList()) : null;

        $systemColors = getWebConfig('colors');
        $web_config = [
            'primary_color' => $systemColors['primary'] ?? '',
            'secondary_color' => $systemColors['secondary'] ?? '',
            'primary_color_light' => $systemColors['primary_light'] ?? '',
            'panel_sidebar_color' => $systemColors['panel-sidebar'] ?? '',
            'name' => Helpers::get_settings($web, 'company_name'),
            'company_name' => getWebConfig(name: 'company_name'),
            'phone' => getWebConfig(name: 'company_phone'),
            'web_logo' => getWebConfig(name: 'company_web_logo'),
            'mob_logo' => getWebConfig(name: 'company_mobile_logo'),
            'fav_icon' => getWebConfig(name: 'company_fav_icon'),
            'email' => getWebConfig(name: 'company_email'),
            'about' => Helpers::get_settings($web, 'about_us'),
            'footer_logo' => getWebConfig(name: 'company_footer_logo'),
            'copyright_text' => getWebConfig(name: 'company_copyright_text'),
            'decimal_point_settings' => !empty(getWebConfig(name: 'decimal_point_settings')) ? getWebConfig(name: 'decimal_point_settings') : 0,
            'seller_registration' => getWebConfig(name: 'seller_registration') ?? 0,
            'wallet_status' => getWebConfig(name: 'wallet_status'),
            'loyalty_point_status' => getWebConfig(name: 'loyalty_point_status'),
            'guest_checkout_status' => getWebConfig(name: 'guest_checkout'),
            'digital_product_setting' => getWebConfig(name: 'digital_product'),
            'language' => getWebConfig(name: 'language'),
            'publishing_houses_header' => $headerPublishingHouses,
            'publishing_houses' => $publishingHouses,
            'digital_product_authors' => $hasAuthors ? Cache::remember(storefrontCacheKey(key: '_product_authors_list'), 3600, fn() => ProductManager::getProductAuthorList()) : null,
            'firebase_otp_verification' => $firebaseOTPVerification,
            'firebase_otp_verification_status' => $firebaseOTPVerificationStatus,
            'meta_title' => getWebConfig(name: 'company_name'),
            'meta_description' => WordsOfTheShop::description(),
        ];

        if (!RequestArea::isPanel()) {
            $userId = Auth::guard('customer')->user() ? Auth::guard('customer')->id() : 0;
            $flashDeal = ProductManager::flashDealOfToday();

            $customerSocialLoginOptions = loginConfigList(key: 'social_media_for_login');
            $socialLoginConfigStatus = $this->checkCustomerSocialMediaLoginAbility();

            foreach ($customerSocialLoginOptions as $socialKey => $socialLoginService) {
                $customerSocialLoginOptions[$socialKey] = isset($socialLoginConfigStatus[$socialKey]) && $socialLoginConfigStatus[$socialKey] && $socialLoginService ? 1 : 0;
            }

            $socialLoginTextShowStatus = false;
            foreach ($customerSocialLoginOptions as $socialLoginService) {
                if ($socialLoginService == 1) {
                    $socialLoginTextShowStatus = true;
                }
            }
            $totalDiscountProducts = Cache::remember(storefrontCacheKey(key: '_total_discount_products'), 3600, function () {
                $stockClearanceProductIds = StockClearanceProduct::active()->pluck('product_id')->toArray();
                return Product::active()
                    ->withCount('reviews')
                    ->where(function ($q) use ($stockClearanceProductIds) {
                        $q->where('discount', '!=', 0)->orWhereIn('id', $stockClearanceProductIds);
                    })->count();
            });

            $web_config += [
                'cookie_setting' => Helpers::get_settings($web, 'cookie_setting'),
                'announcement' => getWebConfig(name: 'announcement'),
                'currency_model' => getWebConfig(name: 'currency_model'),
                'currencies' => $this->readWhenAsked(static fn () => Currency::where(['status' => 1])->get()),
                'main_categories' => $this->readWhenAsked(fn () => $this->cacheMainCategoriesList()),
                'priority_wise_brands' => $this->readWhenAsked(fn () => $this->cachePriorityWiseBrandList()),
                'business_mode' => getWebConfig(name: 'business_mode'),
                'social_media' => $this->readWhenAsked(static fn () => SocialMedia::where('active_status', 1)->get()),
                'ios' => getWebConfig(name: 'download_app_apple_store'),
                'android' => getWebConfig(name: 'download_app_google_store'),
                'refund_policy' => getWebConfig(name: 'refund-policy'),
                'return_policy' => getWebConfig(name: 'return-policy'),
                'cancellation_policy' => getWebConfig(name: 'cancellation-policy'),
                'shipping_policy' => getWebConfig(name: 'shipping-policy'),
                'flash_deals' => $flashDeal,
                'has_flash_deal_products' => $flashDeal !== null && ProductManager::hasProductsInTheFlashDeal(flashDeal: $flashDeal),
                'flash_deals_products' => $this->readWhenAsked(static fn () => $flashDeal ? ProductManager::productsOfTheFlashDeal(flashDeal: $flashDeal, userId: $userId) : []),
                'shops' => $this->readWhenAsked(static fn () => Shop::whereHas('seller', static fn ($query) => $query->approved())->sellsInCurrentStorefront()->take(9)->get()),
                'brand_setting' => getWebConfig(name: 'product_brand'),
                'discount_product' => $totalDiscountProducts,
                'socials_login' => getWebConfig(name: 'social_login'),
                'social_login_text' => $socialLoginTextShowStatus,
                'popup_banner' => $this->cacheBannerTable(bannerType: 'Popup Banner'),
                'header_banner' => $this->cacheBannerTable(bannerType: 'Header Banner'),
                'payments_list' => $this->readWhenAsked(static fn () => Setting::whereIn('settings_type', ['payment_config'])->where('is_active', 1)
                    ->when(config('get_payment_publish_status') != 1, static fn ($query) => $query->whereIn('key_name', GlobalConstant::DEFAULT_PAYMENT_GATEWAYS))
                    ->select('key_name', 'additional_data')->get()),
                'ref_earning_status' => getWebConfig('ref_earning_status'),
                'customer_login_options' => getLoginConfig(key: 'login_options') ?? LoginSetup::WAYS_UNTIL_SOMEBODY_CHOOSES,
                'customer_social_login_options' => $customerSocialLoginOptions,
                'customer_phone_verification' => getLoginConfig(key: 'phone_verification'),
                'customer_email_verification' => getLoginConfig(key: 'email_verification'),
                'default_meta_content' => $this->cacheRobotsMetaContent(page: 'default'),
                'analytic_scripts' => $this->cacheActiveAnalyticScript(),
                'clearance_sale_product_count' => $this->cacheClearanceSaleProductsCount(),
                'business_pages' => $this->cacheBusinessPagesTable(),
            ];

        }

        // Language
        $language = getWebConfig(name: 'language') ?? [];
        if (!App::runningInConsole() && (Request::is('admin') || Request::is('admin/*'))) {
            $this->adminSidebarLayoutCount();
        }
        View::share(['web_config' => $web_config, 'language' => $language]);
        // What belongs to the market being served rather than to the platform, applied when a view is RENDERED: its marketing
        // name, logos and favicon (F-13), and the title, description and share image a page falls back to (A1-V2). The array
        // above is built at boot, before the `storefront` middleware has run, so both are the default market's whichever market
        // the request turns out to be for, and nothing a controller does can correct an array that is already built.
        //
        // A market with neither of its own -- which is every market today, and every market while storefronts are off -- gets
        // the array back unchanged, so this stays a no-op on the platform as it stands. The two are composed rather than nested
        // because each dresses different keys and each returns the array untouched when it has nothing to say.
        View::composer('*', static function ($view) use ($web_config): void {
            $brand = app(StorefrontBrand::class);
            $pageMeta = app(StorefrontPageMeta::class);

            if (!$brand->overridesAnything() && !$pageMeta->overridesAnything()) {
                return;
            }

            $view->with('web_config', $pageMeta->dress(webConfig: $brand->dress(webConfig: $web_config)));
        });
    }

    /**
     * Bootstrap any application services.
     *
     * @return void
     */

    /** Once the long lists are written behind the shop, one page can no longer take the memory of the whole server. What reads or writes a file keeps what it had. */
    private function holdAPageToItsMemory(): void
    {
        if (App::runningInConsole() || preg_match('#export|excel|import|upload|update|backup|pdf|install#i', request()->path()) === 1) {
            return;
        }

        rescue(static fn () => app(LongSheets::class)->areWrittenLater() && ini_set('memory_limit', config('app.memory_of_a_page')), report: false);
    }

    public function boot(): void
    {
        Lang::determineLocalesUsing((new LanguageFileOfTheReader())->among(...));

        // Authentication events, registered here because the application has no listener map at all:
        // it relies on Laravel's listener auto-discovery, and discovery only finds `handle` and
        // `__invoke`, never a subscriber's own method names.
        Event::subscribe(RecordAuthenticationEvents::class);
        Event::subscribe(EndTheSessionsOfAnOldPassword::class);

        // Laravel says that a cache was emptied by `clear()` and is silent about `flush()`, which is the one this application calls.
        Repository::macro('flush', fn (): bool => $this->clear());
        Event::listen(
            [KeyWritten::class, KeyForgotten::class, KeyForgetFailed::class, CacheFlushed::class],
            static fn (KeyWritten|KeyForgotten|KeyForgetFailed|CacheFlushed $event) => app(SettingsInHand::class)->putAwayWith(event: $event),
        );

        Event::listen(MigrationsEnded::class, static fn () => app(TablesOfTheShop::class)->forget());

        if (!in_array(request()->ip(), ['127.0.0.1', '::1']) && config('app.force_https')) {
            \URL::forceScheme('https');
        }

        $this->holdAPageToItsMemory();

        // Whether the shop sells in several countries, as decided in the panel: before the register below, which is one of the switches it turns on.
        try {
            app(MultiCountryMode::class)->applyToConfig();
        } catch (\Throwable $theDecisionCouldNotBeRead) {
            report($theDecisionCouldNotBeRead);
        }

        // The markets of the register join the ones of the configuration file, before anything asks which markets there are. A worker runs for days, so
        // it reads the register again before each job; while GCC_DYNAMIC_MARKETS is off neither reads anything.
        try {
            app(MarketRegister::class)->applyToConfig();
        } catch (\Throwable $theRegisterCouldNotBeRead) {
            report($theRegisterCouldNotBeRead);
        }

        Event::listen(JobProcessing::class, static function (JobProcessing $job): void {
            // A job done within the request that asked for it stands under the decision that request was given.
            if ($job->connectionName !== 'sync') {
                app(MultiCountryMode::class)->applyToConfig();
            }

            if (MarketRegister::isEnabled()) {
                app(MarketRegister::class)->applyToConfig();
            }
        });

        // Which market a visitor who names none is served, when a person has recorded one (GCC-19, A1-03). Read once, here, and applied to
        // the configuration, so that the resolver stays a value object with no database behind it and the whole process -- a request, a
        // console command, a queue worker -- agrees about the market it is serving. Outside the console check below for that reason. It does
        // nothing while storefronts are off, and anything that stops the record being read or trusted leaves the configured default alone.
        try {
            app(StorefrontDefault::class)->applyToConfig();
        } catch (\Throwable $theRecordCouldNotBeRead) {
            report($theRecordCouldNotBeRead);
        }
        if (!App::runningInConsole()) {
            Paginator::useBootstrap();

            Config::set('addon_admin_routes', $this->getAddonAdminRoutes());
            Config::set('get_payment_publish_status', $this->getPaymentPublishStatus());
            Config::set('get_theme_routes', $this->getThemeRoutesArray());

            try {
                $hasBusinessSettings = Cache::remember('_schema_has_business_settings', 21600, fn() => Schema::hasTable('business_settings'));
                $hasPublishingHouses = Cache::remember('_schema_has_publishing_houses', 21600, fn() => Schema::hasTable('publishing_houses'));
                $hasAuthors = Cache::remember('_schema_has_authors', 21600, fn() => Schema::hasTable('authors'));

                if ($hasBusinessSettings) {
                    $this->setStorageConnectionEnvironment();
                    $this->cacheInHouseShopInTemporaryStatus();

                    Helpers::currency_load();
                    if (RequestArea::isApi()) {
                        // An answer to an app draws no page as a rule; whatever is drawn after all, a message or an invoice, is told then.
                        View::creator('*', fn () => $this->tellTheViews(hasPublishingHouses: $hasPublishingHouses, hasAuthors: $hasAuthors));
                    } else {
                        $this->tellTheViews(hasPublishingHouses: $hasPublishingHouses, hasAuthors: $hasAuthors);
                    }
                    Schema::defaultStringLength(191);
                }
         } catch (\Throwable $exception) {
                \Log::error('AppServiceProvider boot: ' . $exception->getMessage() . ' @ ' . $exception->getFile() . ':' . $exception->getLine());
            }

            try {
                if (!in_array(request()->ip(), ['127.0.0.1', '::1'])) {
                    $this->clearDebugBarFiles();
                }
            } catch (Exception $exception) {
            }
        }

        /**
         * Paginate a standard Laravel Collection.
         *
         * @param int $perPage
         * @param int $total
         * @param int $page
         * @param string $pageName
         * @return array
         */

        Collection::macro('paginate', function ($perPage, $total = null, $page = null, $pageName = 'page') {
            $page = $page ?: LengthAwarePaginator::resolveCurrentPage($pageName);
            $perPage = PagedList::sizeOrTheShopsDefault(asked: $perPage);

            return new LengthAwarePaginator(
                $this->forPage($page, $perPage),
                $total ?: $this->count(),
                $perPage,
                $page,
                [
                    'path' => LengthAwarePaginator::resolveCurrentPath(),
                    'pageName' => $pageName,
                ]
            );
        });
    }

    protected function adminSidebarLayoutCount(): void
    {
        View::composer('layouts.admin.app', function ($view) {
            app(StaffCountryScope::class)->narrowLayout(request: request(), admin: auth('admin')->user());
            $sidebarOrderCounts = Order::selectRaw('order_status, COUNT(*) as total')
                ->groupBy('order_status')
                ->pluck('total', 'order_status');

            $sidebarTotalOrders = $sidebarOrderCounts->sum();
            $sidebarRefundCounts = RefundRequest::selectRaw('status, COUNT(*) as total')
                ->groupBy('status')
                ->pluck('total', 'status');
            $sidebarCancelledOrdersOwed = ($sidebarOrderCounts['canceled'] ?? 0) > 0 ? app(MoneyOwedAfterACancellation::class)->count() : 0;
            // A message to the shop belongs to no country, so the number goes when the role of any country of the employee takes the permission away.
            $sidebarUnseenMessages = app(StaffModuleAccess::class)->noCountryTakesAway(admin: auth('admin')->user(), permissions: ['people'])
                ? Contact::where('seen', 0)->count()
                : 0;
            $view->with(compact(
                'sidebarOrderCounts',
                'sidebarTotalOrders',
                'sidebarRefundCounts',
                'sidebarCancelledOrdersOwed',
                'sidebarUnseenMessages',
            ));
        });
    }

    protected function clearDebugBarFiles(): void
    {
        $key = 'debugbar:last_clear';

        if (Cache::get($key) === null) {
            $debugBarPath = storage_path('debugbar');
            if (File::exists($debugBarPath)) {
                foreach (File::files($debugBarPath) as $file) {
                    File::delete($file);
                }
            }

            Cache::put($key, now(), now()->addHour());
        }
    }
}