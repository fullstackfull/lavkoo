<?php

namespace App\Services\Features;

use App\Models\SalesChannelAccount;
use App\Models\Setting;
use App\Models\ZenderSetting;
use App\Services\Accounting\Odoo\OdooConnections;
use App\Services\Analytics\Support\AnalyticsPolicy;
use App\Services\Catalogue\ProductFacts;
use App\Services\Catalogue\ProductFilterChoices;
use App\Services\Catalogue\ProductQuestions;
use App\Services\Documents\LongSheets;
use App\Services\Fulfillment\Centre\LogisticsRights;
use App\Services\Fulfillment\SellerParcels;
use App\Services\Fulfillment\Decision\Rules\OwnersRules;
use App\Services\Geography\Matching\CarrierPlacesSwitch;
use App\Services\Geography\GeographySwitch;
use App\Services\Commerce\CampaignCoupons;
use App\Services\Coupon\CouponRedemption;
use App\Services\Coupon\CouponSwitches;
use App\Services\DeliverySyria\DeliverySyriaConfigService;
use App\Services\Identity\GuestIdentifier;
use App\Services\Marketplace\OutsideSellers;
use App\Services\Money\MoneyRules;
use App\Services\MyFatoorah\GatewayConfigRepository;
use App\Services\Notification\WhatsAppSenders;
use App\Services\Payments\Bnpl\BnplMode;
use App\Services\Payments\GatewayCapabilityRegistry;
use App\Services\Payments\OfferedOfflinePaymentMethod;
use App\Services\Platform\Policy;
use App\Services\PlatformAdmin\PlatformAdminSchema;
use App\Services\ProductCards\ProductCards;
use App\Services\Profiles\Commission\CommissionStage;
use App\Services\Profiles\ProfileSettings;
use App\Services\Refund\CreditNotes;
use App\Services\Settings\StoredCredentials;
use App\Services\Storefront\ComparedProducts;
use App\Services\Storefront\MultiCountryMode;
use Illuminate\Support\Facades\DB;
use Modules\AI\app\Models\AISetting;
use function App\Utils\payment_gateways;
use App\Services\Wholesale\WholesaleSettings;

/**
 * Every feature of the shop that can be on or off, by the part of the shop it belongs to.
 *
 * A line here switches nothing: it names where the switch already is, so that one page can say how all of them stand. The words of a feature are
 * `feature_<key>` and `feature_what_<key>`. `here` is given only to a feature whose switch the website
 * and both apps ask on every request, and `told` and `toldToSellers` to one an app can show or hide by it: how a protection stands is never told.
 */
final class FeatureRegistry
{
    /** The parts of the shop, in the order of the page, with the picture of each. */
    public const GROUPS = [
        'selling' => 'bag_full',
        'customers' => 'heart',
        'goods' => 'shelf',
        'coupons' => 'megaphone',
        'sellers' => 'door',
        'people' => 'gift',
        'countries' => 'van',
        'papers' => 'card',
        'connections' => 'rings',
        'safety' => 'lock',
    ];

    private const ORDER_SETTINGS = ['admin.business-settings.order-settings.index'];

    private const CUSTOMER_SETTINGS = ['admin.business-settings.customer-settings'];

    private const PRODUCT_SETTINGS = ['admin.business-settings.product-settings.index'];

    private const SELLER_SETTINGS = ['admin.business-settings.vendor-settings.index'];

    private const WAYS_TO_PAY = ['admin.third-party.payment-method.index'];

    private const DELIVERY_ZONES = ['admin.business-settings.delivery-zone.index'];

    private const RULES_OF_THE_COUPONS = ['admin.settings.policies.group', ['group' => 'coupons']];

    private const PROFILE_SETTINGS = ['admin.profiles.settings.show'];

    /** @return array<string, Feature> by key */
    public static function all(): array
    {
        return collect([
            ...self::selling(), ...self::customers(), ...self::goods(), ...self::coupons(), ...self::sellers(),
            ...self::people(), ...self::countries(), ...self::papers(), ...self::connections(), ...self::safety(),
        ])->keyBy('key')->all();
    }

    public static function of(string $key): ?Feature
    {
        return self::all()[$key] ?? null;
    }

