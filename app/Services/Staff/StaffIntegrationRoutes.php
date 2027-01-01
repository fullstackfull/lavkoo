<?php

namespace App\Services\Staff;

use App\Http\Controllers\Admin\Accounting\OdooConnectionController;
use App\Http\Controllers\Admin\Accounting\OdooMappingController;
use App\Http\Controllers\Admin\Accounting\OdooOutboxController;
use App\Http\Controllers\Admin\Accounting\OdooReconciliationController;
use App\Http\Controllers\Admin\Fulfillment\CarrierGoodsController;
use App\Http\Controllers\Admin\Fulfillment\CarrierMoneyController;
use App\Http\Controllers\Admin\Fulfillment\CarrierPlacesController;
use App\Http\Controllers\Admin\Fulfillment\CarrierPlacesFileController;
use App\Http\Controllers\Admin\Fulfillment\CarrierStockController;
use App\Http\Controllers\Admin\Fulfillment\CarrierStockPlacesController;
use App\Http\Controllers\Admin\Fulfillment\IntegrationCenterController;
use App\Http\Controllers\Admin\Fulfillment\LiveVerificationController;
use App\Http\Controllers\Admin\Fulfillment\M5aznProductsController;
use App\Http\Controllers\Admin\Fulfillment\OtoAccountController;
use App\Http\Controllers\Admin\Fulfillment\OtoParcelController;
use App\Http\Controllers\Admin\Fulfillment\ProviderFulfillmentController;
use App\Http\Controllers\Admin\Fulfillment\TorodMatchingController;
use App\Http\Controllers\Admin\Fulfillment\WhoShips\AccountController;
use App\Http\Controllers\Admin\Fulfillment\WhoShips\CompaniesController;
use App\Http\Controllers\Admin\Fulfillment\WhoShips\BookedThereController;
use App\Http\Controllers\Admin\Fulfillment\WhoShips\CourierController;
use App\Http\Controllers\Admin\Fulfillment\WhoShips\FilesByHandController;
use App\Http\Controllers\Admin\Fulfillment\WhoShips\KeptByTheCompanyController;
use App\Http\Controllers\Admin\Fulfillment\WhoShips\NeedsController;
use App\Http\Controllers\Admin\Fulfillment\WhoShips\RoadsController;
use App\Http\Controllers\Admin\Fulfillment\CarrierStatementsController;
use App\Http\Controllers\Admin\Fulfillment\ParcelStepsController;
use App\Http\Controllers\Admin\Fulfillment\WhereGoodsStandController;
use App\Http\Controllers\Admin\Fulfillment\WhoShips\ReportController;
use App\Http\Controllers\Admin\Fulfillment\WhoShips\ParcelsOfAnOrderController;
use App\Http\Controllers\Admin\Fulfillment\WhoShips\RulesController;
use App\Http\Controllers\Admin\Fulfillment\WhoShips\SuppliedGoodsController;
use App\Http\Controllers\Admin\Fulfillment\WhoShips\TryAnOrderController;
use App\Http\Controllers\Admin\Fulfillment\WhoShips\WarehousesController;
use App\Http\Controllers\Admin\Fulfillment\WhoShips\WorkController;
use App\Http\Controllers\Admin\Accounting\OdooTaxFileController;
use App\Http\Controllers\Admin\Accounting\OdooTaxReportController;
use App\Http\Controllers\Admin\Accounting\OdooTaxRuleController;
use App\Http\Controllers\Admin\Accounting\OdooTaxSourcesController;
use App\Http\Controllers\Admin\Accounting\OdooTaxWhoController;
use App\Http\Controllers\Admin\Accounting\OdooTradeController;
use App\Http\Controllers\Admin\Fulfillment\WhoBringsItBackController;
use App\Http\Controllers\Admin\Fulfillment\WishesOfAParcelController;
use App\Http\Controllers\Admin\Odoo\Documents\DocumentChoiceController;
use App\Http\Controllers\Admin\Odoo\Documents\OdooDocumentController;
use App\Http\Controllers\Admin\Odoo\StockAndOrders\SaleSettingsController;
use App\Http\Controllers\Admin\Odoo\StockAndOrders\SetAsideController;
use App\Http\Controllers\Admin\Odoo\StockAndOrders\ShelfController;
use App\Http\Controllers\Admin\MyFatoorah\SettingsController as MyFatoorahSettingsController;
use App\Http\Controllers\Admin\Odoo\CentreController as OdooCentreController;
use App\Http\Controllers\Admin\Odoo\ConnectionController as OdooShopConnectionController;
use App\Http\Controllers\Admin\Odoo\StreamController as OdooStreamController;
use App\Http\Controllers\Admin\Odoo\TieController as OdooTieController;
use App\Http\Controllers\Admin\Odoo\WaitingController as OdooWaitingController;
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
use App\Http\Controllers\Admin\ThirdParty\DeliverySyriaController;
use App\Models\Odoo\TradeQuestion;
use App\Models\SalesChannelAccount;
use App\Services\Fulfillment\AccountOfThePage;
use App\Services\Fulfillment\Centre\MarketOfAnAccount;
use App\Services\Fulfillment\Depots\DeskOfThePage;
use App\Services\SalesChannels\Attention\AttentionRegistry;
use App\Services\SalesChannels\Support\ChannelAccountCountry;
use App\Services\Storefront\LegalEntityRegistry;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The INTEGRATION screens of slice 6 that a staff country scope covers (GCC-14c; G-08, G-09): the sales channels (the channel listings, our
 * products put on a channel, the stock a channel holds, the unified orders, the routing rules and everything that calls a marketplace), the
 * fulfilment providers (the provider shipments, M5azn's catalogue, the Torod point-of-sale matching) and the payment-gateway monitor.
 *
 * `ScopeIntegrationsToStaffCountries` reads the rule of the action for an employee who is restricted to some countries, and a route with NO
 * rule is REFUSED to that employee rather than let through. The operational costs are the other half of the slice and are
 * `StaffCostRoutes`.
 *
 * What is different here from the five slices before it, and what made the slice wait: these screens use ROUTE MODEL BINDING
 * (`SalesChannelAccount $account`, `ChannelListingDraft $draft`, `InventoryLocation $location`, `FulfillmentRoutingRule $rule`), and
 * `SubstituteBindings` runs in the `web` group BEFORE a controller's own middleware -- so `$request->route('account')` hands back the MODEL.
 * `StaffRouteIds::one()` now reads a bound model's key, which is the whole of the enabling change.
 *
 * Which thing carries the market is not the same on every screen, and the product is the WRONG answer on the ones that look most like it:
 *
 *  - a CHANNEL LISTING belongs to its ACCOUNT, not to the product it points at. `sales_channel_product_mappings.product_id` is nullable and
 *    is null for exactly the rows the screen exists for -- an unlinked listing waiting for somebody to say which of our products it is -- so
 *    a product rule would hide the whole job from every restricted employee. An account sells in one market (`ChannelAccountCountry`), and
 *    one whose settings name no country belongs to no market and is refused, the answer an order with no line gets;
 *  - LINKING a listing to a product is judged by BOTH: the listing's account and the posted product. That is the real security property of
 *    this screen -- a Kuwait employee must not be able to attach a Saudi product to a Kuwait channel listing and start publishing its price
 *    and stock to a marketplace;
 *  - a CHANNEL ORDER (`external_order_mappings`) belongs to its account too: its `order_id` is nullable until we take responsibility for
 *    fulfilling it, so the account is the key it always has;
 *  - a LISTING DRAFT (`channel_listing_drafts.product_id`, not nullable) is one of OUR products going out, so it follows the product;
 *  - a PROVIDER SHIPMENT (`provider_fulfillments.order_id`) is a shipment of an order, so it follows the order, as slice 5's fulfilments do;
 *  - a WAREHOUSE is judged by its own market (`inventory_locations.storefront_country`), which is what `coversEveryInventoryLocation()` was
 *    built for in slice 5 and had no caller for until here;
 *  - a ROUTING RULE is judged by the product or the country it names, and a rule that names neither decides for every market, so it stays on
 *    the list -- it has no market to be hidden by -- and every write of it is refused. That is the rule a global commission rule follows;
 *  - a CARRIER'S ACCOUNT is judged by the country it is the account of (g:342), which is what the page's address names (`AccountOfThePage`): its
 *    credentials, its webhook secret, its field maps, its syncs, its verification runs and its own lists belong to that country's company. The
 *    PLATFORM-WIDE account serves every country that has none of its own, so neither its settings nor its lists are a restricted employee's: one
 *    market's employee would be changing what the parcels of the others go out on, and which of their products and cities are matched to what.
 *  - ODOO is judged by the COMPANY whose books a request or a row names, which sells in one country. Its own comment below says how.
 *
 * Several screens are settled by a REFUSAL (`unavailable`, the vocabulary slices 3, 4 and 5 use), each for a reason that is a fact about
 * the data and not a preference:
 *
 *  - the PAYMENT-GATEWAY MONITOR (MyFatoorah) lists payment ATTEMPTS, and an attempt names a `payment_request_id` and not an order -- the
 *    order does not exist yet when the attempt is made. So no attempt can be told apart by market, while the actions on that screen
 *    REFUND money and re-run webhooks. Every action is refused to a restricted employee rather than letting an employee of one market take
 *    money back on another market's payment;
 *  - the PROVIDER API LOGS page lists the traffic of every account of every carrier at once.
 */
final class StaffIntegrationRoutes
{
    /** @var array<class-string, array<string, list<string>>> */
    private const RULES = [
        // The hub and the account pages themselves (H2-06): what slice 6 narrowed first was the rows OF an account -- the listings, the
        // orders, the operations -- while the accounts were listed and edited by every employee of every market. The list is narrowed by
        // the model scope; each page and each switch is judged by the account it names, and what opens or changes one also by the market
        // the account would then sell in, because a form that names another market hands the account to it.
        ChannelHubController::class => [
            'index' => ['list'],
        ],
        ChannelAccountController::class => [
            'create' => ['none'],
            'store' => ['account.posted'],
            'show' => ['account.route:account'],
            'update' => ['account.route:account', 'account.posted'],
            'toggle' => ['account.route:account'],
            'capability' => ['account.route:account'],
            'approval' => ['account.route:account'],
            'writes' => ['account.route:account'],
            'dryRun' => ['account.route:account'],
        ],
        // The channel listings the marketplaces sent us, and the one screen where our product is chosen for one.
        ChannelProductController::class => [
            'index' => ['list'],
            'productSearch' => ['list'],
            'link' => ['listing.route:mapping', 'product.input:product_id'],
            'acceptSuggestion' => ['listing.route:mapping'],
            'ignore' => ['listing.route:mapping'],
            'unignore' => ['listing.route:mapping'],
            'settings' => ['listing.route:mapping'],
            'fulfilmentMode' => ['listing.route:mapping'],
        ],
        // Putting one of OUR products on a channel: the product and the account at the start, the draft from then on.
        ChannelListingController::class => [
            'show' => ['product.route:product'],
            'draft' => ['product.route:product', 'account.route:account'],
            'clearance' => ['draft.route:draft'],
            'withdraw' => ['draft.route:draft'],
            'check' => ['draft.route:draft'],
            'identify' => ['draft.route:draft'],
            'chooseCatalogItem' => ['draft.route:draft'],
            'follow' => ['draft.route:draft'],
            'publish' => ['draft.route:draft'],
        ],
        // The stock a channel holds, by warehouse.
        ChannelInventoryController::class => [
            'index' => ['list'],
            'channels' => ['location.route:location'],
        ],
        // The unified orders of every channel.
        ChannelOrderController::class => [
            'index' => ['list'],
            'show' => ['channel_order.route:mapping'],
            'route' => ['channel_order.route:mapping'],
            'dispatchToProvider' => ['channel_order.route:mapping'],
            'linkShipment' => ['channel_order.route:mapping'],
            'unlinkShipment' => ['channel_order.route:mapping'],
            'notify' => ['channel_order.route:mapping'],
        ],
        // The routing rules. Only a rule that names a product or a country belongs to a market.
        ChannelRoutingController::class => [
            'index' => ['none'],
            'store' => ['routing_rule.posted'],
            'update' => ['routing_rule.route:rule', 'routing_rule.posted'],
            'toggle' => ['routing_rule.route:rule'],
        ],
        // The taxonomy map. A row names the market it is for, so it is judged by that market; one that names NONE says what every
        // market's listings are sent as, which is not a thing one market's employee decides -- the rule a global routing rule follows.
        // The list is not narrowed, like the routing rules list beside it: a mapping is nobody's personal data and the writes are what
        // this scope is here for.
        ChannelTaxonomyController::class => [
            'index' => ['none'],
            'store' => ['taxonomy_mapping.posted'],
            'forget' => ['taxonomy_mapping.route:mapping'],
        ],
        // Everything that CALLS a marketplace: each one is an account's connection, so each is judged by the account's market.
        ChannelAccountOperationsController::class => [
            'test' => ['account.route:account'],
            'sync' => ['account.route:account'],
            'publish' => ['account.route:account'],
            'webhook' => ['account.route:account'],
            'listWebhooks' => ['account.route:account'],
            'lookup' => ['account.route:account'],
            'productTypes' => ['account.route:account'],
            'addGroupMembers' => ['account.route:account'],
        ],
        // What waits for a person across every integration. The list and its counts are narrowed where they are read (AttentionCollector),
        // and an action -- it writes a review, and puts stock work back -- is judged by the account or the company the row itself names. A
        // row that names neither is no market's, so no restricted employee acts on it.
        ChannelAttentionController::class => [
            'index' => ['list'],
            'act' => ['attention_row.route:id'],
        ],
        // What was said to the channels and by them: the calls and the events of an account, narrowed by the model scope.
        ChannelLogController::class => [
            'index' => ['list'],
        ],
        // The shipments a fulfilment provider is carrying for us: each is a shipment of one order.
        ProviderFulfillmentController::class => [
            'index' => ['list:' . StaffCountryScope::SUBJECT_PROVIDER_FULFILLMENTS],
            'show' => ['fulfillment.route:id'],
            'action' => ['fulfillment.route:id'],
            'label' => ['fulfillment.route:id'],
            'logs' => ['unavailable'],
        ],
        // Who ships for whom. The list is narrowed where it is read (CompaniesOfTheShop); an account is of the market it says it serves, and a form that would
        // move it to another is judged by both.
        CompaniesController::class => [
            'index' => ['list'],
            'store' => ['shipping_account'],
        ],
        AccountController::class => [
            'show' => ['shipping_account'],
            'update' => ['shipping_account'],
            'keys' => ['shipping_account'],
            'contract' => ['shipping_account'],
            'turn' => ['shipping_account'],
            'check' => ['shipping_account'],
            'stop' => ['shipping_account'],
            'goOn' => ['shipping_account'],
        ],
        WorkController::class => [
            'show' => ['shipping_account'],
            'roles' => ['shipping_account'],
            'proveRole' => ['shipping_account'],
            'operations' => ['shipping_account'],
        ],
        RoadsController::class => [
            'show' => ['shipping_account'],
            'write' => ['shipping_account'],
            'choose' => ['shipping_account'],
        ],
        KeptByTheCompanyController::class => [
            'show' => ['shipping_account'],
            'places' => ['shipping_account'],
            'goods' => ['shipping_account'],
            'decide' => ['shipping_account'],
            'pair' => ['shipping_account'],
            'make' => ['shipping_account'],
            'stock' => ['shipping_account'],
            'pickupPlaces' => ['shipping_account'],
            'courier' => ['shipping_account'],
            'lookForTheCourier' => ['shipping_account'],
            'callOff' => ['shipping_account'],
        ],
        NeedsController::class => [
            'show' => ['shipping_account'],
            'terms' => ['shipping_account'],
            'place' => ['shipping_account'],
        ],
        CourierController::class => [
            'show' => ['shipping_account'],
            'ask' => ['shipping_account'],
            'look' => ['shipping_account'],
            'notAsked' => ['shipping_account'],
            'callOff' => ['shipping_account'],
            'takePrice' => ['shipping_account'],
        ],
        FilesByHandController::class => [
            'show' => ['shipping_account'],
            'waiting' => ['shipping_account'],
            'empty' => ['shipping_account'],
            'look' => ['shipping_account'],
            'file' => ['shipping_account'],
            'take' => ['shipping_account'],
        ],
        SuppliedGoodsController::class => [
            'show' => ['shipping_account'],
            'read' => ['shipping_account'],
            'take' => ['shipping_account'],
            'takeAll' => ['shipping_account'],
            'ways' => ['shipping_account'],
            'saveWays' => ['shipping_account'],
            'sample' => ['shipping_account'],
            'saveMap' => ['shipping_account'],
        ],
        // One set of rules for every market of the shop, so they are nobody's who is restricted to some.
        WarehousesController::class => [
            'show' => ['unavailable'],
            'choose' => ['unavailable'],
            'share' => ['unavailable'],
        ],
        RulesController::class => [
            'index' => ['unavailable'],
            'edit' => ['unavailable'],
            'read' => ['unavailable'],
            'put' => ['unavailable'],
            'takeOut' => ['unavailable'],
            'throwAway' => ['unavailable'],
            'effect' => ['unavailable'],
            'putIntoForce' => ['unavailable'],
            'turn' => ['unavailable'],
            'goBack' => ['unavailable'],
            'choices' => ['unavailable'],
        ],
        WhoBringsItBackController::class => [
            'choose' => ['fulfillment.route:id'],
        ],
        BookedThereController::class => [
            'show' => ['shipping_account'],
            'follow' => ['shipping_account'],
            'code' => ['shipping_account'],
        ],
        WishesOfAParcelController::class => [
            'write' => ['fulfillment.route:id'],
            'make' => ['order.route:order'],
        ],
        ParcelsOfAnOrderController::class => [
            'show' => ['order.route:order'],
            'ask' => ['order.route:order'],
            'choose' => ['order.route:order'],
        ],
        // One market at a time, and only one that is the employee's.
        ReportController::class => [
            'show' => ['list'],
        ],
        ParcelStepsController::class => [
            'ask' => ['fulfillment.route:id'],
            'settle' => ['fulfillment.route:id'],
            'look' => ['fulfillment.route:id'],
        ],
        // It adds the units of every warehouse together, whichever market each serves.
        WhereGoodsStandController::class => [
            'index' => ['unavailable'],
            'save' => ['unavailable'],
        ],
        // The statements of one account at the desk; the page finds no statement and no parcel of another account.
        CarrierStatementsController::class => [
            'index' => ['carrier_desk'],
            'bring' => ['carrier_desk'],
            'show' => ['carrier_desk'],
            'take' => ['carrier_desk'],
            'takeBack' => ['carrier_desk'],
            'throwAway' => ['carrier_desk'],
            'close' => ['carrier_desk'],
        ],
        TryAnOrderController::class => [
            'show' => ['unavailable'],
        ],
        // OTO. An account of it can serve several countries and companies at once, so its settings are nobody's who is restricted to some; a parcel is of
        // one order, like every other shipment.
        OtoAccountController::class => [
            'index' => ['unavailable'],
            'store' => ['unavailable'],
            'show' => ['unavailable'],
            'update' => ['unavailable'],
            'check' => ['unavailable'],
            'readPlaces' => ['unavailable'],
            'savePlaces' => ['unavailable'],
            'readCities' => ['unavailable'],
            'addRule' => ['unavailable'],
            'removeRule' => ['unavailable'],
            'saveGoods' => ['unavailable'],
            'labels' => ['unavailable'],
        ],
        OtoParcelController::class => [
            'prepare' => ['order.route:order'],
            'preview' => ['order.route:order'],
            'make' => ['order.route:order'],
            'acceptPrice' => ['fulfillment.route:id'],
            'offers' => ['fulfillment.route:id'],
            'bookAgain' => ['fulfillment.route:id'],
            'bringBack' => ['fulfillment.route:id'],
            'returnNotMade' => ['fulfillment.route:id'],
        ],
        // The read-only checks run against a fulfilment provider, and the evidence file they leave: both are about ONE account, and the
        // file names the orders the checks tried, which are that account's (G-10, G-16; g:342).
        LiveVerificationController::class => [
            'run' => ['carrier_account'],
            'download' => ['carrier_account'],
        ],
        // The Integration Center itself: the hub that holds a carrier's ACCOUNTS, each with its credentials, its webhook secret, its field maps
        // and its syncs. The list shows an employee the accounts of the countries they work with; every page and every switch is judged by the
        // account it names, and the platform-wide one is refused to anybody who is restricted at all.
        IntegrationCenterController::class => [
            'index' => ['carrier_accounts'],
            'show' => ['carrier_account'],
            'update' => ['carrier_account'],
            'test' => ['carrier_account'],
            'rotateSecret' => ['carrier_account'],
            'sync' => ['carrier_account'],
            'fieldMapSample' => ['carrier_account'],
            'fieldMapSave' => ['carrier_account'],
            'confirmInvoiceRoundTrip' => ['carrier_account'],
            'withdrawInvoiceRoundTrip' => ['carrier_account'],
        ],
        // The Delivery Syria courier: one account with it for the whole installation -- its secret, its webhook token, its rates -- and no
        // market on any of them, so it is refused like the connections of the Integration Center and for the same reason.
        DeliverySyriaController::class => [
            'index' => ['unavailable'],
            'update' => ['unavailable'],
            'verifySync' => ['unavailable'],
        ],
        // M5azn's own catalogue: an import becomes a product of the account's country. The platform-wide account's holds the products of every
        // country that has no account of its own, and is refused like its settings are.
        M5aznProductsController::class => [
            'index' => ['carrier_account'],
            'import' => ['carrier_account'],
            'importAll' => ['carrier_account'],
        ],
        // The Torod point-of-sale matching: the same, and its city decisions are about the address catalogue of the account's country.
        TorodMatchingController::class => [
            'index' => ['carrier_account'],
            'approve' => ['carrier_account'],
            'retire' => ['carrier_account'],
            'stock' => ['carrier_account'],
            'push' => ['carrier_account'],
            'productSearch' => ['carrier_account'],
            'alias' => ['carrier_account'],
            'citySearch' => ['carrier_account'],
            'internalCitySearch' => ['carrier_account'],
            'approveCity' => ['carrier_account'],
            'rejectCity' => ['carrier_account'],
            'retireCity' => ['carrier_account'],
            'discoverCity' => ['carrier_account'],
        ],
        // The places, the goods, the stock and the money of a carrier's account: one account's, like its settings.
        CarrierStockPlacesController::class => [
            'index' => ['carrier_desk'],
            'switches' => ['carrier_desk'],
            'clear' => ['carrier_desk'],
            'withdraw' => ['carrier_desk'],
            'save' => ['carrier_desk'],
            'prove' => ['carrier_desk'],
            'owner' => ['carrier_desk'],
        ],
        CarrierGoodsController::class => [
            'index' => ['carrier_desk'],
            'read' => ['carrier_desk'],
            'approve' => ['carrier_desk'],
            'refuse' => ['carrier_desk'],
            'make' => ['carrier_desk'],
            'box' => ['carrier_desk'],
            'unit' => ['carrier_desk'],
        ],
        CarrierStockController::class => [
            'index' => ['carrier_desk'],
            'read' => ['carrier_desk'],
            'compare' => ['carrier_desk'],
            'tell' => ['carrier_desk'],
            'settle' => ['carrier_desk'],
            'send' => ['carrier_desk'],
            'arrived' => ['carrier_desk'],
            'unfitLeft' => ['carrier_desk'],
            'waiting' => ['carrier_desk'],
            'packed' => ['carrier_desk'],
            'branches' => ['carrier_desk'],
            'promise' => ['carrier_desk'],
        ],
        CarrierMoneyController::class => [
            'index' => ['carrier_desk'],
            'read' => ['carrier_desk'],
            'expected' => ['carrier_desk'],
            'bank' => ['carrier_desk'],
            'close' => ['carrier_desk'],
        ],
        // The places a carrier lists and what of ours they mean. Each scope of them names ONE country of delivery, and a decision in it reaches the places
        // of that country alone, so it is judged by that country and not by the account, which may serve several. The centre shows the scopes, the orders
        // and the log of the employee's countries (`PlacesCentre`).
        CarrierPlacesController::class => [
            'index' => ['list:' . StaffCountryScope::SUBJECT_PROVIDER_FULFILLMENTS, 'place_scope.input:scope?'],
            'search' => ['place_country.posted'],
            'open' => ['place_country.posted'],
            'close' => ['place_scope.route:scope'],
            'read' => ['place_scope.route:scope'],
            'decide' => ['place_scope.route:scope'],
        ],
        CarrierPlacesFileController::class => [
            'upload' => ['place_scope.route:scope'],
            'columns' => ['place_scope.route:scope'],
            'take' => ['place_scope.route:scope'],
        ],
        // The payment-gateway monitor: an attempt names a payment request and not an order, and the actions refund money.
        MyFatoorahSettingsController::class => [
            'index' => ['unavailable'],
            'update' => ['unavailable'],
            'testConnection' => ['unavailable'],
            'refreshMethods' => ['unavailable'],
            'reconcile' => ['unavailable'],
            'reverify' => ['unavailable'],
            'confirmNeverCreated' => ['unavailable'],
            'rerunHook' => ['unavailable'],
            'refund' => ['unavailable'],
            'markRefundExecuted' => ['unavailable'],
        ],
        // Odoo (G1-12, the fourth of the four): the cost ledger's settled figures go to a set of BOOKS, and a set of books belongs to a
        // company. So a request here is judged by the company it names -- `entity`, the parameter that chooses whose connection a screen is
        // about -- and an employee works with the books of their own countries' companies and with no others.
        //
        //  - What CHANGES something has to name the company. Naming none means the platform-wide connection, which is every company's that has
        //    none of its own, so it is refused rather than read as theirs.
        //  - A page that names none opens on the employee's own books (`OdooBooksOfTheRequest`), and is refused to one who has no company: that
        //    is every restricted employee of a platform with one company, for whom nothing here has changed.
        //  - A mapping and a queued entry are judged by the company the ROW names, because their actions receive the row alone. One that names
        //    none is the platform's own.
        //
        // The lists are narrowed by the model scope the three tables share (`StaffCountryCompanyRowScope`). An unrestricted employee reaches
        // every screen exactly as before: the middleware returns before it reads a rule when nothing narrows the request.
        OdooConnectionController::class => [
            'index' => ['company.input:entity?'],
            'settings' => ['company.input:legal_entity_id'],
            'key' => ['company.input:entity'],
            'test' => ['company.input:entity'],
        ],
        OdooMappingController::class => [
            'index' => ['list', 'company.input:entity?'],
            'read' => ['company.input:entity'],
            'store' => ['company.input:entity'],
            'approve' => ['odoo_mapping.route:mapping'],
            'unapprove' => ['odoo_mapping.route:mapping'],
            'destroy' => ['odoo_mapping.route:mapping'],
        ],
        OdooOutboxController::class => [
            'index' => ['list', 'company.input:entity?'],
            'drain' => ['company.input:entity'],
            'found' => ['odoo_posting.route:row'],
            'closed' => ['odoo_posting.route:row'],
        ],
        OdooReconciliationController::class => [
            'index' => ['list', 'company.input:entity?'],
            'build' => ['company.input:entity'],
        ],
        // A shelf feeds the shops of several markets and a connection belongs to a whole company, so none of it is narrowed.
        ShelfController::class => [
            'index' => ['unavailable'],
            'show' => ['unavailable'],
            'save' => ['unavailable'],
            'open' => ['unavailable'],
            'close' => ['unavailable'],
            'names' => ['unavailable'],
        ],
        SaleSettingsController::class => [
            'index' => ['unavailable'],
            'save' => ['unavailable'],
        ],
        SetAsideController::class => [
            'index' => ['unavailable'],
            'deliveries' => ['unavailable'],
            'leave' => ['unavailable'],
            'makeOrder' => ['unavailable'],
        ],
        // A scope keeps one company's stream with Odoo. The pages themselves offer only the scopes of the employee's companies.
        OdooTradeController::class => [
            'index' => ['list', 'odoo_scope.input:scope?'],
            'units' => ['list', 'odoo_scope.input:scope?'],
            'readUnits' => ['odoo_scope.input:scope'],
            'tieUnit' => ['odoo_scope.input:scope'],
            'tieSure' => ['odoo_scope.input:scope'],
            'tie' => ['odoo_scope.input:scope', 'odoo_question.route:question'],
            'decide' => ['odoo_scope.input:scope', 'odoo_question.route:question'],
            'choose' => ['odoo_scope.input:scope', 'odoo_question.route:question'],
            'lookAgain' => ['odoo_scope.input:scope', 'odoo_question.route:question'],
        ],
        // A document is judged by the company it was written for; the list is narrowed where its model is read.
        OdooDocumentController::class => [
            'index' => ['list'],
            'askAgain' => ['odoo_document.route:document'],
            'copy' => ['odoo_document.route:document'],
        ],
        // A tax file belongs to a company and a rule to the company of its row; a proposal of the register belongs to none and is taken over for a company that is named.
        // Who sells and who pays is answered for a country. Bringing the register in writes the proposals of every country, and a seller is of no one country.
        OdooTaxFileController::class => [
            'index' => ['list', 'company.input:entity?'],
            'turn' => ['company.input:entity'],
            'answers' => ['company.input:entity'],
            'register' => ['company.input:entity'],
            'classGoods' => ['company.input:entity'],
            'sending' => ['company.input:entity'],
            'rehearse' => ['company.input:entity'],
        ],
        OdooTaxWhoController::class => [
            'index' => ['list', 'country.input:country?'],
            'company' => ['country.input:country'],
            'choose' => ['country.input:country'],
            'register' => ['country.input:country'],
            'channel' => ['country.input:country'],
            'sellers' => ['country.input:country'],
            'side' => ['country.input:country'],
            'seat' => ['unavailable'],
        ],
        OdooTaxReportController::class => [
            'index' => ['list', 'company.input:entity?'],
            'download' => ['company.input:entity'],
        ],
        OdooTaxSourcesController::class => [
            'index' => ['list', 'company.input:entity?'],
            'bringIn' => ['unavailable'],
        ],
        OdooTaxRuleController::class => [
            'adopt' => ['company.input:entity'],
            'show' => ['odoo_tax_rule.route:rule'],
            'save' => ['odoo_tax_rule.route:rule'],
            'approve' => ['odoo_tax_rule.route:rule'],
            'turn' => ['odoo_tax_rule.route:rule'],
            'end' => ['odoo_tax_rule.route:rule'],
            'revise' => ['odoo_tax_rule.route:rule'],
            'tie' => ['odoo_tax_rule.route:rule'],
            'noLine' => ['odoo_tax_rule.route:rule'],
        ],
        DocumentChoiceController::class => [
            'index' => ['list', 'odoo_scope.input:scope?'],
            'save' => ['odoo_scope.input:scope'],
            'names' => ['odoo_scope.route:scope'],
        ],
        // The centre of the shops and Odoo decides for the whole installation: a connection carries every market, a stop holds all of them, and a row of the trail names
        // none, so whoever is restricted to some countries does not reach it.
        OdooCentreController::class => ['index' => ['unavailable'], 'turn' => ['unavailable'], 'settle' => ['unavailable'], 'stop' => ['unavailable'], 'lift' => ['unavailable'], 'trail' => ['unavailable']],
        OdooShopConnectionController::class => [
            'create' => ['unavailable'], 'show' => ['unavailable'], 'store' => ['unavailable'], 'update' => ['unavailable'], 'look' => ['unavailable'], 'acceptAnother' => ['unavailable'],
            'letWrite' => ['unavailable'], 'openNotices' => ['unavailable'], 'closeNotices' => ['unavailable'], 'destroy' => ['unavailable'], 'addStream' => ['unavailable'],
        ],
        OdooStreamController::class => ['show' => ['unavailable'], 'nameCompany' => ['unavailable'], 'open' => ['unavailable'], 'decide' => ['unavailable'], 'preview' => ['unavailable'], 'accept' => ['unavailable']],
        OdooTieController::class => ['index' => ['unavailable'], 'store' => ['unavailable'], 'destroy' => ['unavailable']],
        OdooWaitingController::class => ['index' => ['unavailable'], 'approval' => ['unavailable'], 'conflict' => ['unavailable'], 'unknown' => ['unavailable'], 'event' => ['unavailable'], 'heard' => ['unavailable']],
    ];

    /** @return list<class-string> the controllers whose actions a staff country scope covers among the integrations of slice 6 */
    public static function controllers(): array
    {
        return array_keys(self::RULES);
    }

    /** @return array<string, list<string>> */
    public static function rulesOf(string $controller): array
    {
        return self::RULES[ltrim($controller, '\\')] ?? [];
    }

    /** @return list<string>|null */
    public static function ruleOf(string $controller, string $method): ?array
    {
        return self::rulesOf(controller: $controller)[$method] ?? null;
    }

    /**
     * What a part of a rule says this request names, as a claim the scope can answer: the products, the orders, the warehouses or the
     * channel accounts it must cover.
     *
     * @return array{products?: list<int>, orders?: list<int>, locations?: list<int>, accounts?: list<int>, countries?: list<string>}|null
     *         null when the part asks for something that cannot be told apart by market, names a row that does not exist, or is a part
     *         nobody understands
     */
    public static function claimOf(Request $request, string $part): ?array
    {
        if ($part === 'none' || $part === 'list' || str_starts_with($part, 'list:')) {
            return [];
        }

        if ($part === 'unavailable') {
            return null;
        }

        if ($part === 'carrier_accounts') {
            return AccountOfThePage::choices(withThePlatformWideOne: false) === [] ? null : [];
        }

        if ($part === 'shipping_account') {
            $markets = MarketOfAnAccount::inRequest($request);

            return $markets === null ? null : ['countries' => $markets];
        }

        if ($part === 'carrier_account') {
            return self::marketOfACarrierAccount(request: $request);
        }

        if ($part === 'carrier_desk') {
            // The account of no country in particular is no restricted employee's, as with the settings of a carrier.
            $country = (string) DeskOfThePage::countryNamedBy($request);

            return $country === '' ? null : ['countries' => [$country]];
        }

        [$subject, $where] = array_pad(explode('.', $part, 2), 2, '');

        if ($where === 'posted') {
            return match ($subject) {
                'routing_rule' => self::marketOfARoutingRule(productId: $request->input('product_id'), country: $request->input('country')),
                'taxonomy_mapping' => self::marketOfATaxonomyMapping(market: $request->input('market')),
                'account' => self::marketOfADescribedAccount(request: $request),
                'place_country' => self::countryNamed(country: $request->input('country')),
                default => null,
            };
        }

        [$kind, $name] = array_pad(explode(':', $where, 2), 2, '');
        $optional = str_ends_with($name, '?');
        $name = rtrim($name, '?');

        if ($name === '' || !in_array($kind, ['route', 'input'], true)) {
            return null;
        }

        $value = $kind === 'route' ? $request->route($name) : $request->input($name);

        if ($optional && StaffRouteIds::blank(value: $value)) {
            return $subject === 'company' ? self::booksOfTheirOwn() : [];
        }

        if ($subject === 'country') {
            return is_string($value) && $value !== '' ? ['countries' => [$value]] : null;
        }

        $id = StaffRouteIds::one(value: $value);

        if ($id === null) {
            return null;
        }

        return match ($subject) {
            'product' => ['products' => $id],
            'order' => ['orders' => $id],
            'location' => ['locations' => $id],
            'account' => ['accounts' => $id],
            'listing' => self::accountOfARow(table: 'sales_channel_product_mappings', rowId: $id[0]),
            'channel_order' => self::accountOfARow(table: 'external_order_mappings', rowId: $id[0]),
            'draft' => self::productOfARow(table: 'channel_listing_drafts', rowId: $id[0]),
            'fulfillment' => self::orderOfARow(table: 'provider_fulfillments', rowId: $id[0]),
            'routing_rule' => self::marketOfARoutingRuleRow(ruleId: $id[0]),
            'taxonomy_mapping' => self::marketOfATaxonomyMappingRow(mappingId: $id[0]),
            'attention_row' => self::ownerOfAnAttentionRow(sourceKey: (string) $request->route('source'), rowId: $id[0]),
            'place_scope' => self::countryNamed(country: DB::table('carrier_place_scopes')->where('id', $id[0])->value('country')),
            'company' => self::marketOfACompany(companyId: $id[0]),
            'odoo_mapping' => self::companyOfARow(table: 'odoo_account_mappings', rowId: $id[0]),
            'odoo_posting' => self::companyOfARow(table: 'odoo_posting_queue', rowId: $id[0]),
            'odoo_document' => self::companyOfARow(table: 'odoo_documents', rowId: $id[0]),
            'odoo_scope' => self::companyOfARow(table: 'odoo_scopes', rowId: $id[0]),
            'odoo_tax_rule' => self::companyOfARow(table: 'odoo_tax_rules', rowId: $id[0]),
            'odoo_question' => self::companyOfARow(table: 'odoo_scopes', rowId: (int) TradeQuestion::whereKey($id[0])->value('scope_id')),
            default => null,
        };
    }

    /**
     * What a rule says a screen LISTS through the ORDER its rows belong to. A part that says `list` alone names no subject: the rows the
     * model scopes narrow -- a channel listing by its account, a draft and a cost layer by their product, a warehouse by its own market --
     * are narrowed as soon as the request is bound, so nothing has to ask for them.
     *
     * @param list<string> $rule
     * @return list<string>
     */
    public static function subjectsOf(array $rule): array
    {
        return array_values(array_map(
            static fn (string $part): string => substr($part, strlen('list:')),
            array_filter($rule, static fn (string $part): bool => str_starts_with($part, 'list:'))
        ));
    }

    /**
     * The market an account would sell in once this form is saved (H2-06), asked of the same rule that reads a stored account's market so
     * that the two cannot disagree. A new account has no row yet to ask about; for one being changed, the form is read over what is stored,
     * because a setting it does not send stays as it is.
     *
     * An account whose market cannot be told is refused to a restricted employee rather than saved: such an account belongs to no market
     * and so to no restricted employee, so saving one would leave a row its own author could not open again. An unrestricted employee is
     * never asked this question.
     *
     * @return array{countries: list<string>}|null
     */
    private static function marketOfADescribedAccount(Request $request): ?array
    {
        $stored = $request->route('account');
        $changes = $stored instanceof SalesChannelAccount;
        $country = app(ChannelAccountCountry::class)->ofDescribed(
            $changes ? (string) $stored->channel : (string) $request->input('channel'),
            array_replace($changes ? (array) $stored->settings : [], (array) $request->input('settings', [])),
        );

        return $country === null ? null : ['countries' => [$country]];
    }

    /**
     * The market whose account of a carrier a request is about, which is the country the account is of. The platform-wide account is of none, so it is
     * no restricted employee's.
     *
     * @return array{countries: list<string>}|null
     */
    private static function marketOfACarrierAccount(Request $request): ?array
    {
        $account = AccountOfThePage::in($request);

        return $account === null || $account->isPlatformWide() ? null : ['countries' => [$account->country]];
    }

    /** @return array{countries: list<string>}|null null where no country is named, which is nobody's who is restricted */
    private static function countryNamed(mixed $country): ?array
    {
        $code = is_string($country) ? strtoupper(trim($country)) : '';

        return $code === '' ? null : ['countries' => [$code]];
    }

    /** @return array{accounts: list<int>}|null null when the row is gone, so a restricted employee is answered as for something that does not exist */
    private static function accountOfARow(string $table, int $rowId): ?array
    {
        $accountId = DB::table($table)->where('id', $rowId)->value('account_id');

        return $accountId === null ? null : ['accounts' => [(int) $accountId]];
    }

    /**
     * Whose a row waiting for a person is: the company it names, or the channel account it names. Null for a source nobody declared and for one
     * whose rows name neither.
     *
     * @return array{accounts: list<int>}|array{countries: list<string>}|null
     */
    private static function ownerOfAnAttentionRow(string $sourceKey, int $rowId): ?array
    {
        $source = app(AttentionRegistry::class)->find($sourceKey);

        if ($source?->column('company') !== null) {
            return self::companyOfARow(table: $source->table(), rowId: $rowId);
        }

        return $source?->column('account') === null ? null : self::accountOfARow(table: $source->table(), rowId: $rowId);
    }

    /**
     * A page of the books that names no company is the employee's own books, so it asks only that there is a company of theirs. While legal entities
     * are off there is one set of books, the platform's, and nobody restricted has any.
     *
     * @return array{}|null
     */
    private static function booksOfTheirOwn(): ?array
    {
        return app(LegalEntityRegistry::class)->isEnabled() && app(StaffCompanyScope::class)->companyIds() !== [] ? [] : null;
    }

    /** @return array{countries: list<string>}|null the market of a company, or null for one the registry does not hold */
    private static function marketOfACompany(int $companyId): ?array
    {
        $country = app(StaffCompanyScope::class)->countryOf(companyId: $companyId);

        return $country === null ? null : ['countries' => [$country]];
    }

    /** @return array{countries: list<string>}|null null for a row that is gone, one that names no company, and a table that does not record it yet */
    private static function companyOfARow(string $table, int $rowId): ?array
    {
        return Schema::hasColumn($table, LegalEntityRegistry::COLUMN)
            ? self::marketOfACompany(companyId: (int) DB::table($table)->where('id', $rowId)->value(LegalEntityRegistry::COLUMN))
            : null;
    }

    /** @return array{products: list<int>}|null */
    private static function productOfARow(string $table, int $rowId): ?array
    {
        $productId = DB::table($table)->where('id', $rowId)->value('product_id');

        return $productId === null ? null : ['products' => [(int) $productId]];
    }

    /** @return array{orders: list<int>}|null */
    private static function orderOfARow(string $table, int $rowId): ?array
    {
        $orderId = DB::table($table)->where('id', $rowId)->value('order_id');

        return $orderId === null ? null : ['orders' => [(int) $orderId]];
    }

    /** @return array{products: list<int>}|array{countries: list<string>}|null */
    private static function marketOfARoutingRuleRow(int $ruleId): ?array
    {
        $rule = DB::table('fulfillment_routing_rules')->where('id', $ruleId)->first(['product_id', 'country']);

        return $rule === null ? null : self::marketOfARoutingRule(productId: $rule->product_id, country: $rule->country);
    }

    /**
     * The market a routing rule decides for: the product it names, or the country it names. A rule that names NEITHER decides where every
     * market's parcels go, so a restricted employee may not write it -- the rule a global commission rule follows, for the same reason.
     *
     * A rule naming a country is read as the market of that country, which is what the dispatcher does with it. `country` is the ISO code of
     * the destination, so a rule for Kuwait is a Kuwait employee's to change and nobody else's.
     *
     * @return array{products: list<int>}|array{countries: list<string>}|null
     */
    /**
     * The market a taxonomy mapping is for: the market it names. A mapping that names NONE is the answer for every market, so it resolves
     * to no claim an employee of one market can make and is refused -- the same reading `marketOfARoutingRule()` gives a rule that names
     * neither a product nor a country.
     *
     * @return array{countries: list<string>}|null
     */
    private static function marketOfATaxonomyMapping(mixed $market): ?array
    {
        $code = strtoupper(trim((string) ($market ?? '')));

        return $code === '' ? null : ['countries' => [$code]];
    }

    /** The market of a recorded mapping. A row that is not there, on an installation whose migration has not run, is refused. */
    private static function marketOfATaxonomyMappingRow(int|string $mappingId): ?array
    {
        if (!Schema::hasTable('channel_taxonomy_mappings')) {
            return null;
        }

        return self::marketOfATaxonomyMapping(
            market: DB::table('channel_taxonomy_mappings')->where('id', $mappingId)->value('market'),
        );
    }

    private static function marketOfARoutingRule(mixed $productId, mixed $country): ?array
    {
        if (!StaffRouteIds::blank(value: $productId)) {
            $id = StaffRouteIds::one(value: $productId);

            return $id === null ? null : ['products' => $id];
        }

        $code = strtoupper(trim((string) ($country ?? '')));

        return $code === '' ? null : ['countries' => [$code]];
    }
}
