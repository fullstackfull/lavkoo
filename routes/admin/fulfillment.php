<?php

use App\Http\Controllers\Admin\Fulfillment\CarrierGoodsController;
use App\Http\Controllers\Admin\Fulfillment\CarrierMoneyController;
use App\Http\Controllers\Admin\Fulfillment\CarrierPlacesController;
use App\Http\Controllers\Admin\Fulfillment\CarrierPlacesFileController;
use App\Http\Controllers\Admin\Fulfillment\CarrierStockController;
use App\Http\Controllers\Admin\Fulfillment\CarrierStockPlacesController;
use App\Http\Controllers\Admin\Fulfillment\WhereGoodsStandController;
use App\Http\Controllers\Admin\Fulfillment\ParcelStepsController;
use App\Http\Controllers\Admin\Fulfillment\CarrierStatementsController;
use App\Http\Controllers\Admin\Fulfillment\IntegrationCenterController;
use App\Http\Controllers\Admin\Shipping\CrossBorderPairController;
use App\Http\Controllers\Admin\Shipping\CrossBorderRouteRateController;
use App\Http\Controllers\Admin\Shipping\ProductDestinationPermissionController;
use App\Http\Controllers\Admin\Fulfillment\LiveVerificationController;
use App\Http\Controllers\Admin\Fulfillment\M5aznProductsController;
use App\Http\Controllers\Admin\Fulfillment\OtoAccountController;
use App\Http\Controllers\Admin\Fulfillment\OtoParcelController;
use App\Http\Controllers\Admin\Fulfillment\ProviderFulfillmentController;
use App\Http\Controllers\Admin\Fulfillment\TorodMatchingController;
use App\Http\Controllers\Admin\Fulfillment\WhoShips\AccountController;
use App\Http\Controllers\Admin\Fulfillment\WhoShips\BookedThereController;
use App\Http\Controllers\Admin\Fulfillment\WhoShips\CompaniesController;
use App\Http\Controllers\Admin\Fulfillment\WhoShips\CourierController;
use App\Http\Controllers\Admin\Fulfillment\WhoShips\FilesByHandController;
use App\Http\Controllers\Admin\Fulfillment\WhoShips\KeptByTheCompanyController;
use App\Http\Controllers\Admin\Fulfillment\WhoShips\NeedsController;
use App\Http\Controllers\Admin\Fulfillment\WhoShips\ParcelsOfAnOrderController;
use App\Http\Controllers\Admin\Fulfillment\WhoShips\RoadsController;
use App\Http\Controllers\Admin\Fulfillment\WhoShips\ReportController;
use App\Http\Controllers\Admin\Fulfillment\WhoShips\RulesController;
use App\Http\Controllers\Admin\Fulfillment\WhoShips\SuppliedGoodsController;
use App\Http\Controllers\Admin\Fulfillment\WhoShips\TryAnOrderController;
use App\Http\Controllers\Admin\Fulfillment\WhoShips\WarehousesController;
use App\Http\Controllers\Admin\Fulfillment\WhoShips\WorkController;
use App\Http\Controllers\Admin\Fulfillment\WhoBringsItBackController;
use App\Http\Controllers\Admin\Fulfillment\WishesOfAParcelController;
use App\Http\Middleware\EnsureFulfillmentMigrated;
use App\Http\Middleware\EnsureLogisticsRight;
use App\Http\Middleware\OnlyWhileThePlacesAreWorkedWith;
use App\Http\Middleware\OnlyWhileTheRouteRateScreenIsOpen;
use App\Services\Fulfillment\Centre\LogisticsRight;
use App\Services\Fulfillment\Providers\Oto\OtoPanel;
use Illuminate\Support\Facades\Route;