    /** @return list<Feature> */
    private static function selling(): array
    {
        $everybody = [Feature::WEB, Feature::APP];

        return [
            new Feature(key: 'guest_checkout', group: 'selling', reach: $everybody, switch: FeatureSwitch::setting('guest_checkout'), page: self::ORDER_SETTINGS, here: true, told: true),
            new Feature(key: 'order_on_one_page', group: 'selling', reach: [Feature::APP], switch: FeatureSwitch::shipped(ShippedFeatures::ORDER_ON_ONE_PAGE), here: true, told: true),
            new Feature(key: 'cash_on_delivery', group: 'selling', reach: $everybody, switch: FeatureSwitch::statusIn('cash_on_delivery'), page: self::WAYS_TO_PAY, told: true),
            new Feature(key: 'online_payment', group: 'selling', reach: $everybody, switch: FeatureSwitch::statusIn('digital_payment'), needs: [
                Need::given(static fn (): bool => payment_gateways()->isNotEmpty(), 'needs_a_payment_company_that_is_ready'),
            ], page: self::WAYS_TO_PAY, told: true),
            new Feature(key: 'myfatoorah', group: 'selling', reach: $everybody, switch: FeatureSwitch::asked(static fn (): array => match (true) {
                !config('myfatoorah.enabled') => [false, FeatureSwitch::OFF_ON_THE_SERVER],
                default => FeatureSwitch::saidInThePanel(app(GatewayConfigRepository::class)->get()->activeInAdmin),
            }, variable: 'MYFATOORAH_ENABLED'), needs: [
                Need::given(static fn (): bool => filled(app(GatewayConfigRepository::class)->get()->apiKey), 'needs_a_key_of_the_payment_company'),
            ], page: ['admin.third-party.payment-method.myfatoorah.index'], after: 'online_payment'),
            new Feature(key: 'pay_in_instalments', group: 'selling', reach: $everybody, switch: FeatureSwitch::server('gcc.payments.bnpl.mode', 'GCC_BNPL_MODE', on: BnplMode::PREPARED), needs: [
                Need::database('bnpl_payment_attempts', 'bnpl_attempt_operations'),
                Need::given(self::hasAContractForInstalments(...), 'needs_a_contract_with_a_company_for_instalments'),
            ], page: self::WAYS_TO_PAY),
            new Feature(key: 'offline_payment', group: 'selling', reach: $everybody, switch: FeatureSwitch::statusIn('offline_payment'), needs: [
                Need::given(static fn (): bool => app(OfferedOfflinePaymentMethod::class)->listForCustomers()->exists(), 'needs_an_account_to_transfer_to'),
            ], page: ['admin.third-party.offline-payment-method.index'], told: true),
            new Feature(key: 'minimum_order', group: 'selling', reach: $everybody, switch: FeatureSwitch::setting('minimum_order_amount_status'), page: self::ORDER_SETTINGS, told: true),
            new Feature(key: 'wholesale_prices', group: 'selling', reach: [Feature::WEB, Feature::APP, Feature::PANEL], switch: FeatureSwitch::setting(WholesaleSettings::STATUS), needs: [
                Need::database(...WholesaleSettings::TABLES),
            ], page: ['admin.wholesale.index'], here: true, beware: 'the_members_of_the_groups_pay_what_everybody_pays_until_it_is_on_again', told: true),
            new Feature(key: 'free_delivery', group: 'selling', reach: $everybody, switch: FeatureSwitch::setting('free_delivery_status'), page: self::ORDER_SETTINGS, told: true),
            new Feature(key: 'delivery_code', group: 'selling', reach: $everybody, switch: FeatureSwitch::setting('order_verification'), page: self::ORDER_SETTINGS, told: true),
            new Feature(key: 'chosen_countries', group: 'selling', reach: $everybody, switch: FeatureSwitch::setting('delivery_country_restriction'), page: self::DELIVERY_ZONES),
            new Feature(key: 'chosen_postcodes', group: 'selling', reach: $everybody, switch: FeatureSwitch::setting('delivery_zip_code_area_restriction'), page: self::DELIVERY_ZONES),
        ];
    }

    /** @return list<Feature> */
    private static function customers(): array
    {
        $everybody = [Feature::WEB, Feature::APP];

        return [
            new Feature(key: 'wallet', group: 'customers', reach: $everybody, switch: FeatureSwitch::setting('wallet_status'), page: self::CUSTOMER_SETTINGS, here: true, beware: 'customers_cannot_use_the_money_in_their_wallet_until_it_is_on_again', told: true),
            new Feature(key: 'wallet_topup', group: 'customers', reach: $everybody, switch: FeatureSwitch::setting('add_funds_to_wallet'), page: self::CUSTOMER_SETTINGS, after: 'wallet', here: true, told: true),
            new Feature(key: 'loyalty_points', group: 'customers', reach: $everybody, switch: FeatureSwitch::setting('loyalty_point_status'), page: self::CUSTOMER_SETTINGS, here: true, beware: 'customers_cannot_use_their_points_until_they_are_on_again', told: true),
            new Feature(key: 'invite_a_friend', group: 'customers', reach: $everybody, switch: FeatureSwitch::setting('ref_earning_status'), page: self::CUSTOMER_SETTINGS, told: true),
            new Feature(key: 'abandoned_cart', group: 'customers', reach: [Feature::WEB], switch: FeatureSwitch::setting('abandoned_cart_reminder_status'), needs: [
                Need::database('abandoned_cart_reminders'),
            ], page: ['admin.business-settings.abandoned-cart.index']),
            new Feature(key: 'marketing_consent', group: 'customers', reach: $everybody, switch: FeatureSwitch::server('marketing.consent.enabled', 'GCC_MARKETING_CONSENT')),
            new Feature(key: 'newsletter', group: 'customers', reach: [Feature::WEB, Feature::PANEL], switch: FeatureSwitch::server('marketing.newsletter.enabled', 'GCC_MARKETING_NEWSLETTER'), needs: [
                Need::database('newsletter_deliveries'),
            ], page: ['admin.customer.subscriber-list'], after: 'marketing_consent'),
        ];
    }

