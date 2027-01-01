<?php

namespace App\Http\Controllers\RestAPI\v1;

use App\Enums\Address\AddressAbility;
use App\Services\Geography\Address\AddressAbilities;
use App\Services\Analytics\Support\PrivacyGate;
use App\Services\Identity\OneTimeCodeResendInterval;
use App\Services\Marketplace\PaymentRoutingService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Request;
use App\Services\Address\AddressSchema;
use App\Services\Address\NationalAddress;
use App\Services\DigitalFileAddressService;
use App\Services\Features\FeatureStates;
use App\Services\Loyalty\WhatAPointIsWorth;
use App\Services\Payments\Bnpl\BnplMode;
use App\Services\Payments\Bnpl\BnplOffer;
use App\Enums\Payments\PaymentChannel;
use App\Services\Payments\Doors\ContextOfADoor;
use App\Services\Payments\Doors\OfferedWays;
use App\Services\Payments\Doors\WaysToPayHere;
use App\Services\Payments\Doors\WayToPay;
use App\Services\Payments\Engine\Data\PaymentContext;
use Illuminate\Http\Request as HttpRequest;
use Illuminate\Support\Collection;
use App\Services\Payments\GatewayCapabilityRegistry;
use App\Services\Payments\MethodsThisMarketCanCollectWith;
use App\Services\Payments\PaymentGatewayCatalog;
use App\Services\Payments\PayPlans\PlansUnderAPrice;
use App\Services\Profiles\ProfilesInTheApp;
use App\Services\Storefront\MarketSupportTelephone;
use App\Services\Storefront\MultiCountryMode;
use App\Services\Storefront\StorefrontCatalog;
use App\Services\Storefront\StorefrontContext;
use App\Services\Marketing\MarketingConsentChoice;
use App\Services\Privacy\ConsentRules;
use App\Services\Storefront\StorefrontCurrency;
use App\Services\Storefront\StorefrontLegalPages;
use App\Services\Storefront\StorefrontLifecycle;
use App\Services\Storefront\WhereAMapOpens;
use App\Traits\CacheManagerTrait;
use App\Traits\MaintenanceModeTrait;
use App\Traits\SettingsTrait;
use App\Utils\Helpers;
use App\Utils\ProductManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Route;
use Modules\AI\app\Traits\AIModuleManager;
use Modules\TaxModule\app\Models\SystemTaxSetup;
use function App\Utils\payment_gateways;
use App\Models\BusinessPage;
use App\Models\LoginSetup;
use App\Models\MetaAppIntegration;
use App\Services\Payments\Doors\EmailAtTheDoor;
class ConfigController extends Controller
{
    use SettingsTrait, MaintenanceModeTrait, CacheManagerTrait;
    use AIModuleManager;

