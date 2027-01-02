<?php

namespace App\Services\Staff;

use App\Http\Controllers\Admin\CartMarketingController;
use App\Http\Controllers\Admin\Commerce\CampaignController;
use App\Http\Controllers\Admin\Customer\CustomerController;
use App\Http\Controllers\Admin\Deliveryman\DeliveryManController;
use App\Http\Controllers\Admin\Marketplace\ApprovalController;
use App\Http\Controllers\Admin\Marketplace\ProductModerationController;
use App\Http\Controllers\Admin\Marketplace\PurchaseOrderController;
use App\Http\Controllers\Admin\Notification\NotificationAccountController;
use App\Http\Controllers\Admin\Order\OrderController;
use App\Http\Controllers\Admin\POS\CartController;
use App\Http\Controllers\Admin\POS\POSController;
use App\Http\Controllers\Admin\POS\POSOrderController;
use App\Http\Controllers\Admin\Payments\CollectionPaperController;
use App\Http\Controllers\Admin\Payments\ContractController;
use App\Http\Controllers\Admin\Payments\GatewayController;
use App\Http\Controllers\Admin\Payments\GatewayListController;
use App\Http\Controllers\Admin\Payments\GatewayMoveController;
use App\Http\Controllers\Admin\Payments\GatewayPlacesController;
use App\Http\Controllers\Admin\Payments\MerchantAccountController;
use App\Http\Controllers\Admin\Payments\PaymentPreviewController;
use App\Http\Controllers\Admin\Payments\ProvedCountryController;
use App\Http\Controllers\Admin\Payments\SettingsDraftController;
use App\Http\Controllers\Admin\Payments\SettingsHistoryController;
use App\Http\Controllers\Admin\Payments\UnansweredPaymentController;
use App\Http\Controllers\Admin\Product\BrandController;
use App\Http\Controllers\Admin\Product\ProductController;
use App\Http\Controllers\Admin\Product\ReviewController;
use App\Http\Controllers\Admin\ProductStockReportController;
use App\Http\Controllers\Admin\ProductWishlistReportController;
use App\Http\Controllers\Admin\Promotion\BannerController;
use App\Http\Controllers\Admin\Promotion\CouponController;
use App\Http\Controllers\Admin\Promotion\FeaturedDealController;
use App\Http\Controllers\Admin\Promotion\FlashDealController;
use App\Http\Controllers\Admin\Promotion\MostDemandedController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\SalesChannels\ChannelAccountController;
use App\Http\Controllers\Admin\SalesChannels\ChannelRoutingController;
use App\Http\Controllers\Admin\SalesChannels\ChannelTaxonomyController;
use App\Http\Controllers\Admin\Settings\AppBuilderController;
use App\Http\Controllers\Admin\Settings\InhouseShopController;
use App\Http\Controllers\Admin\Settings\ThemeBuilderController;
use App\Http\Controllers\Admin\Settings\ThemeManagementController;
use App\Http\Controllers\Admin\Settings\ThemeSettingsController;
use App\Http\Controllers\Admin\Settings\ThemeStudioController;
use App\Http\Controllers\Admin\Vendor\VendorController;
use App\Models\Admin;
use App\Services\Commerce\CampaignMarkets;
use App\Services\Notification\CartMarketingMarkets;
use App\Services\Notification\NewsletterMarkets;
use App\Services\Storefront\StorefrontMarketRows;
use App\Services\Storefront\StorefrontVisibility;
use App\Services\Theme\StorefrontThemeResolver;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Routes;
use Illuminate\Support\Str;
use Modules\AI\app\Http\Controllers\Admin\AIProductController;

/**
 * Which screens of the panel belong to a market and which to no country (GCC-14, g:254), and whether an employee's roles open one.
 *
 * It matters only for an employee one of whose countries names a role of its own. Their own role opens a screen exactly as it always did;
 * then the roles of the countries are asked, and which of them have to say yes depends on whose the screen is:
 *
 *   SOME_COUNTRY    a list, a search, an export, or a record of a market: one country is enough to open it, because the staff scope then
 *                   shows and accepts only the rows of the countries whose role holds the module ({@see StaffCountryScope::bind()}), and
 *                   answers every other record like one that does not exist
 *   DEFAULT_MARKET  the one set of themes a platform has while themes are not kept by storefront, which is the default storefront's
 *   EVERY_COUNTRY   everything else: customers, sellers, delivery men, settings, categories. Nobody can say which country they are, so
 *                   every country of the employee has to hold the module
 *
 * Whose a screen is comes from the registries of the staff scope (`Staff*Routes`), so there is one description of what a screen reads and
 * not two. **What is not described there, or is described as naming nothing of a market, belongs to no country**: a screen added tomorrow
 * is closed to these employees until somebody says whose it is. The lists below are the few places where the registry's own words are not
 * the answer to THIS question, each with its reason.
 */