    /** @return list<Feature> */
    private static function goods(): array
    {
        $everybody = [Feature::WEB, Feature::APP];

        return [
            new Feature(key: 'brands', group: 'goods', reach: [...$everybody, Feature::SELLERS], switch: FeatureSwitch::setting('product_brand'), page: self::PRODUCT_SETTINGS, beware: 'products_that_have_a_brand_disappear_from_the_shop_while_it_is_off', told: true),
            new Feature(key: 'digital_products', group: 'goods', reach: [...$everybody, Feature::SELLERS], switch: FeatureSwitch::setting('digital_product'), page: self::PRODUCT_SETTINGS, told: true),
            new Feature(key: 'bought_together', group: 'goods', reach: $everybody, switch: FeatureSwitch::setting('bought_together_status'), page: self::PRODUCT_SETTINGS, told: true),
            new Feature(key: 'more_filters', group: 'goods', reach: $everybody, switch: FeatureSwitch::setting(ProductFilterChoices::SETTING), here: true, told: true),
            new Feature(key: 'product_facts', group: 'goods', reach: [...$everybody, Feature::SELLERS], switch: FeatureSwitch::setting(ProductFacts::SETTING), needs: [
                Need::database('product_facts', 'product_fact_choices', 'product_fact_values'),
            ], page: ['admin.product-facts.index'], here: true, told: true),
            new Feature(key: 'product_questions', group: 'goods', reach: [...$everybody, Feature::SELLERS], switch: FeatureSwitch::setting(ProductQuestions::SETTING), needs: [
                Need::database('product_questions'),
            ], page: ['admin.reviews.questions.index'], here: true, told: true),
            new Feature(key: 'product_compare', group: 'goods', reach: [Feature::WEB], switch: FeatureSwitch::setting(ComparedProducts::SETTING), here: true),
            new Feature(key: 'people_looking_now', group: 'goods', reach: [Feature::WEB], switch: FeatureSwitch::setting('product_live_viewers_status'), page: self::PRODUCT_SETTINGS, after: 'visits_are_counted'),
            new Feature(key: 'blog', group: 'goods', reach: $everybody, switch: FeatureSwitch::setting('blog_feature_active_status'), needs: [Need::addon('Blog')], page: ['admin.blog.view'], here: true, told: true),
            new Feature(key: 'auctions', group: 'goods', reach: [...$everybody, Feature::SELLERS], switch: FeatureSwitch::setting('auction_feature_status'), needs: [Need::addon('Auction')], page: ['admin.system-setup.addon.index'], told: true),
            new Feature(key: 'writing_helper', group: 'goods', reach: [Feature::PANEL, Feature::SELLERS], switch: FeatureSwitch::asked(static fn (): array => FeatureSwitch::saidInThePanel(AISetting::query()->where('status', 1)->exists())), needs: [
                Need::addon('AI'),
                Need::database('ai_settings'),
                Need::given(static fn (): bool => AISetting::query()->whereNotNull('api_key')->where('api_key', '!=', '')->exists(), 'needs_a_key_of_the_company_that_writes'),
            ], page: ['admin.third-party.ai-setting.index'], toldToSellers: true),
        ];
    }

