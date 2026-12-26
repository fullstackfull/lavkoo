<?php

use App\Http\Controllers\RestAPI\PlatformAdmin\v1\AlertAcknowledgementController;
use App\Http\Controllers\RestAPI\PlatformAdmin\v1\AlertController;
use App\Http\Controllers\RestAPI\PlatformAdmin\v1\AlertEntityController;
use App\Http\Controllers\RestAPI\PlatformAdmin\v1\MarketNoteController;
use App\Http\Controllers\RestAPI\PlatformAdmin\v1\MarketSettingController;
use App\Http\Controllers\RestAPI\PlatformAdmin\v1\AuditLogController;
use App\Http\Controllers\RestAPI\PlatformAdmin\v1\AuthController;
use App\Http\Controllers\RestAPI\PlatformAdmin\v1\ConfigurationController;
use App\Http\Controllers\RestAPI\PlatformAdmin\v1\DeviceController;
use App\Http\Controllers\RestAPI\PlatformAdmin\v1\ExportController;
use App\Http\Controllers\RestAPI\PlatformAdmin\v1\HealthController;
use App\Http\Controllers\RestAPI\PlatformAdmin\v1\InventoryController;
use App\Http\Controllers\RestAPI\PlatformAdmin\v1\LogisticsController;
use App\Http\Controllers\RestAPI\PlatformAdmin\v1\MarketController;
use App\Http\Controllers\RestAPI\PlatformAdmin\v1\MeController;
use App\Http\Controllers\RestAPI\PlatformAdmin\v1\OrderController;
use App\Http\Controllers\RestAPI\PlatformAdmin\v1\OverviewController;
use App\Http\Controllers\RestAPI\PlatformAdmin\v1\ProductController;
use App\Http\Controllers\RestAPI\PlatformAdmin\v1\ReportController;
use App\Http\Controllers\RestAPI\PlatformAdmin\v1\ReturnController;
use App\Http\Controllers\RestAPI\PlatformAdmin\v1\SellerTaskApprovalController;
use App\Http\Controllers\RestAPI\PlatformAdmin\v1\SessionController;
use App\Http\Controllers\RestAPI\PlatformAdmin\v1\StockReviewController;
use App\Http\Controllers\RestAPI\PlatformAdmin\v1\SupportIssueController;
use App\Http\Controllers\RestAPI\PlatformAdmin\v1\CampaignDraftController;
use App\Http\Controllers\RestAPI\PlatformAdmin\v1\CouponDraftController;
use App\Http\Controllers\RestAPI\PlatformAdmin\v1\MarketBannerController;
use App\Http\Controllers\RestAPI\PlatformAdmin\v1\MarketReadinessController;
use App\Http\Controllers\RestAPI\PlatformAdmin\v1\OrderStepController;
use App\Http\Controllers\RestAPI\PlatformAdmin\v1\OwnProductController;
use App\Http\Controllers\RestAPI\PlatformAdmin\v1\ThemeController;
use App\Http\Controllers\RestAPI\PlatformAdmin\v1\ThemeDraftController;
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
        Route::get('markets', MarketController::class)->middleware('platform_admin_can:markets')->name('markets.view');
        Route::get('overview', OverviewController::class)->middleware('platform_admin_can:overview')->name('overview.view');
        Route::get('alerts', AlertController::class)->middleware('platform_admin_can:alerts')->name('alerts.view');
        Route::get('alerts/{id}', AlertEntityController::class)->middleware('platform_admin_can:alerts')->name('alerts.entities');
        Route::get('audit-logs', AuditLogController::class)->middleware('platform_admin_can:audit')->name('audit_logs.view');
        Route::get('health', HealthController::class)->middleware('platform_admin_can:health')->name('health.view');
        Route::get('devices', [DeviceController::class, 'index'])->middleware('platform_admin_can:alerts')->name('devices.list');
        Route::post('devices', [DeviceController::class, 'store'])->middleware('platform_admin_can:alerts')->name('devices.register');
        Route::delete('devices/{id}', [DeviceController::class, 'destroy'])->whereNumber('id')->middleware('platform_admin_can:alerts')->name('device.forget');
        Route::get('orders', OrderController::class)->middleware('platform_admin_can:orders')->name('orders.view');
        Route::get('returns', ReturnController::class)->middleware('platform_admin_can:returns')->name('returns.view');
        Route::get('products', ProductController::class)->middleware('platform_admin_can:products')->name('products.view');
        Route::get('inventory', InventoryController::class)->middleware('platform_admin_can:inventory')->name('inventory.view');
        Route::get('sellers', VendorController::class)->middleware('platform_admin_can:sellers')->name('sellers.view');
        Route::get('logistics', LogisticsController::class)->middleware('platform_admin_can:logistics')->name('logistics.view');
        Route::get('configuration', ConfigurationController::class)->middleware('platform_admin_can:configuration')->name('configuration.view');
        Route::get('market-readiness', MarketReadinessController::class)->middleware('platform_admin_can:market_readiness')->name('market_readiness.view');
        Route::get('reports', ReportController::class)->middleware('platform_admin_can:reports')->name('reports.view');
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
        Route::get('support-issues', [SupportIssueController::class, 'index'])->middleware(['platform_admin_can:support_assignment', 'platform_admin_level:2'])->name('support_issues.view');
        Route::post('support-issues/{id}/assignee', [SupportIssueController::class, 'assign'])->whereNumber('id')->middleware(['platform_admin_can:support_assignment', 'platform_admin_level:2', 'platform_admin_step_up'])->name('support_issues.assign');
        Route::get('stock-reviews', [StockReviewController::class, 'index'])->middleware(['platform_admin_can:stock_reviews', 'platform_admin_level:2'])->name('stock_reviews.view');
        Route::post('stock-reviews', [StockReviewController::class, 'ask'])->middleware(['platform_admin_can:stock_reviews', 'platform_admin_level:2', 'platform_admin_step_up'])->name('stock_reviews.ask');
        Route::post('alerts/{id}/acknowledgement', AlertAcknowledgementController::class)->middleware(['platform_admin_can:alert_acknowledgement', 'platform_admin_level:2', 'platform_admin_step_up'])->name('alerts.acknowledge');
        Route::get('market-notes', [MarketNoteController::class, 'index'])->middleware(['platform_admin_can:market_notes', 'platform_admin_level:2'])->name('market_notes.view');
        Route::post('market-notes', [MarketNoteController::class, 'write'])->middleware(['platform_admin_can:market_notes', 'platform_admin_level:2', 'platform_admin_step_up'])->name('market_notes.write');
        Route::get('market-settings', [MarketSettingController::class, 'index'])->middleware(['platform_admin_can:market_settings', 'platform_admin_level:2'])->name('market_settings.view');
        Route::post('market-settings', [MarketSettingController::class, 'write'])->middleware(['platform_admin_can:market_settings', 'platform_admin_level:2', 'platform_admin_step_up'])->name('market_settings.write');
        Route::get('seller-task-approvals', [SellerTaskApprovalController::class, 'index'])->middleware(['platform_admin_can:seller_task_approvals', 'platform_admin_level:2'])->name('seller_task_approvals.view');
        Route::post('seller-task-approvals', [SellerTaskApprovalController::class, 'decide'])->middleware(['platform_admin_can:seller_task_approvals', 'platform_admin_level:2', 'platform_admin_step_up'])->name('seller_task_approvals.decide');

        /*
        | Daily management (F-036) and theme drafts (F-037), still LEVEL 2, asked for by the owner on 2026-12-25 and recorded in docs/gcc/DECISIONS.md.
        |
        | They carry what the six acts carry, in the same order, and one thing more: every write is counted against the operator's hour
        | (`platform_admin_act_limit`). Each act has a capability of its own, and what the employee's own role does not hold in the panel is refused here
        | too. **None of them publishes a theme, switches a coupon on, starts a campaign, sets a price or a stock, or settles an order.**
        */
        Route::get('own-products', [OwnProductController::class, 'index'])->middleware(['platform_admin_can:own_products', 'platform_admin_level:2'])->name('own_products.view');
        Route::get('own-products/{id}', [OwnProductController::class, 'show'])->whereNumber('id')->middleware(['platform_admin_can:own_products', 'platform_admin_level:2'])->name('own_products.one');
        Route::post('own-products', [OwnProductController::class, 'store'])->middleware(['platform_admin_can:product_drafts', 'platform_admin_level:2', 'platform_admin_step_up', 'platform_admin_act_limit'])->name('own_products.draft');
        Route::post('own-products/{id}/words', [OwnProductController::class, 'words'])->whereNumber('id')->middleware(['platform_admin_can:product_words', 'platform_admin_level:2', 'platform_admin_step_up', 'platform_admin_act_limit'])->name('own_products.words');
        Route::post('own-products/{id}/pictures', [OwnProductController::class, 'picture'])->whereNumber('id')->middleware(['platform_admin_can:product_pictures', 'platform_admin_level:2', 'platform_admin_step_up', 'platform_admin_act_limit'])->name('own_products.picture');
        Route::post('own-products/{id}/visibility', [OwnProductController::class, 'visibility'])->whereNumber('id')->middleware(['platform_admin_can:product_visibility', 'platform_admin_level:2', 'platform_admin_step_up', 'platform_admin_act_limit'])->name('own_products.visibility');
        Route::get('orders/{id}/step', [OrderStepController::class, 'show'])->whereNumber('id')->middleware(['platform_admin_can:order_steps', 'platform_admin_level:2'])->name('order_steps.view');
        Route::post('orders/{id}/step', [OrderStepController::class, 'move'])->whereNumber('id')->middleware(['platform_admin_can:order_steps', 'platform_admin_level:2', 'platform_admin_step_up', 'platform_admin_act_limit'])->name('order_steps.move');
        Route::post('support-issues/{id}/status', [SupportIssueController::class, 'setStatus'])->whereNumber('id')->middleware(['platform_admin_can:support_status', 'platform_admin_level:2', 'platform_admin_step_up', 'platform_admin_act_limit'])->name('support_issues.status');
        Route::get('banners', [MarketBannerController::class, 'index'])->middleware(['platform_admin_can:banners', 'platform_admin_level:2'])->name('banners.view');
        Route::post('banners', [MarketBannerController::class, 'store'])->middleware(['platform_admin_can:banner_drafts', 'platform_admin_level:2', 'platform_admin_step_up', 'platform_admin_act_limit'])->name('banners.draft');
        Route::post('banners/{id}/words', [MarketBannerController::class, 'words'])->whereNumber('id')->middleware(['platform_admin_can:banner_words', 'platform_admin_level:2', 'platform_admin_step_up', 'platform_admin_act_limit'])->name('banners.words');
        Route::post('banners/{id}/picture', [MarketBannerController::class, 'picture'])->whereNumber('id')->middleware(['platform_admin_can:banner_pictures', 'platform_admin_level:2', 'platform_admin_step_up', 'platform_admin_act_limit'])->name('banners.picture');
        Route::post('banners/{id}/visibility', [MarketBannerController::class, 'visibility'])->whereNumber('id')->middleware(['platform_admin_can:banner_visibility', 'platform_admin_level:2', 'platform_admin_step_up', 'platform_admin_act_limit'])->name('banners.visibility');
        Route::get('coupon-drafts', [CouponDraftController::class, 'index'])->middleware(['platform_admin_can:coupon_drafts', 'platform_admin_level:2'])->name('coupon_drafts.view');
        Route::post('coupon-drafts', [CouponDraftController::class, 'store'])->middleware(['platform_admin_can:coupon_drafts', 'platform_admin_level:2', 'platform_admin_step_up', 'platform_admin_act_limit'])->name('coupon_drafts.write');
        Route::get('campaign-drafts', [CampaignDraftController::class, 'index'])->middleware(['platform_admin_can:campaign_drafts', 'platform_admin_level:2'])->name('campaign_drafts.view');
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
    });
});
