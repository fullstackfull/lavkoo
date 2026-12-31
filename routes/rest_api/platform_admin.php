<?php

use App\Http\Controllers\RestAPI\PlatformAdmin\v1\AlertAcknowledgementController;
use App\Http\Controllers\RestAPI\PlatformAdmin\v1\AlertController;
use App\Http\Controllers\RestAPI\PlatformAdmin\v1\AlertEntityController;
use App\Http\Controllers\RestAPI\PlatformAdmin\v1\AuditLogController;
use App\Http\Controllers\RestAPI\PlatformAdmin\v1\AuthController;
use App\Http\Controllers\RestAPI\PlatformAdmin\v1\CampaignDraftController;
use App\Http\Controllers\RestAPI\PlatformAdmin\v1\ConfigurationController;
use App\Http\Controllers\RestAPI\PlatformAdmin\v1\CouponController;
use App\Http\Controllers\RestAPI\PlatformAdmin\v1\CouponDraftController;
use App\Http\Controllers\RestAPI\PlatformAdmin\v1\DeviceController;
use App\Http\Controllers\RestAPI\PlatformAdmin\v1\ExportController;
use App\Http\Controllers\RestAPI\PlatformAdmin\v1\FiguresController;
use App\Http\Controllers\RestAPI\PlatformAdmin\v1\HealthController;
use App\Http\Controllers\RestAPI\PlatformAdmin\v1\InventoryController;
use App\Http\Controllers\RestAPI\PlatformAdmin\v1\LogisticsController;
use App\Http\Controllers\RestAPI\PlatformAdmin\v1\MarketBannerController;
use App\Http\Controllers\RestAPI\PlatformAdmin\v1\MarketController;
use App\Http\Controllers\RestAPI\PlatformAdmin\v1\MarketNoteController;
use App\Http\Controllers\RestAPI\PlatformAdmin\v1\MarketReadinessController;
use App\Http\Controllers\RestAPI\PlatformAdmin\v1\MarketSettingController;
use App\Http\Controllers\RestAPI\PlatformAdmin\v1\MeController;
use App\Http\Controllers\RestAPI\PlatformAdmin\v1\OfferController;
use App\Http\Controllers\RestAPI\PlatformAdmin\v1\OrderController;
use App\Http\Controllers\RestAPI\PlatformAdmin\v1\OrderEndingController;
use App\Http\Controllers\RestAPI\PlatformAdmin\v1\OrderRiderController;
use App\Http\Controllers\RestAPI\PlatformAdmin\v1\OfflinePaymentController;
use App\Http\Controllers\RestAPI\PlatformAdmin\v1\CustomerAnswerController;
use App\Http\Controllers\RestAPI\PlatformAdmin\v1\OrderStepController;
use App\Http\Controllers\RestAPI\PlatformAdmin\v1\OverviewController;
use App\Http\Controllers\RestAPI\PlatformAdmin\v1\OwnProductController;
use App\Http\Controllers\RestAPI\PlatformAdmin\v1\OwnProductFiguresController;
use App\Http\Controllers\RestAPI\PlatformAdmin\v1\ProductController;
use App\Http\Controllers\RestAPI\PlatformAdmin\v1\ProductSetController;
use App\Http\Controllers\RestAPI\PlatformAdmin\v1\ReportController;
use App\Http\Controllers\RestAPI\PlatformAdmin\v1\ReturnController;
use App\Http\Controllers\RestAPI\PlatformAdmin\v1\SellerTaskApprovalController;
use App\Http\Controllers\RestAPI\PlatformAdmin\v1\SessionController;
use App\Http\Controllers\RestAPI\PlatformAdmin\v1\StockReviewController;
use App\Http\Controllers\RestAPI\PlatformAdmin\v1\SupportIssueController;
use App\Http\Controllers\RestAPI\PlatformAdmin\v1\ThemeController;
use App\Http\Controllers\RestAPI\PlatformAdmin\v1\ThemeDraftController;
use App\Http\Controllers\RestAPI\PlatformAdmin\v1\ThemePublicationController;
use App\Http\Controllers\RestAPI\PlatformAdmin\v1\VendorController;
use Illuminate\Support\Facades\Route;