    /** @return list<Feature> */
    private static function coupons(): array
    {
        $everywhere = [Feature::WEB, Feature::APP, Feature::SELLERS];

        return [
            new Feature(key: 'coupon_limits', group: 'coupons', reach: $everywhere, switch: FeatureSwitch::policy(CouponSwitches::LIMITS, 'GCC_COUPON_LIMITS'), needs: [
                Need::database(CouponRedemption::TABLE, 'coupons.total_uses_limit', 'coupons.budget'),
            ], page: self::RULES_OF_THE_COUPONS, here: true, beware: 'the_coupons_will_be_used_again_beyond_their_number_and_their_budget', told: true),
            new Feature(key: 'coupons_for_chosen_items', group: 'coupons', reach: $everywhere, switch: FeatureSwitch::policy(CouponSwitches::CHOSEN_ITEMS, 'GCC_COUPON_ELIGIBLE_ITEMS'), needs: [
                Need::database('coupons.eligible_items'),
            ], page: self::RULES_OF_THE_COUPONS, here: true, beware: 'a_coupon_made_for_chosen_products_will_count_for_the_whole_basket', told: true),
            new Feature(key: 'campaign_coupons', group: 'coupons', reach: $everywhere, switch: FeatureSwitch::policy(CouponSwitches::OF_CAMPAIGNS, 'GCC_CAMPAIGN_COUPONS'), needs: [
                Need::database(CampaignCoupons::TABLE, 'experience_campaigns'),
            ], page: self::RULES_OF_THE_COUPONS, here: true, beware: 'the_coupons_of_campaigns_will_work_at_any_time_so_stop_those_coupons_first', told: true),
            new Feature(key: 'percentage_coupons_on_small_baskets', group: 'coupons', reach: $everywhere, switch: FeatureSwitch::policy(MoneyRules::COUPONS_ARE_JUDGED_BY_THEIR_DISCOUNT, 'STORE_MONEY_RULES'), page: ['admin.settings.policies.group', ['group' => 'money']]),
            new Feature(key: 'coupons_on_wholesale_goods', group: 'coupons', reach: [Feature::WEB, Feature::APP], switch: FeatureSwitch::setting(WholesaleSettings::COUPONS), after: 'wholesale_prices', here: true),
            new Feature(key: 'shared_discounts', group: 'coupons', reach: [Feature::PANEL], switch: FeatureSwitch::server('gcc.discounts.shares.enabled', 'GCC_DISCOUNT_SHARES'), needs: [
                Need::database('order_discount_shares', 'discount_agreements'),
            ]),
        ];
    }

    /** @return list<Feature> */
    private static function sellers(): array
    {
        return [
            new Feature(key: 'outside_sellers', group: 'sellers', reach: [Feature::WEB, Feature::APP, Feature::SELLERS, Feature::PANEL], switch: FeatureSwitch::asked(static fn (): array => FeatureSwitch::saidInThePanel(!OutsideSellers::areOff())), page: ['admin.business-settings.web-config.index'], beware: 'their_shops_and_products_disappear_and_they_cannot_sign_in_their_orders_and_money_stay_with_you', told: true),
            new Feature(key: 'sellers_finish_their_work', group: 'sellers', reach: [Feature::WEB, Feature::SELLERS], switch: FeatureSwitch::shipped(ShippedFeatures::SELLERS_FINISH_THEIR_WORK), here: true),
            new Feature(key: 'seller_registration', group: 'sellers', reach: [Feature::WEB, Feature::SELLERS], switch: FeatureSwitch::setting('seller_registration'), page: self::SELLER_SETTINGS, after: 'outside_sellers', here: true, toldToSellers: true),
            new Feature(key: 'seller_till', group: 'sellers', reach: [Feature::WEB, Feature::SELLERS], switch: FeatureSwitch::setting('seller_pos'), page: self::SELLER_SETTINGS, after: 'outside_sellers', toldToSellers: true),
            new Feature(key: 'seller_answers_reviews', group: 'sellers', reach: [Feature::WEB, Feature::SELLERS], switch: FeatureSwitch::setting('vendor_review_reply_status'), page: self::SELLER_SETTINGS, after: 'outside_sellers', toldToSellers: true),
            new Feature(key: 'seller_changes_orders', group: 'sellers', reach: [Feature::WEB, Feature::SELLERS], switch: FeatureSwitch::setting('vendor_can_edit_order'), page: self::SELLER_SETTINGS, after: 'outside_sellers', toldToSellers: true),
            new Feature(key: 'sellers_have_their_own_coupons', group: 'sellers', reach: [Feature::WEB, Feature::SELLERS], switch: FeatureSwitch::server('gcc.seller.sees_only_its_own_coupons', 'GCC_SELLER_OWN_COUPONS_ONLY'), after: 'outside_sellers', first: 'the_new_release_of_the_sellers_app_has_to_be_in_the_stores_first_an_older_one_shows_no_coupon_of_the_shop'),
            new Feature(key: 'sellers_have_wholesale_prices', group: 'sellers', reach: [Feature::SELLERS], switch: FeatureSwitch::setting(WholesaleSettings::BY_SELLERS), after: 'wholesale_prices', here: true, toldToSellers: true),
            new Feature(key: 'product_cards', group: 'sellers', reach: [Feature::WEB, Feature::APP, Feature::SELLERS, Feature::PANEL], switch: FeatureSwitch::setting(ProductCards::SETTING), needs: [
                Need::database('product_cards', 'product_card_offers', 'product_card_requests'),
            ], page: ['admin.product-cards.index'], after: 'outside_sellers', here: true, told: true),
            new Feature(key: 'commission_comes_back', group: 'sellers', reach: [Feature::PANEL], switch: FeatureSwitch::server('gcc.refunds.the_shop_gets_the_commission_back', 'GCC_REFUND_GIVES_THE_COMMISSION_BACK'), needs: [
                Need::database('refund_transactions.commission_given_back'),
            ], after: 'outside_sellers'),
        ];
    }