/*
| Fulfillment providers (M5AZN, Torod Point) — Integration Center and its pages.
|
| Same guard as the other third-party settings: an authenticated admin with the `3rd_party_setup` module. Until the two
| migrations have run, every page explains that instead of failing on a missing table.
| Credentials are write-only on these screens; no response ever carries a stored secret. Every POST that calls a
| provider is rate limited, so a click-happy session, a script or a forged form cannot hammer a provider's API
| (and lock the account out) from here.
*/
Route::group([
    'prefix' => 'admin/fulfillment-providers',
    'as' => 'admin.fulfillment-providers.',
    'middleware' => ['admin', 'actch:admin_panel', 'module:3rd_party_setup', EnsureFulfillmentMigrated::class, EnsureLogisticsRight::class],
], function () {
    Route::get('/', [IntegrationCenterController::class, 'index'])->name('index');

    Route::get('fulfillments', [ProviderFulfillmentController::class, 'index'])->name('fulfillments.index');
    Route::get('fulfillments/{id}', [ProviderFulfillmentController::class, 'show'])->whereNumber('id')->name('fulfillments.show');
    Route::post('fulfillments/{id}/{action}', [ProviderFulfillmentController::class, 'action'])->whereNumber('id')->whereIn('action', ProviderFulfillmentController::ACTIONS)
        // Three of the steps send goods out of a warehouse, and those three ask who is asking and, by the shop's policy, a second person.
        ->middleware([
            'throttle:30,1',
            'admin_step_up:' . implode(',', ProviderFulfillmentController::SENDS_GOODS),
            'second_approver:stock_release,' . implode(',', ProviderFulfillmentController::SENDS_GOODS),
        ])->name('fulfillments.action');
    // What comes after a booking: a pickup, a return, an exchange, and what somebody saw of the goods that came back.
    Route::post('fulfillments/{id}/steps', [ParcelStepsController::class, 'ask'])->whereNumber('id')->middleware(['throttle:20,1,parcel-steps', 'admin_step_up', 'second_approver:stock_release'])->name('steps.ask');
    Route::post('fulfillments/{id}/steps/{step}/settle', [ParcelStepsController::class, 'settle'])->whereNumber(['id', 'step'])->middleware('admin_step_up')->name('steps.settle');
    Route::post('fulfillments/{id}/steps/{step}/look', [ParcelStepsController::class, 'look'])->whereNumber(['id', 'step'])->name('steps.look');
    // What the company should know of a parcel that waits. Nobody is asked by it.
    // Who brings goods of a delivered parcel back, named by a person. It is kept, and no company hears of it until the return is asked for.
    Route::post('fulfillments/{id}/back-with', [WhoBringsItBackController::class, 'choose'])->whereNumber('id')->middleware([EnsureLogisticsRight::for(LogisticsRight::Return), 'admin_step_up', 'second_approver:stock_release'])->name('fulfillments.back-with');
    Route::post('fulfillments/{id}/wishes', [WishesOfAParcelController::class, 'write'])->whereNumber('id')->middleware(EnsureLogisticsRight::for(LogisticsRight::Book))->name('fulfillments.wishes');
    // Where the units of a product are, and how far each count is trusted. Nothing here calls anybody.
    Route::get('where-goods-stand', [WhereGoodsStandController::class, 'index'])->name('where-goods-stand');
    Route::post('where-goods-stand/{location}', [WhereGoodsStandController::class, 'save'])->whereNumber('location')->name('where-goods-stand.save');
    // A POST: it calls the provider with our credentials, which a link on another site must not be able to trigger.
    Route::post('fulfillments/{id}/label', [ProviderFulfillmentController::class, 'label'])->whereNumber('id')->middleware('throttle:10,1')->name('fulfillments.label');
    Route::get('logs', [ProviderFulfillmentController::class, 'logs'])->name('logs');

    Route::get('m5azn/products', [M5aznProductsController::class, 'index'])->name('m5azn.products');
    Route::post('m5azn/products/import-all', [M5aznProductsController::class, 'importAll'])->middleware('throttle:6,1')->name('m5azn.import-all');
    Route::post('m5azn/products/{item}/import', [M5aznProductsController::class, 'import'])->whereNumber('item')->name('m5azn.import');

    Route::get('torod-point/matching', [TorodMatchingController::class, 'index'])->name('torod.matching');
    Route::post('torod-point/matching/approve', [TorodMatchingController::class, 'approve'])->name('torod.approve');
    Route::post('torod-point/matching/{mapping}/retire', [TorodMatchingController::class, 'retire'])->whereNumber('mapping')->name('torod.retire');
    Route::post('torod-point/matching/stock', [TorodMatchingController::class, 'stock'])->name('torod.stock');
    Route::post('torod-point/matching/push', [TorodMatchingController::class, 'push'])->middleware('throttle:6,1')->name('torod.push');
    Route::post('torod-point/cities/alias', [TorodMatchingController::class, 'alias'])->name('torod.alias');
    Route::get('torod-point/cities/search', [TorodMatchingController::class, 'citySearch'])->name('torod.cities.search');
    Route::get('torod-point/cities/internal-search', [TorodMatchingController::class, 'internalCitySearch'])->name('torod.cities.internal-search');
    Route::post('torod-point/cities/mappings/approve', [TorodMatchingController::class, 'approveCity'])->middleware('throttle:30,1,torod-city-approve')->name('torod.cities.approve');
    Route::post('torod-point/cities/mappings/reject', [TorodMatchingController::class, 'rejectCity'])->middleware('throttle:30,1,torod-city-reject')->name('torod.cities.reject');
    Route::post('torod-point/cities/mappings/{mapping}/retire', [TorodMatchingController::class, 'retireCity'])->whereNumber('mapping')->middleware('throttle:30,1,torod-city-retire')->name('torod.cities.retire');
    // Asks Torod Point which of its cities are named like one of ours: a read with our credentials, so a few a minute is plenty.
    Route::post('torod-point/cities/discover', [TorodMatchingController::class, 'discoverCity'])->middleware('throttle:6,1,torod-city-discover')->name('torod.cities.discover');
    Route::get('torod-point/products/search', [TorodMatchingController::class, 'productSearch'])->name('torod.products.search');
    // Recording (or withdrawing) the proof that the invoice number we send comes back in the order list; it calls no provider.
    Route::post('torod-point/invoice-round-trip', [IntegrationCenterController::class, 'confirmInvoiceRoundTrip'])->name('torod.invoice-round-trip.confirm');
    Route::post('torod-point/invoice-round-trip/withdraw', [IntegrationCenterController::class, 'withdrawInvoiceRoundTrip'])->name('torod.invoice-round-trip.withdraw');

    // Who ships for whom: an account of any company, its work and its roads. Saving asks nobody outside; the one look at an account is a POST by itself and reads.
    Route::group(['prefix' => 'who-ships', 'as' => 'who-ships.'], function () {
        $accounts = EnsureLogisticsRight::for(LogisticsRight::Accounts);
        $switches = [$accounts, 'admin_step_up', 'second_approver:integration_switch'];
        Route::get('/', [CompaniesController::class, 'index'])->name('index');
        Route::post('/', [CompaniesController::class, 'store'])->middleware([$accounts, 'admin_step_up', 'second_approver:credential_change'])->name('store');
        // The rules are written into a draft. Only putting it into force, or going back to an older version, changes who ships anything.
        $writes = EnsureLogisticsRight::for(LogisticsRight::WritePolicy);
        $puts = [EnsureLogisticsRight::for(LogisticsRight::ApprovePolicy), 'admin_step_up', 'second_approver:integration_switch'];
        Route::get('rules', [RulesController::class, 'index'])->name('rules');
        Route::get('rules/effect', [RulesController::class, 'effect'])->name('rules.effect');
        Route::get('rules/choices', [RulesController::class, 'choices'])->name('rules.choices');
        Route::post('rules/force', [RulesController::class, 'putIntoForce'])->middleware($puts)->name('rules.force');
        Route::post('rules/turn', [RulesController::class, 'turn'])->middleware($puts)->name('rules.turn');
        Route::post('rules/back/{version}', [RulesController::class, 'goBack'])->whereNumber('version')->middleware($puts)->name('rules.back');
        Route::post('rules/throw-away', [RulesController::class, 'throwAway'])->middleware($writes)->name('rules.throw-away');
        Route::get('rules/{rule}', [RulesController::class, 'edit'])->where('rule', '-?[0-9]+')->name('rules.edit');
        Route::post('rules/{rule}/read', [RulesController::class, 'read'])->where('rule', '-?[0-9]+')->middleware($writes)->name('rules.read');
        Route::post('rules/{rule}', [RulesController::class, 'put'])->where('rule', '-?[0-9]+')->middleware($writes)->name('rules.put');
        Route::post('rules/{rule}/take-out', [RulesController::class, 'takeOut'])->where('rule', '-?[0-9]+')->middleware($writes)->name('rules.take-out');
        // For each market: which of several warehouses sends the same goods, and how one delivery price is shared among the parcels.
        Route::get('warehouses', [WarehousesController::class, 'show'])->name('warehouses');
        Route::post('warehouses/{market}', [WarehousesController::class, 'choose'])->where('market', '[A-Z]{2}')->middleware($puts)->name('warehouses.choose');
        Route::post('warehouses/{market}/share', [WarehousesController::class, 'share'])->where('market', '[A-Z]{2}')->middleware($puts)->name('warehouses.share');
        Route::get('report', [ReportController::class, 'show'])->name('report');
        Route::get('try', [TryAnOrderController::class, 'show'])->name('try');
        Route::get('orders/{order}', [ParcelsOfAnOrderController::class, 'show'])->whereNumber('order')->name('orders');
        Route::post('orders/{order}', [ParcelsOfAnOrderController::class, 'choose'])->whereNumber('order')->middleware(EnsureLogisticsRight::for(LogisticsRight::Book))->name('orders.choose');
        Route::post('orders/{order}/ask', [ParcelsOfAnOrderController::class, 'ask'])->whereNumber('order')->middleware(EnsureLogisticsRight::for(LogisticsRight::Book))->name('orders.ask');
        Route::post('orders/{order}/make', [WishesOfAParcelController::class, 'make'])->whereNumber('order')->middleware(EnsureLogisticsRight::for(LogisticsRight::Book))->name('orders.make');
        Route::group(['prefix' => '{carrier}/{account}', 'where' => ['carrier' => '[a-z0-9_]+', 'account' => '[0-9]+']], function () use ($accounts, $switches) {
            $books = EnsureLogisticsRight::for(LogisticsRight::Book);
            Route::get('/', [AccountController::class, 'show'])->name('account');
            Route::post('/', [AccountController::class, 'update'])->middleware([$accounts, 'admin_step_up', 'second_approver:credential_change'])->name('update');
            Route::post('keys', [AccountController::class, 'keys'])->middleware([EnsureLogisticsRight::for(LogisticsRight::Secrets), 'admin_step_up', 'second_approver:credential_change'])->name('keys');
            Route::post('contract', [AccountController::class, 'contract'])->middleware($accounts)->name('contract');
            Route::post('turn', [AccountController::class, 'turn'])->middleware($switches)->name('turn');
            Route::post('check', [AccountController::class, 'check'])->middleware([$accounts, 'throttle:6,1,who-ships-check'])->name('check');
            // To stop is never made to wait for a password or a second person.
            Route::post('stop', [AccountController::class, 'stop'])->middleware($accounts)->name('stop');
            Route::post('go-on', [AccountController::class, 'goOn'])->middleware($switches)->name('go-on');
            Route::get('work', [WorkController::class, 'show'])->name('work');
            Route::post('work/roles', [WorkController::class, 'roles'])->middleware($switches)->name('work.roles');
            Route::post('work/prove', [WorkController::class, 'proveRole'])->middleware($accounts)->name('work.prove');
            Route::post('work/operations', [WorkController::class, 'operations'])->middleware($switches)->name('work.operations');
            Route::get('roads', [RoadsController::class, 'show'])->name('roads');
            Route::post('roads', [RoadsController::class, 'write'])->middleware($accounts)->name('roads.write');
            Route::post('roads/choose', [RoadsController::class, 'choose'])->middleware($switches)->name('roads.choose');
            // What Bosta or Flextock keeps for the account. Whatever asks the company is a POST with a limit of its own.
            Route::get('kept', [KeptByTheCompanyController::class, 'show'])->name('kept');
            Route::post('kept/places', [KeptByTheCompanyController::class, 'places'])->middleware([$accounts, 'throttle:6,1,kept-places'])->name('kept.places');
            Route::post('kept/goods', [KeptByTheCompanyController::class, 'goods'])->middleware([$accounts, 'throttle:6,1,kept-goods'])->name('kept.goods');
            Route::post('kept/goods/pair', [KeptByTheCompanyController::class, 'pair'])->middleware($accounts)->name('kept.goods.pair');
            Route::post('kept/goods/make', [KeptByTheCompanyController::class, 'make'])->middleware([$accounts, 'throttle:30,1,kept-goods-make'])->name('kept.goods.make');
            Route::post('kept/goods/{good}', [KeptByTheCompanyController::class, 'decide'])->whereNumber('good')->middleware($accounts)->name('kept.goods.decide');
            Route::post('kept/stock', [KeptByTheCompanyController::class, 'stock'])->middleware([$accounts, 'throttle:6,1,kept-stock'])->name('kept.stock');
            Route::post('kept/pickup-places', [KeptByTheCompanyController::class, 'pickupPlaces'])->middleware([$books, 'throttle:6,1,kept-pickup-places'])->name('kept.pickup-places');
            Route::post('kept/courier', [KeptByTheCompanyController::class, 'courier'])->middleware([$books, 'throttle:10,1,kept-courier'])->name('kept.courier');
            Route::post('kept/courier/{pickup}', [KeptByTheCompanyController::class, 'lookForTheCourier'])->whereNumber('pickup')->middleware([$books, 'throttle:20,1,kept-courier-look'])->name('kept.courier.look');
            Route::post('kept/courier/{pickup}/call-off', [KeptByTheCompanyController::class, 'callOff'])->whereNumber('pickup')->middleware([EnsureLogisticsRight::for(LogisticsRight::Cancel), 'throttle:20,1,kept-courier-off'])->name('kept.courier.call-off');
            // A parcel somebody booked on Bosta's or Flextock's own page is followed here and never booked again.
            Route::get('booked', [BookedThereController::class, 'show'])->name('booked');
            Route::post('booked', [BookedThereController::class, 'follow'])->middleware([$books, 'throttle:20,1,booked-there', 'admin_step_up', 'second_approver:stock_release'])->name('booked.follow');
            Route::post('booked/{fulfillment}/code', [BookedThereController::class, 'code'])->whereNumber('fulfillment')->middleware([$books, 'throttle:20,1,booked-there-code'])->name('booked.code');
            // What Aramex or Mylerz needs written here: the words of the agreement, and the places its parcels leave from.
            Route::get('needs', [NeedsController::class, 'show'])->name('needs');
            Route::post('needs/terms', [NeedsController::class, 'terms'])->middleware([$accounts, 'admin_step_up', 'second_approver:credential_change'])->name('needs.terms');
            Route::post('needs/places/{code?}', [NeedsController::class, 'place'])->where('code', '[A-Za-z0-9_-]{1,40}')->middleware([$accounts, 'admin_step_up', 'second_approver:credential_change'])->name('needs.place');
            // The visits of Aramex's courier, and the parcels whose price went up before they left.
            Route::get('courier', [CourierController::class, 'show'])->name('courier');
            Route::post('courier', [CourierController::class, 'ask'])->middleware([$books, 'throttle:10,1,courier-ask'])->name('courier.ask');
            Route::post('courier/{visit}/look', [CourierController::class, 'look'])->whereNumber('visit')->middleware([$books, 'throttle:20,1,courier-look'])->name('courier.look');
            Route::post('courier/{visit}/not-asked', [CourierController::class, 'notAsked'])->whereNumber('visit')->middleware($books)->name('courier.not-asked');
            Route::post('courier/{visit}/call-off', [CourierController::class, 'callOff'])->whereNumber('visit')->middleware([EnsureLogisticsRight::for(LogisticsRight::Cancel), 'throttle:20,1,courier-off'])->name('courier.call-off');
            Route::post('courier/prices/{parcel}', [CourierController::class, 'takePrice'])->whereNumber('parcel')->middleware($books)->name('courier.price');
            // What a further account of M5AZN supplies, and how it comes into the shop.
            Route::get('goods', [SuppliedGoodsController::class, 'show'])->name('goods');
            Route::post('goods/read/{list}', [SuppliedGoodsController::class, 'read'])->whereIn('list', SuppliedGoodsController::LISTS)->middleware([$accounts, 'throttle:6,1,goods-read'])->name('goods.read');
            Route::post('goods/take', [SuppliedGoodsController::class, 'takeAll'])->middleware([$accounts, 'throttle:6,1,goods-take'])->name('goods.take-all');
            Route::post('goods/take/{item}', [SuppliedGoodsController::class, 'take'])->whereNumber('item')->middleware($accounts)->name('goods.take');
            Route::get('goods/ways', [SuppliedGoodsController::class, 'ways'])->name('goods.ways');
            Route::post('goods/ways', [SuppliedGoodsController::class, 'saveWays'])->middleware([$accounts, 'admin_step_up'])->name('goods.ways.save');
            Route::post('goods/maps/{map}/sample', [SuppliedGoodsController::class, 'sample'])->middleware([$accounts, 'throttle:10,1,goods-sample'])->name('goods.maps.sample');
            Route::post('goods/maps/{map}', [SuppliedGoodsController::class, 'saveMap'])->middleware([$accounts, 'throttle:10,1,goods-map'])->name('goods.maps.save');
            // The files a person carries to Mylerz and back. The one that goes out holds addresses, so it is asked for with the right to book.
            Route::get('files', [FilesByHandController::class, 'show'])->name('files');
            Route::post('files/waiting', [FilesByHandController::class, 'waiting'])->middleware([$books, 'throttle:20,1,files-waiting'])->name('files.waiting');
            Route::post('files/empty/{kind}', [FilesByHandController::class, 'empty'])->whereIn('kind', FilesByHandController::KINDS)->middleware([$books, 'throttle:20,1,files-empty'])->name('files.empty');
            Route::post('files/look/{kind}', [FilesByHandController::class, 'look'])->whereIn('kind', FilesByHandController::KINDS)->middleware([$books, 'throttle:20,1,files-look'])->name('files.look');
            Route::get('files/{file}', [FilesByHandController::class, 'file'])->whereNumber('file')->name('files.file');
            Route::post('files/{file}/take', [FilesByHandController::class, 'take'])->whereNumber('file')->middleware($books)->name('files.take');
        });
    });

    // OTO: several accounts to a shop, so its pages name the account. What asks OTO something is a POST with a limit of its own.
    Route::group(['prefix' => 'oto', 'as' => 'oto.'], function () {
        Route::get('/', [OtoAccountController::class, 'index'])->name('index');
        Route::post('/', [OtoAccountController::class, 'store'])->middleware(['admin_step_up', 'second_approver:credential_change'])->name('store');
        Route::get('orders/{order}/parcel', [OtoParcelController::class, 'prepare'])->whereNumber('order')->name('parcels.prepare');
        Route::post('orders/{order}/parcel/preview', [OtoParcelController::class, 'preview'])->whereNumber('order')->middleware('throttle:20,1,oto-preview')->name('parcels.preview');
        Route::post('orders/{order}/parcel', [OtoParcelController::class, 'make'])->whereNumber('order')->middleware('throttle:20,1,oto-make')->name('parcels.make');
        Route::post('parcels/{id}/accept-price', [OtoParcelController::class, 'acceptPrice'])->whereNumber('id')->name('parcels.accept-price');
        Route::post('parcels/{id}/offers', [OtoParcelController::class, 'offers'])->whereNumber('id')->middleware('throttle:10,1,oto-offers')->name('parcels.offers');
        Route::post('parcels/{id}/book-again', [OtoParcelController::class, 'bookAgain'])->whereNumber('id')->middleware(['throttle:10,1,oto-book', 'admin_step_up', 'second_approver:stock_release'])->name('parcels.book-again');
        Route::post('parcels/{id}/returns', [OtoParcelController::class, 'bringBack'])->whereNumber('id')->middleware(['throttle:10,1,oto-return', 'admin_step_up', 'second_approver:stock_release'])->name('parcels.returns');
        Route::post('parcels/{id}/returns/{return}/not-made', [OtoParcelController::class, 'returnNotMade'])->whereNumber(['id', 'return'])->middleware('admin_step_up')->name('parcels.returns.not-made');

        Route::get('{account}/{tab?}', [OtoAccountController::class, 'show'])->whereNumber('account')->whereIn('tab', OtoPanel::TABS)->name('show');
        Route::post('{account}', [OtoAccountController::class, 'update'])->whereNumber('account')->middleware(['admin_step_up', 'second_approver:credential_change'])->name('update');
        Route::post('{account}/check', [OtoAccountController::class, 'check'])->whereNumber('account')->middleware('throttle:10,1,oto-check')->name('check');
        Route::post('{account}/places/read', [OtoAccountController::class, 'readPlaces'])->whereNumber('account')->middleware('throttle:6,1,oto-places')->name('places.read');
        Route::post('{account}/places', [OtoAccountController::class, 'savePlaces'])->whereNumber('account')->name('places.save');
        Route::post('{account}/cities/read', [OtoAccountController::class, 'readCities'])->whereNumber('account')->middleware('throttle:6,1,oto-cities')->name('cities.read');
        Route::post('{account}/rules', [OtoAccountController::class, 'addRule'])->whereNumber('account')->name('rules.add');
        Route::post('{account}/rules/{rule}/remove', [OtoAccountController::class, 'removeRule'])->whereNumber(['account', 'rule'])->name('rules.remove');
        Route::post('{account}/goods', [OtoAccountController::class, 'saveGoods'])->whereNumber('account')->name('goods.save');
        Route::post('{account}/labels', [OtoAccountController::class, 'labels'])->whereNumber('account')->middleware('throttle:6,1,oto-labels')->name('labels');
    });

    // The places of the carriers and ours, in every scope that is worked with. Nothing here calls a carrier: a list is read by the background job.
    Route::middleware(OnlyWhileThePlacesAreWorkedWith::class)->prefix('places')->as('places.')->group(function () {
        Route::get('{tab?}', [CarrierPlacesController::class, 'index'])->whereIn('tab', CarrierPlacesController::TABS)->name('index');
        Route::get('ours/search', [CarrierPlacesController::class, 'search'])->name('search');
        Route::post('scopes', [CarrierPlacesController::class, 'open'])->name('open');
        Route::post('scopes/{scope}/close', [CarrierPlacesController::class, 'close'])->whereNumber('scope')->name('close');
        Route::post('scopes/{scope}/read', [CarrierPlacesController::class, 'read'])->whereNumber('scope')->middleware('throttle:6,1,carrier-places-read')->name('read');
        Route::post('scopes/{scope}/decide', [CarrierPlacesController::class, 'decide'])->whereNumber('scope')->middleware('throttle:60,1,carrier-places-decide')->name('decide');
        Route::post('scopes/{scope}/file', [CarrierPlacesFileController::class, 'upload'])->whereNumber('scope')->middleware('throttle:6,1,carrier-places-file')->name('file.upload');
        Route::get('scopes/{scope}/file/{mark}', [CarrierPlacesFileController::class, 'columns'])->whereNumber('scope')->where('mark', '[a-z0-9]{32}')->name('file.columns');
        Route::post('scopes/{scope}/file/{mark}', [CarrierPlacesFileController::class, 'take'])->whereNumber('scope')->where('mark', '[a-z0-9]{32}')->name('file.take');
    });

    // The goods, the stock and the money of an account of a carrier that can hold or tell them (config/carrier_desks.php). What asks the carrier is limited.
    Route::prefix('desk/{carrier}')->as('desk.')->where(['carrier' => '[a-z0-9-]+'])->group(function () {
        Route::get('places', [CarrierStockPlacesController::class, 'index'])->name('places');
        Route::post('places', [CarrierStockPlacesController::class, 'save'])->name('places.save');
        Route::post('switches', [CarrierStockPlacesController::class, 'switches'])->middleware('admin_step_up')->name('switches');
        Route::post('clearances', [CarrierStockPlacesController::class, 'clear'])->middleware('admin_step_up')->name('clearances');
        Route::post('clearances/{clearance}/withdraw', [CarrierStockPlacesController::class, 'withdraw'])->whereNumber('clearance')->name('clearances.withdraw');
        Route::post('places/{place}/proof', [CarrierStockPlacesController::class, 'prove'])->whereNumber('place')->name('places.prove');
        Route::post('places/{place}/owner', [CarrierStockPlacesController::class, 'owner'])->whereNumber('place')->name('places.owner');

        Route::get('goods', [CarrierGoodsController::class, 'index'])->name('goods');
        Route::post('goods/read', [CarrierGoodsController::class, 'read'])->middleware('throttle:6,1,desk-goods-read')->name('goods.read');
        Route::post('goods/approve', [CarrierGoodsController::class, 'approve'])->name('goods.approve');
        Route::post('goods/make', [CarrierGoodsController::class, 'make'])->middleware('throttle:30,1,desk-goods-make')->name('goods.make');
        Route::post('goods/box', [CarrierGoodsController::class, 'box'])->middleware('throttle:30,1,desk-goods-box')->name('goods.box');
        Route::post('goods/unit', [CarrierGoodsController::class, 'unit'])->name('goods.unit');
        Route::post('goods/{good}/refuse', [CarrierGoodsController::class, 'refuse'])->whereNumber('good')->name('goods.refuse');

        Route::get('stock', [CarrierStockController::class, 'index'])->name('stock');
        Route::post('stock/compare', [CarrierStockController::class, 'compare'])->middleware('throttle:6,1,desk-stock-compare')->name('stock.compare');
        Route::post('stock/branches', [CarrierStockController::class, 'branches'])->middleware('throttle:30,1,desk-stock-branches')->name('stock.branches');
        Route::prefix('stock/{place}')->whereNumber('place')->group(function () {
            Route::post('read', [CarrierStockController::class, 'read'])->middleware('throttle:6,1,desk-stock-read')->name('stock.read');
            Route::post('tell', [CarrierStockController::class, 'tell'])->middleware('throttle:30,1,desk-stock-tell')->name('stock.tell');
            Route::post('settle/{write}', [CarrierStockController::class, 'settle'])->whereNumber('write')->name('stock.settle');
            Route::post('send', [CarrierStockController::class, 'send'])->middleware('throttle:10,1,desk-stock-send')->name('stock.send');
            Route::post('arrived/{sending}', [CarrierStockController::class, 'arrived'])->whereNumber('sending')->name('stock.arrived');
            Route::post('unfit-left', [CarrierStockController::class, 'unfitLeft'])->name('stock.unfit-left');
            Route::post('waiting', [CarrierStockController::class, 'waiting'])->middleware('throttle:20,1,desk-stock-waiting')->name('stock.waiting');
            Route::post('packed', [CarrierStockController::class, 'packed'])->middleware('throttle:60,1,desk-stock-packed')->name('stock.packed');
            Route::post('promise', [CarrierStockController::class, 'promise'])->name('stock.promise');
        });

        Route::get('statements', [CarrierStatementsController::class, 'index'])->name('statements');
        Route::post('statements', [CarrierStatementsController::class, 'bring'])->middleware('throttle:20,1,desk-statements')->name('statements.bring');
        Route::get('statements/{statement}', [CarrierStatementsController::class, 'show'])->whereNumber('statement')->name('statements.show');
        Route::post('statements/{statement}/take', [CarrierStatementsController::class, 'take'])->whereNumber('statement')->name('statements.take');
        Route::post('statements/{statement}/take-back', [CarrierStatementsController::class, 'takeBack'])->whereNumber('statement')->middleware('admin_step_up')->name('statements.take-back');
        Route::post('statements/{statement}/throw-away', [CarrierStatementsController::class, 'throwAway'])->whereNumber('statement')->name('statements.throw-away');
        Route::post('statements/parcels/{parcel}/close', [CarrierStatementsController::class, 'close'])->whereNumber('parcel')->name('statements.close');

        Route::get('money', [CarrierMoneyController::class, 'index'])->name('money');
        Route::post('money/read', [CarrierMoneyController::class, 'read'])->middleware('throttle:6,1,desk-money-read')->name('money.read');
        Route::post('money/expected', [CarrierMoneyController::class, 'expected'])->middleware('throttle:30,1,desk-money-expected')->name('money.expected');
        Route::post('money/{movement}/bank', [CarrierMoneyController::class, 'bank'])->whereNumber('movement')->name('money.bank');
        Route::post('money/{movement}/close', [CarrierMoneyController::class, 'close'])->whereNumber('movement')->name('money.close');
    });

    Route::get('{provider}', [IntegrationCenterController::class, 'show'])->whereIn('provider', ['m5azn', 'torod-point'])->name('show');
    // A provider's credentials, and the secret its webhooks are signed with: each write asks again like every credential write of the panel (G-14).
    Route::post('{provider}', [IntegrationCenterController::class, 'update'])->whereIn('provider', ['m5azn', 'torod-point'])
        ->middleware(['admin_step_up', 'second_approver:credential_change'])->name('update');
    Route::post('{provider}/test', [IntegrationCenterController::class, 'test'])->whereIn('provider', ['m5azn', 'torod-point'])->middleware('throttle:10,1')->name('test');
    Route::post('{provider}/webhook-secret', [IntegrationCenterController::class, 'rotateSecret'])->whereIn('provider', ['m5azn', 'torod-point'])
        ->middleware(['admin_step_up', 'second_approver:credential_change'])->name('rotate-secret');
    Route::post('{provider}/sync/{task}', [IntegrationCenterController::class, 'sync'])->whereIn('provider', ['m5azn', 'torod-point'])->middleware('throttle:6,1')->name('sync');
    // Read-only questions to the provider (products, order list, stock): each run asks about ten things, so a few runs a minute is plenty.
    Route::post('{provider}/verification', [LiveVerificationController::class, 'run'])->whereIn('provider', ['m5azn', 'torod-point'])->middleware('throttle:3,1')->name('verification.run');
    Route::get('{provider}/verification/{run}', [LiveVerificationController::class, 'download'])->whereIn('provider', ['m5azn', 'torod-point'])->where('run', '[A-Za-z0-9_]+')->name('verification.download');
    Route::post('{provider}/field-map/{capability}/sample', [IntegrationCenterController::class, 'fieldMapSample'])->whereIn('provider', ['m5azn', 'torod-point'])->middleware('throttle:10,1')->name('field-map.sample');
    Route::post('{provider}/field-map/{capability}', [IntegrationCenterController::class, 'fieldMapSave'])->whereIn('provider', ['m5azn', 'torod-point'])->name('field-map.save');
});

