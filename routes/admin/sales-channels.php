<?php

use App\Enums\SalesChannels\IntegrationCapability;
use App\Http\Controllers\Admin\SalesChannels\ChannelAccountController;
use App\Http\Controllers\Admin\SalesChannels\ChannelAccountOperationsController;
use App\Http\Controllers\Admin\SalesChannels\ChannelAttentionController;
use App\Http\Controllers\Admin\SalesChannels\ChannelHubController;
use App\Http\Controllers\Admin\SalesChannels\ChannelInventoryController;
use App\Http\Controllers\Admin\SalesChannels\ChannelListingController;
use App\Http\Controllers\Admin\SalesChannels\ChannelLogController;
use App\Http\Controllers\Admin\SalesChannels\ChannelOrderController;
use App\Http\Controllers\Admin\SalesChannels\ChannelProductController;
use App\Http\Controllers\Admin\SalesChannels\ChannelRoutingController;
use App\Http\Controllers\Admin\SalesChannels\ChannelTaxonomyController;
use App\Http\Controllers\Admin\SalesChannels\Support\CapabilityLadder;
use App\Http\Controllers\Admin\SalesChannels\Support\SyncResources;
use App\Http\Middleware\EnsureSalesChannelsMigrated;
use App\Services\SalesChannels\Attention\AttentionSource;
use Illuminate\Support\Facades\Route;