    public function configuration(): JsonResponse
    {
        $socialLoginConfig = [];
        foreach (webConfigList(name: 'social_login') as $social) {
            $config = [
                'login_medium' => $social['login_medium'],
                'status' => (boolean)$social['status']
            ];
            $socialLoginConfig[] = $config;
        }

        foreach (webConfigList(name: 'apple_login') as $social) {
            $config = [
                'login_medium' => $social['login_medium'],
                'status' => (boolean)$social['status']
            ];
            $socialLoginConfig[] = $config;
        }

        $languageArray = [];
        foreach (webConfigList(name: 'pnc_language') as $language) {
            $languageArray[] = [
                'code' => $language,
                'name' => Helpers::get_language_name($language)
            ];
        }

        $offlinePayment = null;
        $offlinePaymentStatus = (getWebConfig(name: 'offline_payment')['status'] ?? 0) == 1;
        if ($offlinePaymentStatus) {
            $offlinePayment = [
                'name' => 'offline_payment',
                'image' => dynamicAsset(path: 'public/assets/back-end/img/pay-offline.png'),
            ];
        }

        $waysHere = $this->waysChosenHere(request());
        $paymentMethods = $waysHere === null ? $this->offeredPaymentMethods() : $this->asTheAppReadsThem($waysHere);

        $shippingType = $this->cacheInHouseShippingType();
        $companyLogo = getWebConfig(name: 'company_web_logo');
        $companyFavIcon = getWebConfig(name: 'company_fav_icon');
        $companyShopBanner = getWebConfig(name: 'shop_banner');

        $loginOptions = getLoginConfig(key: 'login_options') ?? LoginSetup::WAYS_UNTIL_SOMEBODY_CHOOSES;
        $socialMediaLoginOptions = loginConfigList(key: 'social_media_for_login');

        foreach ($socialMediaLoginOptions as $socialMediaLoginKey => $socialMediaLogin) {
            $socialMediaLoginOptions[$socialMediaLoginKey] = (int)$socialMediaLogin;
        }

        $customerLogin = [
            'login_option' => $loginOptions,
            'social_media_login_options' => $socialMediaLoginOptions
        ];

        $emailVerification = getLoginConfig(key: 'email_verification') ?? 0;
        $phoneVerification = getLoginConfig(key: 'phone_verification') ?? 0;

        $firebaseOTPVerification = getWebConfig(name: 'firebase_otp_verification');
        $customerVerification = [
            'status' => (int)($emailVerification == 1 || $phoneVerification == 1) ? 1 : 0,
            'phone' => (int)$phoneVerification,
            'email' => (int)$emailVerification,
            'firebase' => (int)($firebaseOTPVerification && $firebaseOTPVerification['status'] && $firebaseOTPVerification['web_api_key']),
        ];

        $maintenanceMode = [
            'maintenance_status' => (int)$this->checkMaintenanceMode(),
            'selected_maintenance_system' => getWebConfig(name: 'maintenance_system_setup') ?? [],
            'maintenance_messages' => getWebConfig(name: 'maintenance_message_setup') ?? [],
            'maintenance_type_and_duration' => getWebConfig(name: 'maintenance_duration_setup') ?? [],
        ];

        $themeComfortablePanelVersion = '';

        $systemTax = null;
        if (getCheckAddonPublishedStatus(moduleName: 'TaxModule')) {
            $systemTax = SystemTaxSetup::where('is_active', 1)->where('is_default', 1)->first();
        }

        $auctionFeatureStatus = getWebConfig(name: 'auction_feature_status');

        $systemColors = getWebConfig('colors');



$metaAppTracking = MetaAppIntegration::where('app_type', 'customer')
    ->get()
    ->keyBy('platform');
// An app that asks nobody, because it was built before the question, tells Meta nothing where this shop asks first.
$mayAdvertise = app(PrivacyGate::class)->allows(request());




        return response()->json([

'meta_app_tracking' => [
'android' => isset($metaAppTracking['android']) ? [
    'enabled' => $mayAdvertise && $metaAppTracking['android']->is_active,
    'meta_app_id' => $metaAppTracking['android']->meta_app_id,
    'client_token' => $metaAppTracking['android']->client_token,
    'package_name' => $metaAppTracking['android']->package_name,
    'events' => $metaAppTracking['android']->events ?? [],
] : null,

    'ios' => isset($metaAppTracking['ios']) ? [
    'enabled' => $mayAdvertise && $metaAppTracking['ios']->is_active,
    'meta_app_id' => $metaAppTracking['ios']->meta_app_id,
    'client_token' => $metaAppTracking['ios']->client_token,
    'bundle_id' => $metaAppTracking['ios']->bundle_id,
    'events' => $metaAppTracking['ios']->events ?? [],
] : null,
],

            'primary_color' => $systemColors['primary'] ?? '',
            'secondary_color' => $systemColors['secondary'] ?? '',
            'primary_color_light' => $systemColors['primary_light'] ?? '',
            'brand_setting' => (string)getWebConfig(name: 'product_brand'),
            'digital_product_setting' => (string)getWebConfig(name: 'digital_product'),
            'system_default_currency' => (int)getWebConfig(name: 'system_default_currency'),
            'digital_payment' => (boolean)(getWebConfig(name: 'digital_payment')['status'] ?? 0),
            'cash_on_delivery' => (boolean)(getWebConfig(name: 'cash_on_delivery')['status'] ?? 0),
            'seller_registration' => (string)getWebConfig(name: 'seller_registration') ?? 0,
            'pos_active' => (string)getWebConfig(name: 'seller_pos') ?? 0,
            'company_name' => getWebConfig(name: 'company_name') ?? '',
            'company_phone' => app(MarketSupportTelephone::class)->shown(),
            'company_email' => getWebConfig(name: 'company_email') ?? '',
            'company_logo' => $companyLogo,
            'company_cover_image' => $companyShopBanner,
            'company_fav_icon' => $companyFavIcon,
            'delivery_country_restriction' => (int)getWebConfig(name: 'delivery_country_restriction'),
            'delivery_zip_code_area_restriction' => (int)getWebConfig(name: 'delivery_zip_code_area_restriction'),
            'unified_address' => $this->unifiedAddressConfig(),
            'base_urls' => [
                'product_image_url' => ProductManager::product_image_path('product'),
                'product_thumbnail_url' => ProductManager::product_image_path('thumbnail'),
                'digital_product_url' => app(DigitalFileAddressService::class)->publicBaseUrl(),
                'brand_image_url' => dynamicStorage(path: 'storage/app/public/brand'),
                'customer_image_url' => dynamicStorage(path: 'storage/app/public/profile'),
                'banner_image_url' => dynamicStorage(path: 'storage/app/public/banner'),
                'category_image_url' => dynamicStorage(path: 'storage/app/public/category'),
                'review_image_url' => dynamicStorage(path: 'storage/app/public'),
                'seller_image_url' => dynamicStorage(path: 'storage/app/public/seller'),
                'shop_image_url' => dynamicStorage(path: 'storage/app/public/shop'),
                'notification_image_url' => dynamicStorage(path: 'storage/app/public/notification'),
                'delivery_man_image_url' => dynamicStorage(path: 'storage/app/public/delivery-man'),
                'support_ticket_image_url' => dynamicStorage(path: 'storage/app/public/support-ticket'),
                'chatting_image_url' => dynamicStorage(path: 'storage/app/public/chatting'),
            ],
            'static_urls' => [
                'contact_us' => route('contacts'),
                'brands' => route('brands'),
                'categories' => route('categories'),
                'customer_account' => route('user-account'),
            ],
            'about_us' => null,
            'privacy_policy' => null,
            'faq' => $this->cacheHelpTopicTable(),
            'terms_&_conditions' => null,
            'refund_policy' => null,
            'return_policy' => null,
            'cancellation_policy' => null,
            'shipping_policy' => null,
            'company_reliability' => getWebConfig(name: 'company_reliability'),
            'currency_list' => $this->cacheCurrencyTable(),
            'currency_symbol_position' => getWebConfig(name: 'currency_symbol_position') ?? 'right',
            'business_mode' => getWebConfig(name: 'business_mode'),
            'language' => $languageArray,
            'colors' => $this->cacheColorsList(),
            'unit' => units(),
            'shipping_method' => getWebConfig(name: 'shipping_method'),
            'email_verification' => (boolean)getLoginConfig(key: 'email_verification'),
            'phone_verification' => (boolean)getLoginConfig(key: 'phone_verification'),
            'country_code' => StorefrontCatalog::country() ?? getWebConfig(name: 'country_code'),
            'social_login' => $socialLoginConfig,
            'currency_model' => getWebConfig(name: 'currency_model'),
            'forgot_password_verification' => getWebConfig(name: 'forgot_password_verification'),
            'announcement' => getWebConfig(name: 'announcement'),
            'pixel_analytics' => getWebConfig(name: 'pixel_analytics'),
            'software_version' => SOFTWARE_VERSION,
            'decimal_point_settings' => (int)getWebConfig(name: 'decimal_point_settings'),
            'inhouse_selected_shipping_type' => $shippingType,
            'billing_input_by_customer' => (int)getWebConfig(name: 'billing_input_by_customer'),
            'minimum_order_limit' => (int)getWebConfig(name: 'minimum_order_limit'),
            'wallet_status' => (int)getWebConfig(name: 'wallet_status'),
            'loyalty_point_status' => (int)getWebConfig(name: 'loyalty_point_status'),
            'loyalty_point_exchange_rate' => (int)getWebConfig(name: 'loyalty_point_exchange_rate'),
            // The same rate as it is divided by. The key above is a whole number, which every installed app reads, and an operator may type 162.5.
            'loyalty_point_exact_exchange_rate' => WhatAPointIsWorth::pointsPerUnit(),
            'loyalty_point_minimum_point' => (int)getWebConfig(name: 'loyalty_point_minimum_point'),
            // What an order earns, as a percentage of its value (E-02, J-V2). The apps were told the status, the exchange rate and the
            // minimum but never the earn rate, so neither could say what an order is about to earn -- the one loyalty number a customer
            // sees before they buy. Through getWebConfig it is the MARKET's rate wherever a market has its own programme.
            'loyalty_point_item_purchase_point' => (float)getWebConfig(name: 'loyalty_point_item_purchase_point'),
            'payment_methods' => $paymentMethods,
            // The methods THIS storefront may offer (J-09.4), beside the global list and never in place of it: a client that reads only
            // `payment_methods` is answered exactly what it was answered before this existed.
            'storefront_payment_methods' => $waysHere === null
                ? $this->withoutThoseOfTheListBelow(methods: $this->paymentMethodsOfTheStorefront(paymentMethods: $paymentMethods))
                : $paymentMethods,
            'offline_payment' => $offlinePayment,
            'payment_method_image_path' => dynamicStorage(path: 'storage/app/public/payment_modules/gateway_image'),
            'ref_earning_status' => getWebConfig(name: 'ref_earning_status') ?? 0,
            'active_theme' => theme_root_path(),
            'theme_comfortable_panel_version' => $themeComfortablePanelVersion,
            'popular_tags' => $this->cacheTagTable(),
            'guest_checkout' => (int)getWebConfig(name: 'guest_checkout'),
            'upload_picture_on_delivery' => getWebConfig(name: 'upload_picture_on_delivery'),
            'user_app_version_control' => getWebConfig(name: 'user_app_version_control'),
            'seller_app_version_control' => getWebConfig(name: 'seller_app_version_control'),
            'delivery_man_app_version_control' => getWebConfig(name: 'delivery_man_app_version_control'),
            'add_funds_to_wallet' => (int)getWebConfig(name: 'add_funds_to_wallet'),
            'minimum_add_fund_amount' => getWebConfig(name: 'minimum_add_fund_amount'),
            'maximum_add_fund_amount' => getWebConfig(name: 'maximum_add_fund_amount'),
            'inhouse_temporary_close' => getWebConfig(name: 'temporary_close'),
            'inhouse_vacation_add' => getWebConfig(name: 'vacation_add'),
            'free_delivery_status' => (int)getWebConfig(name: 'free_delivery_status'),
            'free_delivery_over_amount' => getWebConfig(name: 'free_delivery_over_amount'),
            'free_delivery_responsibility' => getWebConfig(name: 'free_delivery_responsibility'),
            'free_delivery_over_amount_seller' => getWebConfig(name: 'free_delivery_over_amount_seller'),
            'minimum_order_amount_status' => (int)getWebConfig(name: 'minimum_order_amount_status'),
            'minimum_order_amount' => getWebConfig(name: 'minimum_order_amount'),
            'minimum_order_amount_by_seller' => (int)getWebConfig(name: 'minimum_order_amount_by_seller'),
            'order_verification' => (int)getWebConfig(name: 'order_verification'),
            'referral_customer_signup_url' => route('home') . '?referral_code=',
            'system_timezone' => getWebConfig(name: 'timezone'),
            'refund_day_limit' => getWebConfig(name: 'refund_day_limit') ?? 0,
            'map_api_status' => (int)getWebConfig(name: 'map_api_status'),
            'default_location' => WhereAMapOpens::asTheAppsReadIt(),
            'vendor_review_reply_status' => (int)getWebConfig(name: 'vendor_review_reply_status') ?? 0,
            'maintenance_mode' => $maintenanceMode,
            'customer_login' => $customerLogin,
            'customer_verification' => $customerVerification,
            'otp_resend_time' => app(OneTimeCodeResendInterval::class)->seconds(),
            'vendor_forgot_password_method' => getWebConfig(name: 'vendor_forgot_password_method') ?? 'phone',
            'vendor_forgot_password_sms_method' => ($firebaseOTPVerification['status'] ?? 0) == 1 ? 'firebase' : 'sms',
            'deliveryman_forgot_password_method' => getWebConfig(name: 'deliveryman_forgot_password_method') ?? 'phone',
            'blog_page' => Route::has('app.blog.index') && getWebConfig(name: 'blog_feature_active_status') ? route('app.blog.index') : '',
            'in_house_shop' => getInHouseShopConfig(),
            'product_max_unit_price_range' => getProductMaxUnitPriceRange(),
            'product_min_unit_price_range' => getProductMinUnitPriceRange(),

            'system_tax_type' => $systemTax?->tax_type ?? 'order_wise',
            'system_tax_include_status' => (int)$systemTax?->is_included,
            'is_ai_features_enabled' => (int)$this->getActiveAIProviderConfig()?->status ?? 0,
            'server_upload_max_filesize' => ini_get('upload_max_filesize'),
            'server_post_max_size' => ini_get('post_max_size'),
            'system_image_file_upload_max_size' => getFileUploadMaxSize(type: 'image'),
            'system_general_file_upload_max_size' => getFileUploadMaxSize(type: 'file'),
            'vendor_can_edit_order_status' => getWebConfig('vendor_can_edit_order') ?? 0,

            'auction_feature_status' => $auctionFeatureStatus,
            'auction_commission_percentage' => getWebConfig(name: 'auction_commission_percentage'),
            'auction_expired_visibility_duration' => getWebConfig(name: 'auction_expired_visibility_duration'),
            'auction_entry_fee_amount_status' => getWebConfig(name: 'auction_entry_fee_amount_status'),
            'auction_entry_fee_amount_value' => getWebConfig(name: 'auction_entry_fee_amount_value'),
            'auction_upcoming_visibility_duration' => getWebConfig(name: 'auction_upcoming_visibility_duration'),
            'auction_winner_claim_time_limit' => getWebConfig(name: 'auction_winner_claim_time_limit'),
            'auction_home_page_setup' => getWebConfig(name: 'auction_home_page_setup'),
            'auction_home_bg_image' => getWebConfig(name: 'auction_home_bg_image'),
            'auction_commitments' => getWebConfig(name: 'auction_commitments'),
            'active_auction_for_vendor' => $auctionFeatureStatus && (int)(getWebConfig(name: 'active_auction_for_vendor') ?? 0),
            'active_auction_for_customer' => $auctionFeatureStatus && (int)(getWebConfig(name: 'active_auction_for_customer') ?? 0),
        ]
            // The money of the storefront the app asked for, so it formats prices in that currency with that currency's decimals rather
            // than working them out from a numeric setting. Absent entirely unless a storefront trades in its own currency (GCC-05).
            + app(StorefrontCurrency::class)->apiMoney()
            // And, where the platform's own money is shown instead, the decimals each currency is written with (B-03, J-109). Absent while
            // the money service's own switch for it is off, which is how it ships.
            + app(StorefrontCurrency::class)->apiDecimals()
            // And whether there are several countries to choose from at all, as the panel's switch has it.
            + app(MultiCountryMode::class)->toldToTheApps()
            // And WHICH markets are paused, beside the platform's one maintenance switch rather than instead of it (K-V4): with six markets,
            // a seller whose market is stopped and a seller whose market is selling were told the same thing, and a seller who works in both
            // could not tell which of them stopped. Keyed by country, because this answer resolves no storefront of its own; absent while
            // storefronts are off, and a market that is selling is not in the map.
            + app(StorefrontLifecycle::class)->apiPause()
            // And whether to ASK the customer for their marketing choice, which channels, and what to call the fields it posts
            // (A2-13). The field names are the server's own, so an app cannot drift from the endpoint that reads the answer.
            // Absent entirely while the forms switch or the consent gate is off, which is every installation today.
            + app(MarketingConsentChoice::class)->apiAsk()
            // And whether to ask before the app measures or advertises, and how it brings the answer back. Absent where no consent rule is in force.
            + app(ConsentRules::class)->toldToTheApps()
            // And how an order of this storefront may be paid later (D2-09). A list of its own, because the two above are also what a wallet is
            // topped up with, and nothing but an order is ever paid later. Absent while paying later is off, which is how it ships.
            + $this->waysToPayLater($waysHere)
            + $this->whereTheWaysAreAskedFor($waysHere)
            + app(PlansUnderAPrice::class)->toldToTheApps()
            // The kinds of people and shops with a page of their own. Absent while the app shows none, and then the app asks for none.
            + app(ProfilesInTheApp::class)->toldToTheApps()
            // And which features work here at this moment, as the page of the features in the panel has it, so that an app shows or hides them by one list.
            // The settings above keep their names and their answers. How a protection stands is not among them.
            + app(FeatureStates::class)->toldToTheApps());
    }