final class StaffMarketScreens
{
    public const SOME_COUNTRY = 'some_country';

    public const DEFAULT_MARKET = 'default_market';

    public const EVERY_COUNTRY = 'every_country';

    /** @var list<class-string> every registry that says what a screen reads */
    private const REGISTRIES = [
        StaffOrderRoutes::class,
        StaffProductRoutes::class,
        StaffCouponRoutes::class,
        StaffPromotionRoutes::class,
        StaffMarketplaceRoutes::class,
        StaffShippingRoutes::class,
        StaffIntegrationRoutes::class,
        StaffCostRoutes::class,
        StaffGatewayRoutes::class,
        StaffGovernanceRoutes::class,
    ];

    /** What a registry calls an action that names nothing of a market, or a row nobody can say the market of. */
    private const NAMES_NO_COUNTRY = ['none', 'platform_setting', 'market_not_recorded'];

    /** The parts of a rule whose form says what kind of thing it points at: a product has a country, a category or a page has none. */
    private const POINTS_AT_WHAT_THE_FORM_SAYS = ['banner_form', 'link_form', 'seo_entity:'];

    /** The parts of a rule about a deal, a banner or a clearance sale, which have markets once promotions can name them and none before that. */
    private const OF_A_PROMOTION = [
        'list:promotions', 'banner.', 'flash_deal.', 'shown_flash_deal.', 'clearance_sale.', 'clearance_sale_of_shop.', 'in_house_clearance_sale', self::EVERY_MARKET,
    ];

    private const EVERY_MARKET = 'every_market';

    /** The screens that work on the themes of ONE storefront: the one a named theme belongs to, or the one the selector is set to. */
    private const THEME_SCREENS = [ThemeManagementController::class, ThemeBuilderController::class, ThemeSettingsController::class, ThemeStudioController::class, AppBuilderController::class];

    /**
     * Parts of a market's screen that name nothing of a market themselves: the empty form, the pickers, the POS cart, the filter of a list.
     * They open with the screen they are part of, and what is saved or shown through them is judged by the action that names it. The customers
     * the filter of the orders names are narrowed to the ones of those orders ({@see StaffCustomerPickers}).
     *
     * @var array<class-string, list<string>>
     */
    public const PARTS_OF_A_MARKET_SCREEN = [
        OrderController::class => ['getCustomers', 'filterInHouseOrder'],
        POSController::class => ['changeCustomer', 'updateDiscount', 'getCouponDiscount', 'getSearchedProductsView'],
        CartController::class => ['getCartIds', 'clearSessionCartIds', 'removeCart', 'emptyCart', 'changeCart', 'addNewCartId'],
        POSOrderController::class => ['cancelOrder', 'getAllHoldOrdersView'],
        ProductController::class => ['getAddView', 'getCategories', 'getBulkImportView'],
        AIProductController::class => [
            'titleAutoFill', 'descriptionAutoFill', 'generalSetupAutoFill', 'pricingAndOthersAutoFill', 'productVariationSetupAutoFill',
            'productSeoSectionAutoFill', 'generateTitleFromImages', 'generateProductTitleSuggestion',
        ],
        BrandController::class => ['loadMoreBrands'],
        VendorController::class => ['loadMoreStores'],
        ReviewController::class => ['search'],
        CouponController::class => ['getVendorList'],
        MostDemandedController::class => ['getListView'],
        BannerController::class => ['getPlacementGuide', 'getThemeLayoutView'],
        PurchaseOrderController::class => ['create'],
        // The products of these three lists are narrowed by the product scope the moment the request is bound, so their rule had nothing to add.
        ProductModerationController::class => ['index'],
        ProductStockReportController::class => ['index', 'export'],
        ProductWishlistReportController::class => ['index', 'export'],
        ReportController::class => ['set_date'],
        // The accounts, the routing rules and the category mappings are narrowed by the scope of the accounts.
        ChannelAccountController::class => ['create'],
        ChannelRoutingController::class => ['index'],
        ChannelTaxonomyController::class => ['index'],
    ];