/*
| Platform admin API for the platform owner (GCC-20): level 1 monitors the markets, level 2 does the daily operations and the daily management in them, and
| level 3 is not authorised and is not here.
|
| Mapped under the `api` prefix by RouteServiceProvider, so the URLs are /api/platform-admin/v1/...
|
| Deliberately NOT in the `api` middleware group: that group records a telemetry row and a response shape for every request, sets a visitor
| cookie and runs the analytics, and the answers here are private. Nothing of the storefront applies either: no storefront is resolved from a
| header or a path, a market is always a validated `market` parameter. The `platform_admin` middleware answers 404 while the API is switched
| off and 503 until its tables exist; `platform_admin_auth` accepts only a token of this API. The only routes without it are the two steps of the sign-in.
|
| Every route but the sign-in, the sign-out and `me` carries `platform_admin_can:<capability>`: the part of the API a grant must include to reach it.
|
| Every route is named `platform_admin.<action>`, and the action is what the audit trail records. The routes of level 1 change no business data:
| the ones among them that are not reads are the sign-in (two steps), the step-up, the sign-out, the ending of sessions (one, or all but the one
| in use) and the registering and forgetting of a device of this session. What level 2 writes is said over its own routes, at the end.
|
| The export and every act of level 2 also carry `platform_admin_step_up`: an export takes a market's rows OFF the platform and an act changes something in
| it, so the second factor is proved again within minutes of the request and not merely at some point in the last eight hours.
*/
Route::prefix('platform-admin/v1')->middleware('platform_admin')->name('platform_admin.')->group(function () {
    Route::post('auth/login', [AuthController::class, 'login'])->name('auth.login');
    Route::post('auth/mfa', [AuthController::class, 'mfa'])->name('auth.mfa');

    Route::middleware('platform_admin_auth')->group(function () {
        Route::post('auth/step-up', [AuthController::class, 'stepUp'])->name('auth.step_up');
        Route::post('auth/logout', [AuthController::class, 'logout'])->name('auth.logout');
        Route::get('me', MeController::class)->name('me.view');
        Route::get('sessions', [SessionController::class, 'index'])->middleware('platform_admin_can:sessions')->name('sessions.list');
        Route::delete('sessions', [SessionController::class, 'endOthers'])->middleware('platform_admin_can:sessions')->name('sessions.end_others');
        Route::delete('sessions/{id}', [SessionController::class, 'destroy'])->whereNumber('id')->middleware('platform_admin_can:sessions')->name('session.revoke');
        Route::get('markets', MarketController::class)->middleware(['platform_admin_can:markets', 'platform_admin_language'])->name('markets.view');
        Route::get('overview', OverviewController::class)->middleware(['platform_admin_can:overview', 'platform_admin_language'])->name('overview.view');
        Route::get('figures', FiguresController::class)->middleware(['platform_admin_can:overview', 'platform_admin_language'])->name('figures.view');
        Route::get('alerts', AlertController::class)->middleware(['platform_admin_can:alerts', 'platform_admin_language'])->name('alerts.view');
        Route::get('alerts/{id}', AlertEntityController::class)->middleware(['platform_admin_can:alerts', 'platform_admin_language'])->name('alerts.entities');
        Route::get('audit-logs', AuditLogController::class)->middleware(['platform_admin_can:audit', 'platform_admin_language'])->name('audit_logs.view');
        Route::get('health', HealthController::class)->middleware(['platform_admin_can:health', 'platform_admin_language'])->name('health.view');
        Route::get('devices', [DeviceController::class, 'index'])->middleware(['platform_admin_can:alerts', 'platform_admin_language'])->name('devices.list');
        Route::post('devices', [DeviceController::class, 'store'])->middleware('platform_admin_can:alerts')->name('devices.register');
        Route::delete('devices/{id}', [DeviceController::class, 'destroy'])->whereNumber('id')->middleware('platform_admin_can:alerts')->name('device.forget');
        Route::get('orders', OrderController::class)->middleware(['platform_admin_can:orders', 'platform_admin_language'])->name('orders.view');
        Route::get('returns', ReturnController::class)->middleware(['platform_admin_can:returns', 'platform_admin_language'])->name('returns.view');
        Route::get('products', ProductController::class)->middleware(['platform_admin_can:products', 'platform_admin_language'])->name('products.view');
        Route::get('inventory', InventoryController::class)->middleware(['platform_admin_can:inventory', 'platform_admin_language'])->name('inventory.view');
        Route::get('sellers', VendorController::class)->middleware(['platform_admin_can:sellers', 'platform_admin_language'])->name('sellers.view');
        Route::get('logistics', LogisticsController::class)->middleware(['platform_admin_can:logistics', 'platform_admin_language'])->name('logistics.view');
        Route::get('configuration', ConfigurationController::class)->middleware(['platform_admin_can:configuration', 'platform_admin_language'])->name('configuration.view');
        Route::get('market-readiness', MarketReadinessController::class)->middleware(['platform_admin_can:market_readiness', 'platform_admin_language'])->name('market_readiness.view');
        Route::get('reports', ReportController::class)->middleware(['platform_admin_can:reports', 'platform_admin_language'])->name('reports.view');
        Route::get('exports/orders', [ExportController::class, 'orders'])->middleware(['platform_admin_can:export', 'platform_admin_step_up'])->name('exports.orders');

        /*
        | Daily operations (GCC-20 LEVEL 2), authorised by the owner on 2026-12-20 and recorded, in his own words, in docs/gcc/DECISIONS.md.
        |
        | Every route here carries THREE things the reads above do not: a capability of its own, which no grant holds by default
        | (PlatformAdminGrant::CAPABILITIES_OF_DAILY_OPERATIONS); `platform_admin_level:2`, the class of act it belongs to; and, where it writes,
        | `platform_admin_step_up`, so the second factor was proved minutes ago and not merely at some point in the shift.
        |
        | THE ORDER IS THE CAPABILITY, THEN THE LEVEL, THEN THE FACTOR, and it is that way round on purpose. An operator who does not hold the key is
        | told which key they lack, which is the answer they can act on, and every walk of this API's capabilities keeps meaning what it meant. The
        | level then refuses the operator who DOES hold the key and is not of the class -- which is the case the owner's decision is about: a key added
        | to a monitoring grant does not make a monitor an operator. And the factor is asked for last, so nobody proves one for an act they may not make
        | at any freshness.
        |
        | None of them grants a permission, changes who may do what, moves money, publishes legal text or alters whether a market may sell. Those are
        | level 3, every one of its seven rows is unauthorised, and no route below reaches one.
        */
        Route::get('support-issues', [SupportIssueController::class, 'index'])->middleware(['platform_admin_can:support_assignment', 'platform_admin_level:2', 'platform_admin_language'])->name('support_issues.view');
        Route::post('support-issues/{id}/assignee', [SupportIssueController::class, 'assign'])->whereNumber('id')->middleware(['platform_admin_can:support_assignment', 'platform_admin_level:2', 'platform_admin_step_up'])->name('support_issues.assign');
        Route::get('stock-reviews', [StockReviewController::class, 'index'])->middleware(['platform_admin_can:stock_reviews', 'platform_admin_level:2', 'platform_admin_language'])->name('stock_reviews.view');
        Route::post('stock-reviews', [StockReviewController::class, 'ask'])->middleware(['platform_admin_can:stock_reviews', 'platform_admin_level:2', 'platform_admin_step_up'])->name('stock_reviews.ask');
        Route::post('alerts/{id}/acknowledgement', AlertAcknowledgementController::class)->middleware(['platform_admin_can:alert_acknowledgement', 'platform_admin_level:2', 'platform_admin_step_up'])->name('alerts.acknowledge');
        Route::get('market-notes', [MarketNoteController::class, 'index'])->middleware(['platform_admin_can:market_notes', 'platform_admin_level:2', 'platform_admin_language'])->name('market_notes.view');
        Route::post('market-notes', [MarketNoteController::class, 'write'])->middleware(['platform_admin_can:market_notes', 'platform_admin_level:2', 'platform_admin_step_up'])->name('market_notes.write');
        Route::get('market-settings', [MarketSettingController::class, 'index'])->middleware(['platform_admin_can:market_settings', 'platform_admin_level:2', 'platform_admin_language'])->name('market_settings.view');
        Route::post('market-settings', [MarketSettingController::class, 'write'])->middleware(['platform_admin_can:market_settings', 'platform_admin_level:2', 'platform_admin_step_up'])->name('market_settings.write');
        Route::get('seller-task-approvals', [SellerTaskApprovalController::class, 'index'])->middleware(['platform_admin_can:seller_task_approvals', 'platform_admin_level:2', 'platform_admin_language'])->name('seller_task_approvals.view');
        Route::post('seller-task-approvals', [SellerTaskApprovalController::class, 'decide'])->middleware(['platform_admin_can:seller_task_approvals', 'platform_admin_level:2', 'platform_admin_step_up'])->name('seller_task_approvals.decide');

        /*
        | Daily management (F-036) and theme drafts (F-037), still LEVEL 2, asked for by the owner on 2026-12-25 and recorded in docs/gcc/DECISIONS.md.
        |
        | They carry what the six acts carry, in the same order, and one thing more: every write is counted against the operator's hour
        | (`platform_admin_act_limit`). Each act has a capability of its own, and what the employee's own role does not hold in the panel is refused here
        | too. **None of the routes of this block publishes a theme, switches a coupon on, starts a campaign, sets a price or a stock, or settles an order.**
        */
        Route::get('own-products', [OwnProductController::class, 'index'])->middleware(['platform_admin_can:own_products', 'platform_admin_level:2', 'platform_admin_language'])->name('own_products.view');
        Route::get('own-products/{id}', [OwnProductController::class, 'show'])->whereNumber('id')->middleware(['platform_admin_can:own_products', 'platform_admin_level:2', 'platform_admin_language'])->name('own_products.one');
        Route::post('own-products', [OwnProductController::class, 'store'])->middleware(['platform_admin_can:product_drafts', 'platform_admin_level:2', 'platform_admin_step_up', 'platform_admin_act_limit'])->name('own_products.draft');
        Route::post('own-products/{id}/words', [OwnProductController::class, 'words'])->whereNumber('id')->middleware(['platform_admin_can:product_words', 'platform_admin_level:2', 'platform_admin_step_up', 'platform_admin_act_limit'])->name('own_products.words');
        Route::post('own-products/{id}/pictures', [OwnProductController::class, 'picture'])->whereNumber('id')->middleware(['platform_admin_can:product_pictures', 'platform_admin_level:2', 'platform_admin_step_up', 'platform_admin_act_limit'])->name('own_products.picture');
        Route::post('own-products/{id}/visibility', [OwnProductController::class, 'visibility'])->whereNumber('id')->middleware(['platform_admin_can:product_visibility', 'platform_admin_level:2', 'platform_admin_step_up', 'platform_admin_act_limit'])->name('own_products.visibility');
        Route::get('orders/{id}/step', [OrderStepController::class, 'show'])->whereNumber('id')->middleware(['platform_admin_can:order_steps', 'platform_admin_level:2', 'platform_admin_language'])->name('order_steps.view');
        Route::post('orders/{id}/step', [OrderStepController::class, 'move'])->whereNumber('id')->middleware(['platform_admin_can:order_steps', 'platform_admin_level:2', 'platform_admin_step_up', 'platform_admin_act_limit'])->name('order_steps.move');
        Route::post('support-issues/{id}/status', [SupportIssueController::class, 'setStatus'])->whereNumber('id')->middleware(['platform_admin_can:support_status', 'platform_admin_level:2', 'platform_admin_step_up', 'platform_admin_act_limit'])->name('support_issues.status');
        Route::get('banners', [MarketBannerController::class, 'index'])->middleware(['platform_admin_can:banners', 'platform_admin_level:2', 'platform_admin_language'])->name('banners.view');
        Route::post('banners', [MarketBannerController::class, 'store'])->middleware(['platform_admin_can:banner_drafts', 'platform_admin_level:2', 'platform_admin_step_up', 'platform_admin_act_limit'])->name('banners.draft');
        Route::post('banners/{id}/words', [MarketBannerController::class, 'words'])->whereNumber('id')->middleware(['platform_admin_can:banner_words', 'platform_admin_level:2', 'platform_admin_step_up', 'platform_admin_act_limit'])->name('banners.words');
        Route::post('banners/{id}/picture', [MarketBannerController::class, 'picture'])->whereNumber('id')->middleware(['platform_admin_can:banner_pictures', 'platform_admin_level:2', 'platform_admin_step_up', 'platform_admin_act_limit'])->name('banners.picture');
        Route::post('banners/{id}/visibility', [MarketBannerController::class, 'visibility'])->whereNumber('id')->middleware(['platform_admin_can:banner_visibility', 'platform_admin_level:2', 'platform_admin_step_up', 'platform_admin_act_limit'])->name('banners.visibility');
        Route::get('coupon-drafts', [CouponDraftController::class, 'index'])->middleware(['platform_admin_can:coupon_drafts', 'platform_admin_level:2', 'platform_admin_language'])->name('coupon_drafts.view');
        Route::post('coupon-drafts', [CouponDraftController::class, 'store'])->middleware(['platform_admin_can:coupon_drafts', 'platform_admin_level:2', 'platform_admin_step_up', 'platform_admin_act_limit'])->name('coupon_drafts.write');
        Route::get('campaign-drafts', [CampaignDraftController::class, 'index'])->middleware(['platform_admin_can:campaign_drafts', 'platform_admin_level:2', 'platform_admin_language'])->name('campaign_drafts.view');
        Route::post('campaign-drafts', [CampaignDraftController::class, 'store'])->middleware(['platform_admin_can:campaign_drafts', 'platform_admin_level:2', 'platform_admin_step_up', 'platform_admin_act_limit'])->name('campaign_drafts.write');
        Route::get('themes', [ThemeController::class, 'index'])->middleware(['platform_admin_can:themes', 'platform_admin_level:2', 'platform_admin_language'])->name('themes.view');
        Route::get('theme-versions', [ThemeController::class, 'versions'])->middleware(['platform_admin_can:themes', 'platform_admin_level:2', 'platform_admin_language'])->name('theme_versions.view');
        Route::get('theme-draft', [ThemeController::class, 'draft'])->middleware(['platform_admin_can:themes', 'platform_admin_level:2', 'platform_admin_language'])->name('theme_draft.view');
        Route::get('theme-sections/{id}', [ThemeController::class, 'section'])->whereNumber('id')->middleware(['platform_admin_can:themes', 'platform_admin_level:2', 'platform_admin_language'])->name('theme_section.view');
        Route::get('theme-look', [ThemeController::class, 'look'])->middleware(['platform_admin_can:themes', 'platform_admin_level:2', 'platform_admin_language'])->name('theme_look.view');
        Route::get('theme-pictures', [ThemeController::class, 'pictures'])->middleware(['platform_admin_can:themes', 'platform_admin_level:2', 'platform_admin_language'])->name('theme_pictures.view');
        Route::get('theme-preview', [ThemeController::class, 'preview'])->middleware(['platform_admin_can:themes', 'platform_admin_level:2', 'platform_admin_language'])->name('theme_preview.view');
        Route::get('theme-starts', [ThemeController::class, 'starts'])->middleware(['platform_admin_can:themes', 'platform_admin_level:2', 'platform_admin_language'])->name('theme_starts.view');
        Route::get('theme-parts', [ThemeController::class, 'parts'])->middleware(['platform_admin_can:themes', 'platform_admin_level:2', 'platform_admin_language'])->name('theme_parts.view');
        Route::post('theme-draft', [ThemeDraftController::class, 'store'])->middleware(['platform_admin_can:theme_drafts', 'platform_admin_level:2', 'platform_admin_step_up', 'platform_admin_act_limit'])->name('theme_draft.start');
        Route::post('theme-draft/step', [ThemeDraftController::class, 'step'])->middleware(['platform_admin_can:theme_drafts', 'platform_admin_level:2', 'platform_admin_step_up', 'platform_admin_act_limit'])->name('theme_draft.step');
        Route::post('theme-starts', [ThemeDraftController::class, 'begin'])->middleware(['platform_admin_can:theme_starts', 'platform_admin_level:2', 'platform_admin_step_up', 'platform_admin_act_limit'])->name('theme_starts.begin');
        Route::post('theme-parts', [ThemeDraftController::class, 'add'])->middleware(['platform_admin_can:theme_additions', 'platform_admin_level:2', 'platform_admin_step_up', 'platform_admin_act_limit'])->name('theme_parts.add');
        Route::post('theme-sections/{id}/words', [ThemeDraftController::class, 'words'])->whereNumber('id')->middleware(['platform_admin_can:theme_words', 'platform_admin_level:2', 'platform_admin_step_up', 'platform_admin_act_limit'])->name('theme_section.words');
        Route::post('theme-pictures', [ThemeDraftController::class, 'picture'])->middleware(['platform_admin_can:theme_words', 'platform_admin_level:2', 'platform_admin_step_up', 'platform_admin_act_limit'])->name('theme_pictures.keep');
        Route::post('theme-draft/order', [ThemeDraftController::class, 'arrange'])->middleware(['platform_admin_can:theme_arrangement', 'platform_admin_level:2', 'platform_admin_step_up', 'platform_admin_act_limit'])->name('theme_draft.order');
        Route::post('theme-sections/{id}/visibility', [ThemeDraftController::class, 'visibility'])->whereNumber('id')->middleware(['platform_admin_can:theme_arrangement', 'platform_admin_level:2', 'platform_admin_step_up', 'platform_admin_act_limit'])->name('theme_section.visibility');
        Route::post('theme-look', [ThemeDraftController::class, 'look'])->middleware(['platform_admin_can:theme_look', 'platform_admin_level:2', 'platform_admin_step_up', 'platform_admin_act_limit'])->name('theme_look.write');

        /*
        | What the owner opened on 2026-12-26 (F-048), still LEVEL 2: the figures of a product, the offers, the coupons and the sets of products, and what
        | makes a draft of a theme what customers see. Each act has a capability of its own that no grant holds unless it names it. The four that weigh most
        | -- a price, a stock, a publish and an earlier version -- ask for a second factor proved more recently still (`platform_admin_step_up:weighty`) and
        | for what the person saw, and their line of the audit holds what stood and what stands. Nothing here settles an order, gives money back, changes a
        | permission or a key, opens a market or writes to a customer.
        */
        Route::post('own-products/{id}/details', [OwnProductController::class, 'details'])->whereNumber('id')->middleware(['platform_admin_can:product_details', 'platform_admin_level:2', 'platform_admin_step_up', 'platform_admin_act_limit'])->name('own_products.details');
        Route::get('own-products/{id}/figures', [OwnProductFiguresController::class, 'show'])->whereNumber('id')->middleware(['platform_admin_can:product_figures', 'platform_admin_level:2', 'platform_admin_language'])->name('own_products.figures');
        Route::post('own-products/{id}/price', [OwnProductFiguresController::class, 'price'])->whereNumber('id')->middleware(['platform_admin_can:product_prices', 'platform_admin_level:2', 'platform_admin_step_up:weighty', 'platform_admin_act_limit'])->name('own_products.price');
        Route::post('own-products/{id}/stock', [OwnProductFiguresController::class, 'stock'])->whereNumber('id')->middleware(['platform_admin_can:product_stock', 'platform_admin_level:2', 'platform_admin_step_up:weighty', 'platform_admin_act_limit'])->name('own_products.stock');
        Route::get('offers', [OfferController::class, 'index'])->middleware(['platform_admin_can:offers', 'platform_admin_level:2', 'platform_admin_language'])->name('offers.view');
        Route::get('offers/{id}', [OfferController::class, 'show'])->whereNumber('id')->middleware(['platform_admin_can:offers', 'platform_admin_level:2', 'platform_admin_language'])->name('offers.one');
        Route::post('offers', [OfferController::class, 'store'])->middleware(['platform_admin_can:offer_drafts', 'platform_admin_level:2', 'platform_admin_step_up', 'platform_admin_act_limit'])->name('offers.draft');
        Route::post('offers/{id}', [OfferController::class, 'update'])->whereNumber('id')->middleware(['platform_admin_can:offer_changes', 'platform_admin_level:2', 'platform_admin_step_up', 'platform_admin_act_limit'])->name('offers.change');
        Route::post('offers/{id}/products', [OfferController::class, 'products'])->whereNumber('id')->middleware(['platform_admin_can:offer_products', 'platform_admin_level:2', 'platform_admin_step_up', 'platform_admin_act_limit'])->name('offers.products');
        Route::post('offers/{id}/state', [OfferController::class, 'switch'])->whereNumber('id')->middleware(['platform_admin_can:offer_switch', 'platform_admin_level:2', 'platform_admin_step_up', 'platform_admin_act_limit'])->name('offers.switch');
        Route::get('coupons', [CouponController::class, 'index'])->middleware(['platform_admin_can:coupons', 'platform_admin_level:2', 'platform_admin_language'])->name('coupons.view');
        Route::post('coupons/{id}', [CouponController::class, 'update'])->whereNumber('id')->middleware(['platform_admin_can:coupon_changes', 'platform_admin_level:2', 'platform_admin_step_up', 'platform_admin_act_limit'])->name('coupons.change');
        Route::post('coupons/{id}/state', [CouponController::class, 'switch'])->whereNumber('id')->middleware(['platform_admin_can:coupon_switch', 'platform_admin_level:2', 'platform_admin_step_up', 'platform_admin_act_limit'])->name('coupons.switch');
        Route::get('product-sets', [ProductSetController::class, 'index'])->middleware(['platform_admin_can:product_sets', 'platform_admin_level:2', 'platform_admin_language'])->name('product_sets.view');
        Route::get('product-sets/{id}', [ProductSetController::class, 'show'])->whereNumber('id')->middleware(['platform_admin_can:product_sets', 'platform_admin_level:2', 'platform_admin_language'])->name('product_sets.one');
        Route::post('product-sets', [ProductSetController::class, 'store'])->middleware(['platform_admin_can:product_set_drafts', 'platform_admin_level:2', 'platform_admin_step_up', 'platform_admin_act_limit'])->name('product_sets.draft');
        Route::post('product-sets/{id}', [ProductSetController::class, 'update'])->whereNumber('id')->middleware(['platform_admin_can:product_set_changes', 'platform_admin_level:2', 'platform_admin_step_up', 'platform_admin_act_limit'])->name('product_sets.change');
        Route::post('product-sets/{id}/state', [ProductSetController::class, 'switch'])->whereNumber('id')->middleware(['platform_admin_can:product_set_switch', 'platform_admin_level:2', 'platform_admin_step_up', 'platform_admin_act_limit'])->name('product_sets.switch');
        Route::get('theme-publication', [ThemePublicationController::class, 'show'])->middleware(['platform_admin_can:themes', 'platform_admin_level:2', 'platform_admin_language'])->name('theme_publication.view');
        Route::post('theme-versions', [ThemePublicationController::class, 'keep'])->middleware(['platform_admin_can:theme_versions', 'platform_admin_level:2', 'platform_admin_step_up', 'platform_admin_act_limit'])->name('theme_versions.keep');
        Route::post('theme-publication', [ThemePublicationController::class, 'publish'])->middleware(['platform_admin_can:theme_publication', 'platform_admin_level:2', 'platform_admin_step_up:weighty', 'platform_admin_act_limit'])->name('theme_publication.publish');
        Route::post('theme-versions/{id}/restoration', [ThemePublicationController::class, 'restore'])->whereNumber('id')->middleware(['platform_admin_can:theme_restoration', 'platform_admin_level:2', 'platform_admin_step_up:weighty', 'platform_admin_act_limit'])->name('theme_versions.restore');

        /*
        | The five acts the owner opened afterwards, still LEVEL 2: an order is delivered or called off, a rider is appointed, a transfer is confirmed and a
        | customer is answered. Each act and the reading before it share a capability of their own that no grant holds unless it names it. The three that move
        | money or stock ask for a second factor proved more recently still. Taking a payment back, and every decision on a refund, stay in the panel.
        */
        Route::get('orders/{id}/delivery', [OrderEndingController::class, 'delivery'])->whereNumber('id')->middleware(['platform_admin_can:order_delivery', 'platform_admin_level:2', 'platform_admin_language'])->name('order_delivery.view');
        Route::post('orders/{id}/delivery', [OrderEndingController::class, 'deliver'])->whereNumber('id')->middleware(['platform_admin_can:order_delivery', 'platform_admin_level:2', 'platform_admin_step_up:weighty', 'platform_admin_act_limit'])->name('order_delivery.record');
        Route::get('orders/{id}/cancellation', [OrderEndingController::class, 'cancellation'])->whereNumber('id')->middleware(['platform_admin_can:order_cancellation', 'platform_admin_level:2', 'platform_admin_language'])->name('order_cancellation.view');
        Route::post('orders/{id}/cancellation', [OrderEndingController::class, 'cancel'])->whereNumber('id')->middleware(['platform_admin_can:order_cancellation', 'platform_admin_level:2', 'platform_admin_step_up:weighty', 'platform_admin_act_limit'])->name('order_cancellation.record');
        Route::get('orders/{id}/rider', [OrderRiderController::class, 'show'])->whereNumber('id')->middleware(['platform_admin_can:rider_appointment', 'platform_admin_level:2', 'platform_admin_language'])->name('order_rider.view');
        Route::post('orders/{id}/rider', [OrderRiderController::class, 'appoint'])->whereNumber('id')->middleware(['platform_admin_can:rider_appointment', 'platform_admin_level:2', 'platform_admin_step_up', 'platform_admin_act_limit'])->name('order_rider.appoint');
        Route::get('orders/{id}/offline-payment', [OfflinePaymentController::class, 'show'])->whereNumber('id')->middleware(['platform_admin_can:offline_payments', 'platform_admin_level:2', 'platform_admin_language'])->name('offline_payment.view');
        Route::post('orders/{id}/offline-payment', [OfflinePaymentController::class, 'confirm'])->whereNumber('id')->middleware(['platform_admin_can:offline_payments', 'platform_admin_level:2', 'platform_admin_step_up:weighty', 'platform_admin_act_limit'])->name('offline_payment.confirm');
        Route::get('support-issues/{id}/answers', [CustomerAnswerController::class, 'show'])->whereNumber('id')->middleware(['platform_admin_can:customer_answers', 'platform_admin_level:2', 'platform_admin_language'])->name('customer_answers.view');
        Route::post('support-issues/{id}/answers', [CustomerAnswerController::class, 'store'])->whereNumber('id')->middleware(['platform_admin_can:customer_answers', 'platform_admin_level:2', 'platform_admin_step_up', 'platform_admin_act_limit'])->name('customer_answers.write');
    });
});