    /** A company with a row among the gateways and an account for paying later stands in the list of paying later alone, which knows its amounts. */
    private function withoutThoseOfTheListBelow(Collection $methods): Collection
    {
        $payLater = app(BnplMode::class);

        return $payLater->isOn()
            ? $methods->reject(static fn (object $method): bool => $payLater->concerns(PaymentGatewayCatalog::canonicalKey((string) $method->key_name)))->values()
            : $methods;
    }

    /** @return array{storefront_pay_later_methods?: \Illuminate\Support\Collection} */
    private function waysToPayLater(?OfferedWays $waysHere): array
    {
        if (!app(BnplMode::class)->isOn()) {
            return [];
        }

        $later = app(BnplOffer::class)->forTheApp();

        return ['storefront_pay_later_methods' => $waysHere === null
            ? $this->paymentMethodsOfTheStorefront(paymentMethods: $later)
            : $later->filter(static fn (object $method): bool => $waysHere->has($method->key_name))->values()];
    }

    /** What this market is offered the new way, or null while it runs on its old settings and this answer is what it always was. */
    private function waysChosenHere(HttpRequest $request): ?OfferedWays
    {
        return app(WaysToPayHere::class)->ofAnApp(
            request: $request,
            market: app(ContextOfADoor::class)->market(),
            contextOn: static fn (PaymentChannel $channel): PaymentContext => app(ContextOfADoor::class)->here(channel: $channel, amount: null, shoppingIn: null),
        );
    }