/*
| Sales channels hub: accounts (Amazon, Trendyol), products and channels, stock by location, unified orders, dynamic routing, API logs.
|
| An authenticated admin holding the `sales_channels` module. Until the migrations have run every page explains that instead of failing on a missing table.
| Credentials are write-only on these screens: no response ever carries a stored secret. Anything that calls a channel is a POST, rate limited.
*/
Route::group([
    'prefix' => 'admin/sales-channels',
    'as' => 'admin.sales-channels.',
    'middleware' => ['admin', 'actch:admin_panel', 'module:sales_channels', EnsureSalesChannelsMigrated::class],
], function () {
    Route::get('/', [ChannelHubController::class, 'index'])->name('index');

    // ---- what waits for a person ----------------------------------------------------------------------------------
    // Reading is a GET; the three things a person may do are POSTs, so no link on another site can take them. None sends
    // anything to a channel: `AttentionActions` records a human judgement, puts back work that is idempotent by construction,
    // or takes the hold off an order placed after its market stopped, and refuses everything else.
    Route::get('attention', [ChannelAttentionController::class, 'index'])->name('attention');
    Route::post('attention/{source}/{id}/{action}', [ChannelAttentionController::class, 'act'])
        ->whereNumber('id')->whereIn('action', ChannelAttentionController::ACTIONS)
        ->middleware(['admin_step_up:' . AttentionSource::RELEASE, 'second_approver:stock_release,' . AttentionSource::RELEASE])->name('attention.act');

    // ---- accounts -------------------------------------------------------------------------------------------------
    Route::get('accounts/create', [ChannelAccountController::class, 'create'])->name('accounts.create');
    // An account is its credentials: the writes that store one ask again like every credential write of the panel (G-14).
    Route::post('accounts', [ChannelAccountController::class, 'store'])->middleware(['admin_step_up', 'second_approver:credential_change'])->name('accounts.store');
    Route::get('accounts/{account}', [ChannelAccountController::class, 'show'])->whereNumber('account')->name('accounts.show');
    Route::post('accounts/{account}', [ChannelAccountController::class, 'update'])->whereNumber('account')
        ->middleware(['admin_step_up', 'second_approver:credential_change'])->name('accounts.update');
    // What an account may do is five switches, and each of them is the integration's: who is asking, and by policy a second person.
    $switchOfAnIntegration = ['admin_step_up', 'second_approver:integration_switch'];
    Route::post('accounts/{account}/toggle/{action}', [ChannelAccountController::class, 'toggle'])->whereNumber('account')->whereIn('action', ChannelAccountController::SWITCH_ACTIONS)
        ->middleware($switchOfAnIntegration)->name('accounts.toggle');
    Route::post('accounts/{account}/capabilities/{capability}/{action}', [ChannelAccountController::class, 'capability'])->whereNumber('account')
        ->whereIn('capability', IntegrationCapability::values())->whereIn('action', ChannelAccountController::SWITCH_ACTIONS)
        ->middleware($switchOfAnIntegration)->name('accounts.capability');
    Route::post('accounts/{account}/approvals/{scope}/{action}', [ChannelAccountController::class, 'approval'])->whereNumber('account')
        ->whereIn('scope', CapabilityLadder::approvalScopes())->whereIn('action', ChannelAccountController::APPROVAL_ACTIONS)
        ->middleware($switchOfAnIntegration)->name('accounts.approval');
    Route::post('accounts/{account}/writes', [ChannelAccountController::class, 'writes'])->whereNumber('account')->middleware($switchOfAnIntegration)->name('accounts.writes');
    Route::post('accounts/{account}/dry-run', [ChannelAccountController::class, 'dryRun'])->whereNumber('account')->middleware($switchOfAnIntegration)->name('accounts.dry-run');

    // Everything below calls the channel: a POST (a link on another site cannot trigger it), and rate limited.
    Route::post('accounts/{account}/test', [ChannelAccountOperationsController::class, 'test'])->whereNumber('account')->middleware('throttle:10,1')->name('accounts.test');
    Route::post('accounts/{account}/sync/{resource}', [ChannelAccountOperationsController::class, 'sync'])->whereNumber('account')
        ->whereIn('resource', SyncResources::all())->middleware('throttle:6,1')->name('accounts.sync');
    Route::post('accounts/{account}/publish/{kind}', [ChannelAccountOperationsController::class, 'publish'])->whereNumber('account')
        ->whereIn('kind', ChannelAccountOperationsController::PUBLISH_KINDS)->middleware('throttle:6,1')->name('accounts.publish');
    // Registering a webhook stores the key its calls are checked with, so it is a credential write as well as a call.
    Route::post('accounts/{account}/webhook', [ChannelAccountOperationsController::class, 'webhook'])->whereNumber('account')
        ->middleware(['throttle:6,1', 'admin_step_up', 'second_approver:credential_change'])->name('accounts.webhook');
    Route::post('accounts/{account}/webhook/list', [ChannelAccountOperationsController::class, 'listWebhooks'])->whereNumber('account')->middleware('throttle:6,1')->name('accounts.webhook.list');
    Route::post('accounts/{account}/lookup/{kind}', [ChannelAccountOperationsController::class, 'lookup'])->whereNumber('account')
        ->whereIn('kind', array_keys(ChannelAccountOperationsController::LOOKUPS))->middleware('throttle:10,1')->name('accounts.lookup');
    Route::post('accounts/{account}/product-types', [ChannelAccountOperationsController::class, 'productTypes'])->whereNumber('account')->middleware('throttle:6,1')
        ->name('accounts.product-types');
    Route::post('accounts/{account}/product-group/members', [ChannelAccountOperationsController::class, 'addGroupMembers'])->whereNumber('account')
        ->middleware('throttle:6,1')->name('accounts.product-group.members');

    // ---- products and channels ------------------------------------------------------------------------------------
    Route::get('products', [ChannelProductController::class, 'index'])->name('products.index');
    Route::get('products/product-search', [ChannelProductController::class, 'productSearch'])->name('products.product-search');
    Route::post('products/{mapping}/link', [ChannelProductController::class, 'link'])->whereNumber('mapping')->name('products.link');
    Route::post('products/{mapping}/ignore', [ChannelProductController::class, 'ignore'])->whereNumber('mapping')->name('products.ignore');
    Route::post('products/{mapping}/unignore', [ChannelProductController::class, 'unignore'])->whereNumber('mapping')->name('products.unignore');
    Route::post('products/{mapping}/accept-suggestion', [ChannelProductController::class, 'acceptSuggestion'])->whereNumber('mapping')->name('products.accept-suggestion');
    Route::post('products/{mapping}/settings', [ChannelProductController::class, 'settings'])->whereNumber('mapping')->name('products.settings');
    Route::post('products/{mapping}/fulfilment-mode', [ChannelProductController::class, 'fulfilmentMode'])->whereNumber('mapping')->name('products.fulfilment-mode');

    // ---- putting one of OUR products on a channel (reached from the product form's channels card) ------------------
    // Opening the screen calls no channel. `check` and `follow` only READ from one; `publish` is the single action that can change anything there, and the host's listing
    // switch (SALES_CHANNELS_LISTING_PUBLISH_ENABLED) ships off, so until the owner turns it on it answers that nothing was sent.
    Route::get('listings/{product}', [ChannelListingController::class, 'show'])->whereNumber('product')->name('listings.show');
    Route::post('listings/{product}/accounts/{account}', [ChannelListingController::class, 'draft'])->whereNumber('product')->whereNumber('account')->name('listings.draft');
    Route::post('listings/drafts/{draft}/clearance', [ChannelListingController::class, 'clearance'])->whereNumber('draft')->name('listings.clearance');
    Route::post('listings/drafts/{draft}/withdraw', [ChannelListingController::class, 'withdraw'])->whereNumber('draft')->name('listings.withdraw');
    Route::post('listings/drafts/{draft}/check', [ChannelListingController::class, 'check'])->whereNumber('draft')->middleware('throttle:12,1')->name('listings.check');
    Route::post('listings/drafts/{draft}/identify', [ChannelListingController::class, 'identify'])->whereNumber('draft')->middleware('throttle:12,1')->name('listings.identify');
    Route::post('listings/drafts/{draft}/catalog-item', [ChannelListingController::class, 'chooseCatalogItem'])->whereNumber('draft')->name('listings.catalog-item');
    Route::post('listings/drafts/{draft}/follow', [ChannelListingController::class, 'follow'])->whereNumber('draft')->middleware('throttle:12,1')->name('listings.follow');
    Route::post('listings/drafts/{draft}/publish', [ChannelListingController::class, 'publish'])->whereNumber('draft')->middleware('throttle:6,1')->name('listings.publish');

    // ---- stock by location (read only) ----------------------------------------------------------------------------
    Route::get('inventory', [ChannelInventoryController::class, 'index'])->name('inventory.index');
    Route::post('inventory/locations/{location}/channels', [ChannelInventoryController::class, 'channels'])->whereNumber('location')->name('inventory.locations.channels');

    // ---- unified orders -------------------------------------------------------------------------------------------
    Route::get('orders', [ChannelOrderController::class, 'index'])->name('orders.index');
    Route::get('orders/{mapping}', [ChannelOrderController::class, 'show'])->whereNumber('mapping')->name('orders.show');
    Route::post('orders/{mapping}/route', [ChannelOrderController::class, 'route'])->whereNumber('mapping')->middleware('throttle:30,1')->name('orders.route');
    Route::post('orders/{mapping}/dispatch', [ChannelOrderController::class, 'dispatchToProvider'])->whereNumber('mapping')->middleware('throttle:6,1')->name('orders.dispatch');
    Route::post('orders/{mapping}/link-shipment', [ChannelOrderController::class, 'linkShipment'])->whereNumber('mapping')->middleware('throttle:30,1')->name('orders.link-shipment');
    Route::post('orders/{mapping}/unlink-shipment', [ChannelOrderController::class, 'unlinkShipment'])->whereNumber('mapping')->middleware('throttle:30,1')->name('orders.unlink-shipment');
    // Tells the channel about the shipment: calls it.
    Route::post('orders/{mapping}/notify', [ChannelOrderController::class, 'notify'])->whereNumber('mapping')->middleware('throttle:6,1')->name('orders.notify');

    // ---- the taxonomy map -----------------------------------------------------------------------------------------
    // What our categories, brands and product types are called on a channel, per market. Reading is a GET; recording and forgetting are
    // POSTs. Neither calls a channel, and neither changes anything a connector does until `gcc.sales_channels.taxonomy_mapping.enabled`
    // is on -- which is why there is a screen for it before there is a reader answering from it.
    Route::get('taxonomy', [ChannelTaxonomyController::class, 'index'])->name('taxonomy.index');
    Route::post('taxonomy', [ChannelTaxonomyController::class, 'store'])->name('taxonomy.store');
    Route::post('taxonomy/{mapping}/forget', [ChannelTaxonomyController::class, 'forget'])->whereNumber('mapping')->name('taxonomy.forget');

    // ---- dynamic routing ------------------------------------------------------------------------------------------
    Route::get('routing', [ChannelRoutingController::class, 'index'])->name('routing.index');
    Route::post('routing/rules', [ChannelRoutingController::class, 'store'])->name('routing.rules.store');
    Route::post('routing/rules/{rule}', [ChannelRoutingController::class, 'update'])->whereNumber('rule')->name('routing.rules.update');
    Route::post('routing/rules/{rule}/toggle', [ChannelRoutingController::class, 'toggle'])->whereNumber('rule')->name('routing.rules.toggle');

    // ---- logs -----------------------------------------------------------------------------------------------------
    Route::get('logs', [ChannelLogController::class, 'index'])->name('logs.index');
});