    /** @return list<Feature> */
    private static function people(): array
    {
        $asks = static fn (string ...$settings): FeatureSwitch => FeatureSwitch::asked(static fn (): array => array_filter(array_map(app(ProfileSettings::class)->get(...), $settings)) !== []
            ? [true, FeatureSwitch::ON_IN_THE_PANEL]
            : [false, FeatureSwitch::OFF_IN_THE_PANEL]);

        return [
            new Feature(key: 'profiles', group: 'people', reach: [Feature::WEB, Feature::APP], switch: $asks('system.on'), needs: [Need::database('public_profiles', 'profile_setting_sheets')], page: self::PROFILE_SETTINGS),
            new Feature(key: 'profile_shops', group: 'people', reach: [Feature::WEB, Feature::APP], switch: $asks('system.storefronts'), page: self::PROFILE_SETTINGS, after: 'profiles'),
            new Feature(key: 'profile_door', group: 'people', reach: [Feature::WEB], switch: $asks('door.on'), page: self::PROFILE_SETTINGS, after: 'profiles'),
            new Feature(key: 'profile_networks', group: 'people', reach: [Feature::WEB, Feature::APP, Feature::SELLERS], switch: $asks('networks.on'), needs: [Need::database('public_profiles.networks')], page: self::PROFILE_SETTINGS, after: 'profiles'),
            new Feature(key: 'profile_following', group: 'people', reach: [Feature::WEB, Feature::APP], switch: $asks('following.on'), needs: [Need::database('profile_followers')], page: self::PROFILE_SETTINGS, after: 'profiles'),
            new Feature(key: 'profile_beside', group: 'people', reach: [Feature::WEB, Feature::APP, Feature::SELLERS], switch: $asks('beside.on'), needs: [Need::database('profile_collection_products.media')], page: self::PROFILE_SETTINGS, after: 'profiles'),
            new Feature(key: 'profile_links', group: 'people', reach: [Feature::WEB, Feature::APP], switch: $asks('links.on'), page: self::PROFILE_SETTINGS, after: 'profiles'),
            new Feature(key: 'profile_compare', group: 'people', reach: [Feature::PANEL], switch: $asks('compare.on'), page: self::PROFILE_SETTINGS, after: 'profile_links'),
            new Feature(key: 'profile_trending', group: 'people', reach: [Feature::WEB, Feature::APP], switch: $asks('trending.on'), page: self::PROFILE_SETTINGS, after: 'profile_links'),
            new Feature(key: 'profile_letters', group: 'people', reach: [Feature::SELLERS], switch: $asks('letters.accepted', 'letters.stopped', 'letters.approved', 'letters.refused', 'letters.figures', 'letters.paid'), needs: [Need::database('profile_letters')], page: self::PROFILE_SETTINGS, after: 'profiles'),
            new Feature(key: 'profile_search', group: 'people', reach: [Feature::WEB, Feature::PANEL], switch: $asks('search.on'), page: self::PROFILE_SETTINGS, after: 'profiles'),
            new Feature(key: 'profile_apply', group: 'people', reach: [Feature::WEB, Feature::PANEL], switch: $asks('door.apply', 'door.on'), page: self::PROFILE_SETTINGS, after: 'profiles'),
            new Feature(key: 'profile_open_app', group: 'people', reach: [Feature::APP, Feature::PANEL], switch: $asks('open_app.on'), page: self::PROFILE_SETTINGS, after: 'profiles'),
            new Feature(key: 'profile_quiet', group: 'people', reach: [Feature::PANEL], switch: $asks('quiet.on'), page: self::PROFILE_SETTINGS, after: 'profiles'),
            new Feature(key: 'profile_steps', group: 'people', reach: [Feature::WEB, Feature::APP, Feature::PANEL], switch: $asks('steps.on'), page: self::PROFILE_SETTINGS, after: 'profiles'),
            new Feature(key: 'profile_settings_file', group: 'people', reach: [Feature::PANEL], switch: $asks('carry.on'), needs: [Need::database('profile_setting_files')], page: self::PROFILE_SETTINGS, after: 'profiles'),
            new Feature(key: 'profile_advice', group: 'people', reach: [Feature::WEB, Feature::SELLERS, Feature::PANEL], switch: $asks('advice.on'), page: self::PROFILE_SETTINGS, after: 'profiles'),
            new Feature(key: 'profile_commission', group: 'people', reach: [Feature::PANEL], switch: FeatureSwitch::asked(static fn (): array => match (app(CommissionStage::class)->now()) {
                CommissionStage::OFF => [false, FeatureSwitch::NEVER_SWITCHED_ON],
                CommissionStage::TRIAL => [true, 'it_runs_on_trial_and_nobody_is_paid'],
                default => [true, FeatureSwitch::ON_IN_THE_PANEL],
            }), needs: [Need::database('profile_commission_lines', 'profile_commission_rules')], page: ['admin.creator-commissions.index'], after: 'profile_links'),
        ];
    }