    /**
     * The installed apps read two lists, one for every market and one for theirs, and both say the same here. What is paid later stands in its own list,
     * with the smallest and the largest order, so that no way is shown twice.
     */
    private function asTheAppReadsThem(OfferedWays $waysHere): Collection
    {
        $payLater = app(BnplMode::class);

        return collect($waysHere->online())
            ->reject(static fn (WayToPay $way): bool => $payLater->isOn() && $payLater->concerns($way->key))
            ->map(static fn (WayToPay $way): array => $way->toTheApp())
            ->values();
    }

    /** Where an app asks what one basket or one order may be paid with. Absent while nothing is chosen the new way here and no e-mail address is asked for, and then the lists above are the answer. */
    private function whereTheWaysAreAskedFor(?OfferedWays $waysHere): array
    {
        return $waysHere === null && !app(EmailAtTheDoor::class)->isAskedSomewhere()
            ? []
            : ['payment_options' => ['url' => route('api.v1.payment-options'), 'version' => $waysHere?->version]];
    }

    /**
     * What an app needs to ask for the Saudi address: whether it is in use (off, soft or strict), the shape of the National Address and
     * where the region and city lists are. The ZIP code settings above keep their meaning.
     *
     * @return array{mode: string, national_address_pattern: string, regions_url: string, cities_url: string}
     */
    /**
     * The payment methods this answer offers an app, with the stored credentials stripped off.
     *
     * A method of its own, rather than a block inside configuration(), for the same reason
     * unifiedAddressConfig() is one: configuration() reads two dozen tables, so a test of this
     * question would otherwise have to build the whole of them to ask it.
     *
     * THE ROUTING RULES APPLY HERE TOO, not only on the web payment page (D2-06). This answer is what
     * the mobile app offers, and before this it was the one surface a `hide` rule could not reach -- so
     * a gateway an operator had switched off for everyone stayed on every phone.
     *
     * There is no cart, no amount and no delivery address at this point, so only rules that name
     * neither an amount band nor a country can be decided here; the rest are left to the payment
     * start, which has the order in front of it. With no rule at all the list comes back unchanged, so
     * this answer is what it was until a rule exists.
     *
     * @return \Illuminate\Support\Collection
     */
    public function offeredPaymentMethods()
    {
        $paymentMethods = (new PaymentRoutingService())->applyToModelsWithoutAnOrder(payment_gateways());

        $paymentMethods->map(function ($payment) {
            $payment->additional_datas = json_decode($payment->additional_data);

            unset(
                $payment->additional_data,
                $payment->live_values,
                $payment->test_values,
                $payment->id,
                $payment->settings_type,
                $payment->mode,
                $payment->is_active,
                $payment->created_at,
                $payment->updated_at
            );
        });

        return $paymentMethods;
    }

