<?php

namespace Tests\Support;

/**
 * The routes of daily management (F-036) and of theme drafts (F-037), DECLARED: what the owner asked for in sections 14 and 15 of the directive of
 * 2026-12-25 and in decision 4 of 2026-12-26 (F-048), one line to a route and in the order of the route file, each with the capability it is behind.
 *
 * The guards of the platform admin API compare their lists with the route table whole, and they read these lists instead of six copies of them. A route
 * that is added to the file and not to one of these fails them, and a write is held to what every act of daily operations is held to -- a capability of
 * its own that no grant holds by default, `platform_admin_level:2`, a second factor proved minutes ago -- and to its hourly limit besides.
 */
final class DailyManagementRoutes
{
    /** The one that is not of the class: it only reads, and it says what a market lacks and never what to do about it. */
    public const READINESS = ['platform_admin.market_readiness.view' => 'market_readiness'];

    /** @var array<string, string> what only reads, to the capability it is behind */
    public const READS = [
        'platform_admin.own_products.view' => 'own_products',
        'platform_admin.own_products.one' => 'own_products',
        'platform_admin.order_steps.view' => 'order_steps',
        'platform_admin.banners.view' => 'banners',
        'platform_admin.coupon_drafts.view' => 'coupon_drafts',
        'platform_admin.campaign_drafts.view' => 'campaign_drafts',
        ...self::SETTLING_READS,
        ...self::FIGURE_READS,
        ...self::THEME_READS,
    ];

    /** @var array<string, string> what is read before an order is settled or a customer answered; the file of each stands in `settling` */
    public const SETTLING_READS = [
        'platform_admin.order_delivery.view' => 'order_delivery',
        'platform_admin.order_cancellation.view' => 'order_cancellation',
        'platform_admin.order_rider.view' => 'rider_appointment',
        'platform_admin.offline_payment.view' => 'offline_payments',
        'platform_admin.customer_answers.view' => 'customer_answers',
    ];

    /** @var array<string, string> what the figures, the offers, the coupons and the sets of F-048 are read from */
    public const FIGURE_READS = [
        'platform_admin.own_products.figures' => 'product_figures',
        'platform_admin.offers.view' => 'offers',
        'platform_admin.offers.one' => 'offers',
        'platform_admin.coupons.view' => 'coupons',
        'platform_admin.product_sets.view' => 'product_sets',
        'platform_admin.product_sets.one' => 'product_sets',
    ];

    /** @var array<string, string> what a theme answers */
    public const THEME_READS = [
        'platform_admin.themes.view' => 'themes',
        'platform_admin.theme_versions.view' => 'themes',
        'platform_admin.theme_draft.view' => 'themes',
        'platform_admin.theme_section.view' => 'themes',
        'platform_admin.theme_look.view' => 'themes',
        'platform_admin.theme_pictures.view' => 'themes',
        'platform_admin.theme_preview.view' => 'themes',
        'platform_admin.theme_starts.view' => 'themes',
        'platform_admin.theme_parts.view' => 'themes',
        'platform_admin.theme_publication.view' => 'themes',
    ];