    /** @return list<Feature> */
    private static function countries(): array
    {
        return [
            new Feature(key: 'several_countries', group: 'countries', reach: [Feature::WEB, Feature::APP, Feature::SELLERS, Feature::PANEL], switch: FeatureSwitch::asked(static fn (): array => match (true) {
                app(MultiCountryMode::class)->isSetByTheServer() => [true, FeatureSwitch::ON_ON_THE_SERVER],
                app(MultiCountryMode::class)->isOn() => [true, FeatureSwitch::ON_IN_THE_PANEL],
                default => [false, FeatureSwitch::NEVER_SWITCHED_ON],
            }, variable: 'GCC_STOREFRONTS_ENABLED'), page: ['admin.storefronts.index']),
        ];
    }

    /** @return list<Feature> */
    private static function papers(): array
    {
        return [
            new Feature(key: 'invoice_numbers', group: 'papers', reach: [Feature::WEB, Feature::APP, Feature::PANEL], switch: FeatureSwitch::server('gcc.invoice.series.enabled', 'GCC_INVOICE_SERIES_ENABLED'), needs: [
                Need::database('legal_entity_invoice_numbers'),
            ], page: ['admin.business-settings.invoice-settings.index']),
            new Feature(key: 'credit_notes', group: 'papers', reach: [Feature::PANEL], switch: FeatureSwitch::server('gcc.invoice.credit_notes.enabled', 'GCC_CREDIT_NOTES_ENABLED'), needs: [
                Need::database(CreditNotes::TABLE),
            ], page: ['admin.business-settings.invoice-settings.index']),
            new Feature(key: 'operational_costs', group: 'papers', reach: [Feature::PANEL], switch: FeatureSwitch::server('operational_costs.enabled', 'OPERATIONAL_COSTS_ENABLED'), needs: [
                Need::database('operational_cost_contracts', 'operational_cost_entries'),
            ], page: ['admin.operational-costs.index']),
            new Feature(key: 'visits_are_counted', group: 'papers', reach: [Feature::WEB, Feature::APP, Feature::PANEL], switch: FeatureSwitch::asked(static fn (): array => app(Policy::class)->isSet('analytics_enabled')
                ? FeatureSwitch::saidInThePanel(app(AnalyticsPolicy::class)->enabled())
                : FeatureSwitch::saidOnTheServer(app(AnalyticsPolicy::class)->enabled()), variable: 'ANALYTICS_ENABLED'), needs: [
                Need::database('analytics_events'),
            ], page: ['admin.settings.policies.group', ['group' => 'analytics']]),
            new Feature(key: 'long_sheets', group: 'papers', reach: [Feature::PANEL, Feature::SELLERS], switch: FeatureSwitch::setting(LongSheets::SETTING), needs: [
                Need::database('long_sheets'),
            ], page: ['admin.long-sheets.index'], here: true),
        ];
    }