    /**
     * Screens of no country although their rule lists something: the figures beside the rows are narrowed, and the rows themselves -- every
     * customer, seller and delivery man of the platform -- name no country, as does the one person or shop a page of them is about.
     *
     * @var array<class-string, list<string>>
     */
    public const ROWS_OF_NO_COUNTRY = [
        CustomerController::class => ['index', 'exportList', 'getView', 'exportOrderList'],
        VendorController::class => ['index', 'exportList', 'getView', 'exportOrderList'],
        DeliveryManController::class => [
            'index', 'exportList', 'getOrderWiseEarningView', 'getOrderWiseEarningListByFilter', 'getOrderHistoryList', 'getOrderHistoryListExport',
        ],
        InhouseShopController::class => ['index'],
    ];

    public function __construct(
        private readonly StaffModuleAccess $access,
        private readonly StorefrontThemeResolver $themes,
    ) {
    }

    /**
     * Whether an employee may open the screen of a request that asks for any one of these modules: by their own role first and unchanged, and
     * then by the roles of their countries, once one of them names a role.
     *
     * @param list<string> $modules
     */
    public function opens(Request $request, mixed $admin, array $modules): bool
    {
        if (!$this->access->ownRoleAllows(admin: $admin, permissions: $modules)) {
            return false;
        }

        if ($this->access->countriesUnderRoles(admin: $admin) === []) {
            return true;
        }

        return match ($this->reachOf(request: $request)) {
            self::SOME_COUNTRY => $this->access->somewhere(admin: $admin, permissions: $modules),
            self::DEFAULT_MARKET => $this->access->inCountry(admin: $admin, country: app(StorefrontMarketRows::class)->defaultCountry(), permissions: $modules),
            default => $this->access->everywhere(admin: $admin, permissions: $modules),
        };
    }

    /** The same question for an address of the panel that is not the one being opened, asked of every permission its route stands behind. */
    public function opensTheAddress(string $address, mixed $admin): bool
    {
        $request = self::requestOf(address: $address);

        return collect($request->route()->gatherMiddleware())
            ->filter(static fn (mixed $gate): bool => is_string($gate) && str_starts_with($gate, 'module:'))
            ->every(fn (string $gate): bool => $this->opens(request: $request, admin: $admin, modules: explode(',', Str::after($gate, 'module:'))));
    }

    /**
     * The countries an address of the panel answers an employee for as they stand now, in order.
     *
     * @return list<string>|null null when the employee is not restricted
     */
    public function countriesBehindTheAddress(string $address, ?Admin $admin): ?array
    {
        $countries = app(StaffCountryScope::class)->countriesFor(admin: $admin, modules: StaffModuleAccess::modulesOf(request: self::requestOf(address: $address)));

        return $countries === null ? null : collect($countries)->sort()->values()->all();
    }

    private static function requestOf(string $address): Request
    {
        $request = Request::create(uri: $address);
        $route = Routes::getRoutes()->match($request);
        $request->setRouteResolver(static fn (): Route => $route);

        return $request;
    }

    /** @return string one of {@see SOME_COUNTRY}, {@see DEFAULT_MARKET} and {@see EVERY_COUNTRY} */
    public function reachOf(Request $request): string
    {
        [$controller, $action] = self::actionOf(request: $request);
        $rule = self::ruleOf($controller, $action);

        return match (true) {
            self::lists(self::ROWS_OF_NO_COUNTRY, $controller, $action) => self::EVERY_COUNTRY,
            self::lists(self::PARTS_OF_A_MARKET_SCREEN, $controller, $action), self::narrowsItself($controller, $action) => self::SOME_COUNTRY,
            self::worksOnOneStorefront(request: $request) => $this->themes->keepsThemesByStorefront() || self::themesNamedBy(request: $request) !== []
                ? self::SOME_COUNTRY
                : self::DEFAULT_MARKET,
            self::isAboutAPromotion(rule: $rule) => StorefrontVisibility::isTracked() && !in_array(self::EVERY_MARKET, $rule, true)
                ? self::SOME_COUNTRY
                : self::EVERY_COUNTRY,
            default => self::ruleNamesAMarket(request: $request, rule: $rule) ? self::SOME_COUNTRY : self::EVERY_COUNTRY,
        };
    }