    /** @var array<string, string> what changes something, in the order of the route file */
    public const ACTS = [
        'platform_admin.own_products.draft' => 'product_drafts',
        'platform_admin.own_products.words' => 'product_words',
        'platform_admin.own_products.picture' => 'product_pictures',
        'platform_admin.own_products.visibility' => 'product_visibility',
        'platform_admin.order_steps.move' => 'order_steps',
        'platform_admin.support_issues.status' => 'support_status',
        'platform_admin.banners.draft' => 'banner_drafts',
        'platform_admin.banners.words' => 'banner_words',
        'platform_admin.banners.picture' => 'banner_pictures',
        'platform_admin.banners.visibility' => 'banner_visibility',
        'platform_admin.coupon_drafts.write' => 'coupon_drafts',
        'platform_admin.campaign_drafts.write' => 'campaign_drafts',
        'platform_admin.theme_draft.start' => 'theme_drafts',
        'platform_admin.theme_draft.step' => 'theme_drafts',
        'platform_admin.theme_starts.begin' => 'theme_starts',
        'platform_admin.theme_parts.add' => 'theme_additions',
        'platform_admin.theme_section.words' => 'theme_words',
        'platform_admin.theme_pictures.keep' => 'theme_words',
        'platform_admin.theme_draft.order' => 'theme_arrangement',
        'platform_admin.theme_section.visibility' => 'theme_arrangement',
        'platform_admin.theme_look.write' => 'theme_look',
        'platform_admin.own_products.details' => 'product_details',
        'platform_admin.own_products.price' => 'product_prices',
        'platform_admin.own_products.stock' => 'product_stock',
        'platform_admin.offers.draft' => 'offer_drafts',
        'platform_admin.offers.change' => 'offer_changes',
        'platform_admin.offers.products' => 'offer_products',
        'platform_admin.offers.switch' => 'offer_switch',
        'platform_admin.coupons.change' => 'coupon_changes',
        'platform_admin.coupons.switch' => 'coupon_switch',
        'platform_admin.product_sets.draft' => 'product_set_drafts',
        'platform_admin.product_sets.change' => 'product_set_changes',
        'platform_admin.product_sets.switch' => 'product_set_switch',
        'platform_admin.theme_versions.keep' => 'theme_versions',
        'platform_admin.theme_publication.publish' => 'theme_publication',
        'platform_admin.theme_versions.restore' => 'theme_restoration',
        'platform_admin.order_delivery.record' => 'order_delivery',
        'platform_admin.order_cancellation.record' => 'order_cancellation',
        'platform_admin.order_rider.appoint' => 'rider_appointment',
        'platform_admin.offline_payment.confirm' => 'offline_payments',
        'platform_admin.customer_answers.write' => 'customer_answers',
    ];

    /** The acts that weigh most: a second factor proved more recently still, and the figure or the version the person saw. */
    public const WEIGHTY = [
        'platform_admin.own_products.price',
        'platform_admin.own_products.stock',
        'platform_admin.theme_publication.publish',
        'platform_admin.theme_versions.restore',
        'platform_admin.order_delivery.record',
        'platform_admin.order_cancellation.record',
        'platform_admin.offline_payment.confirm',
        ...ExpenseRoutesOfThePhone::WEIGHTY,
    ];

    /** The step-up a route carries, by how much its act weighs. */
    public static function stepUpOf(string $route): string
    {
        return in_array($route, self::WEIGHTY, true) ? 'platform_admin_step_up:weighty' : 'platform_admin_step_up';
    }

    /** The reads that are of ONE market, named in the request. The others are of a row, whose market is its own, or of every market of the grant. */
    public const OF_ONE_MARKET = [
        'platform_admin.market_readiness.view',
        'platform_admin.own_products.view',
        'platform_admin.banners.view',
        'platform_admin.coupon_drafts.view',
        'platform_admin.campaign_drafts.view',
        'platform_admin.theme_versions.view',
        'platform_admin.theme_draft.view',
        'platform_admin.theme_section.view',
        'platform_admin.theme_look.view',
        'platform_admin.theme_pictures.view',
        'platform_admin.theme_preview.view',
        'platform_admin.theme_starts.view',
        'platform_admin.theme_parts.view',
        'platform_admin.theme_publication.view',
        'platform_admin.offers.view',
        'platform_admin.offers.one',
        'platform_admin.coupons.view',
        'platform_admin.product_sets.view',
        'platform_admin.product_sets.one',
    ];

    /** What the acts change, so that "a refused request wrote nothing" covers it. */
    public const TABLES = [
        'products', 'translations', 'product_seos', 'orders', 'order_details', 'order_status_histories', 'banners', 'coupons', 'experience_campaigns',
        'storefront_entity_visibility', 'flash_deals', 'flash_deal_products', 'product_collections', 'product_price_changes', 'stock_movements', 'inventory_reservations', 'themes', 'theme_versions', 'theme_sections', 'theme_blocks', 'theme_assets',
    ];

    private function __construct()
    {
    }
}