    /**
     * The payment methods the storefront of this request may offer (J-09.4).
     *
     * `payment_methods` cannot answer this and must not try. It is the GLOBAL list, and it applies only routing rules that name neither an
     * amount band nor a country, for the reason `PaymentRoutingService::resolveWithoutAnOrder` gives: there is no order yet, so hiding a
     * method on a maybe would hide a method the customer is entitled to. A client that reads only that key keeps the answer it has always
     * had.
     *
     * What this key adds is the part the market DOES settle. The app says which storefront it is asking for, so:
     *
     *   - a hide rule bound to that country can be judged, which the global list has to skip. A rule bound to an amount band still cannot
     *     be, and is still left alone;
     *   - the currency is known, so `GatewayCurrencyPolicy` can be asked the same question the customer's checkout asks it at the moment a
     *     payment starts. That is where a method that cannot take this market's money is refused today -- after the customer has chosen
     *     it. A gateway with no currency list for this market, and a three-decimal market whose gateway nobody has verified, are both
     *     absent here instead;
     *   - the MERCHANT half can be asked: whether this shop's account with that provider has actually been confirmed live in this market,
     *     in this currency ({@see GatewayCapabilityRegistry}). A gateway's own currency list says what the gateway can do in general and
     *     nothing about whether the merchant can collect in Kuwait, and the market's readiness check already asks exactly this question
     *     ({@see \App\Services\Payments\StorefrontPaymentReadiness::anEligibleGateway}) -- so an app was being offered a method whose
     *     provider nobody had confirmed for its market, which the platform already knew it could not take a payment through.
     *
     * The LEGAL ENTITY of the market is deliberately NOT asked here. A market whose gateway account is filed under another company's name
     * is not a market that offers one method fewer: `AccountOfTheSellingCompany` reads it as having no account of its own, and the payment
     * is then taken through the platform's own settings, which is what every market with no account at all does. Whether that configuration
     * is legitimate is the owner's open decision (recorded on `PaymentBelongsToOrder` and in that service's own notes), and until it is
     * answered there is no rule here to apply.
     *
     * While storefronts are off, and for the default storefront, this is the global list with the everywhere-rules applied -- the same
     * list, because the currency policy refuses nothing when no storefront trades in its own money, the capability registry refuses
     * nothing while it is off, and a country rule of the one market there is was already an everywhere rule in effect.
     *
     * @param \Illuminate\Support\Collection $paymentMethods
     * @return \Illuminate\Support\Collection
     */
    private function paymentMethodsOfTheStorefront($paymentMethods)
    {
        // StorefrontCatalog::storefront(), not StorefrontContext::current(): this route binds no storefront context, and the catalog's
        // reader is the one that falls back to resolving the REQUEST -- which is where the app's `X-Storefront` header is. Asking the
        // bound context would have answered the default market for every market, which is the trap this platform has paid for before.
        // Null while storefronts are off, where the one storefront there is answers.
        $storefront = StorefrontCatalog::storefront() ?? StorefrontContext::current()->storefront;

        // The currency and merchant-account halves are `MethodsThisMarketCanCollectWith`, which the WEBSITE's payment page asks too: one
        // rule in one place, because a list the app is offered and a list the website offers must not be able to disagree about which
        // methods this market can take money with.
        return app(MethodsThisMarketCanCollectWith::class)->keep(
            (new PaymentRoutingService())->applyToModelsForStorefront($paymentMethods, $storefront),
        );
    }