    /** @return list<Feature> */
    private static function connections(): array
    {
        $firstOnTheServer = static fn (string $config, bool $isOnInThePanel): array => config($config) ? FeatureSwitch::saidInThePanel($isOnInThePanel) : [false, FeatureSwitch::OFF_ON_THE_SERVER];

        return [
            new Feature(key: 'shipping_companies', group: 'connections', reach: [Feature::PANEL], switch: FeatureSwitch::asked(
                static fn (): array => $firstOnTheServer('fulfillment.enabled', self::hasACarrier(isOn: true)),
                variable: 'FULFILLMENT_INTEGRATIONS_ENABLED',
            ), needs: [
                Need::database('integration_settings'),
                Need::given(static fn (): bool => self::hasACarrier(), 'needs_a_key_of_the_shipping_company'),
            ], page: ['admin.fulfillment-providers.index']),
            new Feature(key: 'who_ships_for_whom', group: 'connections', reach: [Feature::WEB, Feature::APP, Feature::PANEL], switch: FeatureSwitch::setting(OwnersRules::SWITCH), needs: [
                Need::database('who_ships_versions', 'who_ships_decisions'),
            ], after: 'shipping_companies', here: true, first: 'write_your_rules_and_try_some_orders_first'),
            new Feature(key: 'carrier_places', group: 'connections', reach: [Feature::PANEL], switch: FeatureSwitch::setting(CarrierPlacesSwitch::SETTING), needs: [
                Need::database('carrier_place_scopes'),
            ], page: ['admin.fulfillment-providers.places.index'], here: true),
            new Feature(key: 'shipping_rights_apart', group: 'connections', reach: [Feature::PANEL], switch: FeatureSwitch::setting(LogisticsRights::SETTING), page: ['admin.fulfillment-providers.index'], here: true),
            new Feature(key: 'sellers_see_their_parcels', group: 'connections', reach: [Feature::PANEL, Feature::SELLERS], switch: FeatureSwitch::setting(SellerParcels::SETTING), page: ['admin.fulfillment-providers.index'], here: true),
            new Feature(key: 'directory_of_places', group: 'connections', reach: [Feature::PANEL], switch: FeatureSwitch::setting(GeographySwitch::SETTING), needs: [
                Need::database('geo_places', 'geo_works'),
            ], page: ['admin.geography.import.index'], here: true),
            new Feature(key: 'newer_places_each_month', group: 'connections', reach: [Feature::PANEL], switch: FeatureSwitch::setting((string) config('geography.refresh_setting')), page: ['admin.geography.import.index'], after: 'directory_of_places', here: true),
            new Feature(key: 'delivery_syria', group: 'connections', reach: [Feature::PANEL], switch: FeatureSwitch::statusIn('delivery_syria'), needs: [
                Need::given(static fn (): bool => app(DeliverySyriaConfigService::class)->secretToken() !== '', 'needs_a_key_of_the_shipping_company'),
            ], page: ['admin.third-party.delivery-syria']),
            new Feature(key: 'sales_channels', group: 'connections', reach: [Feature::PANEL], switch: FeatureSwitch::server('sales_channels.enabled', 'SALES_CHANNELS_ENABLED'), needs: [
                Need::database('sales_channel_accounts'),
                Need::given(static fn (): bool => SalesChannelAccount::query()->whereNotIn('channel', OdooConnections::CHANNELS)->exists(), 'needs_an_account_at_the_other_shop'),
            ], page: ['admin.sales-channels.index']),
            new Feature(key: 'odoo', group: 'connections', reach: [Feature::PANEL], switch: FeatureSwitch::server('odoo.enabled', 'ODOO_ENABLED'), needs: [
                Need::database('odoo_account_mappings', 'odoo_posting_queue', 'sales_channel_accounts'),
                Need::given(static fn (): bool => app(OdooConnections::class)->all()->isNotEmpty(), 'needs_an_account_at_the_accounting_program'),
            ], page: ['admin.accounting.odoo.index']),
            new Feature(key: 'push_messages', group: 'connections', reach: [Feature::APP, Feature::SELLERS], switch: FeatureSwitch::none(), needs: [
                Need::given(static fn (): bool => filled(getWebConfig(name: 'push_notification_key')), 'needs_the_key_of_the_messages_on_the_phone'),
            ], page: ['admin.third-party.firebase-configuration.setup']),
            new Feature(key: 'letters', group: 'connections', reach: [Feature::WEB, Feature::APP, Feature::SELLERS, Feature::PANEL], switch: FeatureSwitch::asked(static fn (): array => FeatureSwitch::saidInThePanel(
                (int) (getWebConfig(name: 'mail_config')['status'] ?? 0) === 1 || (int) (getWebConfig(name: 'mail_config_sendgrid')['status'] ?? 0) === 1,
            )), page: ['admin.third-party.mail.index']),
            new Feature(key: 'text_messages', group: 'connections', reach: [Feature::WEB, Feature::APP, Feature::SELLERS], switch: FeatureSwitch::asked(static fn (): array => FeatureSwitch::saidInThePanel(self::sendsTexts())), page: ['admin.third-party.sms-module']),
            new Feature(key: 'whatsapp', group: 'connections', reach: [Feature::WEB, Feature::APP], switch: FeatureSwitch::none(), needs: [
                Need::given(static fn (): bool => app(WhatsAppSenders::class)->of([])[0]['why'] === null, 'needs_an_account_that_sends_on_whatsapp'),
            ], page: ['admin.zender.settings']),
            new Feature(key: 'maps', group: 'connections', reach: [Feature::WEB, Feature::APP], switch: FeatureSwitch::setting('map_api_status'), needs: [
                Need::given(static fn (): bool => filled(getWebConfig(name: 'map_api_key')), 'needs_a_key_of_the_maps'),
            ], page: ['admin.third-party.map-api']),
            new Feature(key: 'owners_app', group: 'connections', reach: [Feature::PANEL], switch: FeatureSwitch::server('gcc.platform_admin.enabled', 'GCC_PLATFORM_ADMIN_ENABLED'), needs: [
                Need::given(static fn (): bool => app(PlatformAdminSchema::class)->ready(), 'the_database_update_has_not_run'),
            ], page: ['admin.settings.phone-access.index']),
        ];
    }