/*
| Which products may reach which countries (H1-03). A separate group because it is about the CATALOGUE rather than about a provider's
| integration: the module that governs products governs this, and nothing here calls a provider. A destination with no row is refused, so
| this screen is where a refusal becomes a permission, and every write of it is audited.
*/
Route::group([
    'prefix' => 'admin/shipping',
    'as' => 'admin.shipping.',
    'middleware' => ['admin', 'actch:admin_panel', 'module:catalog'],
], function () {
    Route::get('destination-permissions', [ProductDestinationPermissionController::class, 'index'])->name('destination-permissions.index');
    Route::post('destination-permissions', [ProductDestinationPermissionController::class, 'record'])->name('destination-permissions.record');

    // Which market may sell into which country at all (H1-01), which is the question before a product's permission: it is about the SHOP's
    // right to trade there rather than about the goods. Only staff of the source market may change a pair, and every change is audited.
    Route::get('cross-border-pairs', [CrossBorderPairController::class, 'index'])->name('cross-border-pairs.index');
    Route::post('cross-border-pairs', [CrossBorderPairController::class, 'record'])->name('cross-border-pairs.record');
});

/*
| What a cross-border route COSTS (H1-07). Its own group for three reasons. The module is the one that governs the shipping methods these
| rates sit beside rather than the catalogue, because a rate is a commercial figure about carriage and not a permission about goods. The
| screen is behind a closed switch of its own -- `gcc.shipping.cross_border_rates.screen`, off as the platform ships -- so every route here
| answers 404 until somebody decides to open it; the separate `gcc.shipping.cross_border_rates.enabled` is what makes a rate CHARGED, and
| both ship off. And only staff of the market the goods LEAVE may price what it ships, which `CrossBorderRouteRateBook` enforces and every
| write of which is audited.
*/
Route::group([
    'prefix' => 'admin/shipping',
    'as' => 'admin.shipping.',
    // The switch comes BEFORE the permission, deliberately: "does this screen exist on this installation" is a different question from
    // "may you use it", and answering the second first would tell an employee who may not use it that it is there.
    'middleware' => ['admin', OnlyWhileTheRouteRateScreenIsOpen::class, 'actch:admin_panel', 'module:business_settings'],
], function () {
    Route::get('route-rates', [CrossBorderRouteRateController::class, 'index'])->name('route-rates.index');
    Route::post('route-rates', [CrossBorderRouteRateController::class, 'record'])->name('route-rates.record');
    Route::post('route-rates/{id}/switch', [CrossBorderRouteRateController::class, 'switch'])->whereNumber('id')->name('route-rates.switch');
    Route::delete('route-rates/{id}', [CrossBorderRouteRateController::class, 'destroy'])->whereNumber('id')->name('route-rates.destroy');
});