    public function unifiedAddressConfig(): array
    {
        return [
            'mode' => AddressSchema::mode(),
            'national_address_pattern' => '^' . NationalAddress::inputPattern() . '$',
            'regions_url' => url('api/v1/address/regions'),
            'cities_url' => url('api/v1/address/cities'),
        ] + (AddressAbilities::isOn(AddressAbility::PlacesForm) ? ['places' => [
            'countries_url' => url('api/v1/address/countries'),
            'form_url' => url('api/v1/address/form'),
            'places_url' => url('api/v1/address/places'),
            'missing_url' => AddressAbilities::isOn(AddressAbility::MissingPlaces) ? url('api/v1/address/missing-places') : null,
        ]] : []);
    }

    public function getBusinessPagesList(Request $request)
    {
        $businessPages = app(StorefrontLegalPages::class)->withVersionsNamed(pages: $this->cacheBusinessPagesTable());
        if ($request['type'] == 'default') {
            $businessPages = $businessPages?->where('default_status', 1);
        }
        if ($request['type'] == 'pages') {
            $businessPages = $businessPages?->where('default_status', 0);
        }

        // Copies, because the pages came out of the cache the website reads the same rows from.
        return $businessPages->map(static fn (BusinessPage $page): BusinessPage => (clone $page)->setAttribute('title', nameForItsReaders($page->said('title')))->unsetRelation('translations'))->values();
    }
}