    /** Whether this is a theme screen: it works on the themes of one storefront at a time. */
    public static function worksOnOneStorefront(Request $request): bool
    {
        return in_array(self::actionOf(request: $request)[0], self::THEME_SCREENS, true);
    }

    /**
     * The themes a request names, found by the finder the staff scope judges it with.
     *
     * @return list<int>|null null when it names one nobody can find, which the staff scope answers like a theme that does not exist
     */
    public static function themesNamedBy(Request $request): ?array
    {
        $themes = [];
        foreach (self::ruleOf(...self::actionOf(request: $request)) as $part) {
            $named = StaffPromotionRoutes::whatAPartNames(request: $request, part: $part);
            if ($named === null) {
                return null;
            }

            $themes = [...$themes, ...$named['themes']];
        }

        return array_values(array_unique($themes));
    }

    /**
     * Screens no registry describes because they narrow by the employee's countries themselves, from the moment what they show has a market.
     * Before that they belong to no country.
     */
    private static function narrowsItself(string $controller, string $action): bool
    {
        return match ($controller) {
            NotificationAccountController::class, ApprovalController::class,
            GatewayListController::class, GatewayController::class, MerchantAccountController::class, GatewayPlacesController::class,
            UnansweredPaymentController::class, CollectionPaperController::class, ContractController::class, ProvedCountryController::class, GatewayMoveController::class, PaymentPreviewController::class, SettingsDraftController::class, SettingsHistoryController::class => true,
            CampaignController::class => app(CampaignMarkets::class)->applies(),
            // A new deal or banner runs in the markets of its form, which are narrowed to the employee's own, and in none that is not theirs.
            FlashDealController::class, FeaturedDealController::class, BannerController::class => in_array($action, ['getAddView', 'add'], true)
                && StorefrontVisibility::isTracked(),
            CartMarketingController::class => app(CartMarketingMarkets::class)->applies(),
            CustomerController::class => in_array($action, ['getSubscriberListView', 'exportSubscribersList'], true) && app(NewsletterMarkets::class)->applies(),
            default => false,
        };
    }

    /** @param list<string> $rule */
    private static function ruleNamesAMarket(Request $request, array $rule): bool
    {
        foreach ($rule as $part) {
            if (self::pointsAtWhatTheFormSays(part: $part)) {
                // One that points at a product nobody can find stays a market's: the staff scope answers it like one that does not exist.
                return StaffPromotionRoutes::whatAPartNames(request: $request, part: $part) !== ['products' => [], 'themes' => []];
            }
        }

        return array_diff($rule, self::NAMES_NO_COUNTRY) !== [];
    }

    private static function pointsAtWhatTheFormSays(string $part): bool
    {
        return Str::startsWith($part, self::POINTS_AT_WHAT_THE_FORM_SAYS);
    }

    /** @param list<string> $rule */
    private static function isAboutAPromotion(array $rule): bool
    {
        return array_filter($rule, static fn (string $part): bool => Str::startsWith($part, self::OF_A_PROMOTION)) !== [];
    }

    /** @return list<string> what every registry that knows the screen says this action reads; empty for a screen none of them describes */
    private static function ruleOf(string $controller, string $action): array
    {
        $rule = [];
        foreach (self::REGISTRIES as $registry) {
            if (in_array($controller, $registry::controllers(), true)) {
                $rule = [...$rule, ...(array) $registry::ruleOf(controller: $controller, method: $action)];
            }
        }

        return $rule;
    }

    /** @return array{0: string, 1: string} the controller and the action of a request, empty for one that reaches none */
    private static function actionOf(Request $request): array
    {
        $route = $request->route();

        return $route?->getControllerClass() === null ? ['', ''] : [ltrim((string) $route->getControllerClass(), '\\'), $route->getActionMethod()];
    }

    /** @param array<class-string, list<string>> $screens */
    private static function lists(array $screens, string $controller, string $action): bool
    {
        return in_array($action, $screens[$controller] ?? [], true);
    }
}