    /** @return list<Feature> */
    private static function safety(): array
    {
        $everybody = [Feature::WEB, Feature::APP];

        return [
            new Feature(key: 'robots_kept_out', group: 'safety', reach: [Feature::WEB, Feature::SELLERS, Feature::PANEL], switch: FeatureSwitch::statusIn('recaptcha'), needs: [
                Need::given(static fn (): bool => filled(getWebConfig(name: 'recaptcha')['site_key'] ?? null) && filled(getWebConfig(name: 'recaptcha')['secret_key'] ?? null), 'needs_the_key_of_the_robot_check'),
            ], page: ['admin.settings.authentication.index']),
            new Feature(key: 'second_step_for_the_team', group: 'safety', reach: [Feature::PANEL], switch: FeatureSwitch::server('gcc.staff.second_factor.enabled', 'GCC_ADMIN_SECOND_FACTOR'), first: 'every_main_administrator_needs_a_code_on_the_phone_first_or_they_cannot_sign_in'),
            new Feature(key: 'password_again', group: 'safety', reach: [Feature::PANEL], switch: FeatureSwitch::server('gcc.staff.step_up.enabled', 'GCC_ADMIN_STEP_UP'), first: 'everybody_of_the_team_should_know_their_password_and_hear_about_it_first'),
            new Feature(key: 'keys_are_locked', group: 'safety', reach: [Feature::PANEL], switch: FeatureSwitch::asked(static fn (): array => match (true) {
                (bool) config(StoredCredentials::SWITCH) => [true, FeatureSwitch::ON_ON_THE_SERVER],
                app(StoredCredentials::class)->isWanted() => [true, 'a_technician_switched_it_on'],
                default => [false, FeatureSwitch::OFF_ON_THE_SERVER],
            }, variable: 'GCC_ADMIN_CREDENTIALS_ENCRYPTED'), first: 'a_backup_and_a_key_of_the_shop_that_is_its_own_come_first_and_then_the_stored_keys_are_locked'),
            new Feature(key: 'proof_at_registration', group: 'safety', reach: $everybody, switch: FeatureSwitch::server('gcc.identity.registration_proof.required', 'GCC_REGISTRATION_PROOF_REQUIRED'), first: 'the_new_release_of_the_customers_app_has_to_be_in_the_stores_first_an_older_one_cannot_register_anybody'),
            new Feature(key: 'social_sign_in_is_checked', group: 'safety', reach: $everybody, switch: FeatureSwitch::server('gcc.identity.oauth_callback_state.checked', 'GCC_OAUTH_CALLBACK_STATE_CHECKED'), first: 'try_the_sign_in_with_google_facebook_and_apple_on_real_phones_first'),
            new Feature(key: 'guest_numbers', group: 'safety', reach: $everybody, switch: FeatureSwitch::asked(static fn (): array => match (true) {
                (bool) config('gcc.identity.guest_id.unguessable') => [true, FeatureSwitch::ON_ON_THE_SERVER],
                app(GuestIdentifier::class)->isUnguessable() => [true, FeatureSwitch::SHIPS_ON],
                default => [false, FeatureSwitch::OFF_ON_THE_SERVER],
            }, variable: 'GCC_UNGUESSABLE_GUEST_ID'), first: 'reports_and_exports_that_expect_small_numbers_of_guests_should_be_looked_at_first'),
            new Feature(key: 'codes_expire', group: 'safety', reach: $everybody, switch: FeatureSwitch::server('gcc.identity.one_time_code_lifetime.enabled', 'GCC_ONE_TIME_CODE_LIFETIME'), first: 'choose_how_many_minutes_a_code_lives_first_codes_already_sent_stop_working'),
            new Feature(key: 'payments_are_asked_again', group: 'safety', reach: [Feature::PANEL], switch: FeatureSwitch::server('gcc.payments.recovery_sweep.enabled', 'GCC_PAYMENT_RECOVERY_SWEEP'), first: 'a_technician_has_to_plan_when_it_runs_as_well_switching_it_on_alone_does_nothing'),
        ];
    }

    /** Whether a company for instalments confirmed in writing that it takes payments in some country. */
    private static function hasAContractForInstalments(): bool
    {
        $companies = app(BnplMode::class)->gateways();

        return collect(app(GatewayCapabilityRegistry::class)->entries())->contains(static fn (array $cell): bool => $cell['refusal'] === null && in_array($cell['gateway'], $companies, true));
    }

    /** Whether a shipping company was given its key; with `isOn`, whether one of those is switched on too. */
    private static function hasACarrier(bool $isOn = false): bool
    {
        return DB::table('integration_settings')->whereIn('provider', array_keys((array) config('fulfillment.providers')))
            ->whereNotNull('credentials')->when($isOn, static fn ($rows) => $rows->where('enabled', 1))->exists();
    }

    private static function sendsTexts(): bool
    {
        return Setting::query()->where('settings_type', 'sms_config')->where('is_active', 1)->exists() || (bool) rescue(static fn (): bool => ZenderSetting::query()->where('enabled', 1)->exists(), false, report: false);
    }
}
