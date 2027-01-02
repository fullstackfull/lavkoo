<?php

namespace Tests\Support;

use App\Http\Controllers\Admin\Fulfillment\IntegrationCenterController;
use App\Http\Controllers\Admin\AdvertisingController;
use App\Http\Controllers\Admin\CustomerMessagesController;
use App\Http\Controllers\Admin\Fulfillment\M5aznProductsController;
use App\Http\Controllers\Admin\Fulfillment\TorodMatchingController;
use App\Http\Controllers\Admin\InhouseProductSaleController;
use App\Http\Controllers\Admin\Marketplace\BatchController;
use App\Http\Controllers\Admin\Marketplace\BrandRegistryController;
use App\Http\Controllers\Admin\Marketplace\CommissionRuleController;
use App\Http\Controllers\Admin\Marketplace\InventoryAdjustmentController;
use App\Http\Controllers\Admin\Marketplace\ProductModerationController;
use App\Http\Controllers\Admin\Shipping\ProductDestinationPermissionController;
use App\Http\Controllers\Admin\Marketplace\PurchaseOrderController;
use App\Http\Controllers\Admin\Marketplace\ReturnLogisticsController;
use App\Http\Controllers\Admin\Marketplace\WarehouseController;
use App\Http\Controllers\Admin\OperationalCosts\CostEntryController;
use App\Http\Controllers\Admin\OperationalCosts\InvoiceController as OperationalCostsInvoiceController;
use App\Http\Controllers\Admin\OperationalCosts\ProductCostController;
use App\Http\Controllers\Admin\OperationalCosts\ProfitabilityController;
use App\Http\Controllers\Admin\OperationalCosts\ReturnController as OperationalCostsReturnController;
use App\Http\Controllers\Admin\Order\OrderController;
use App\Http\Controllers\Admin\Order\OrderEditController;
use App\Http\Controllers\Admin\POS\CartController as PosCartController;
use App\Http\Controllers\Admin\POS\POSController;
use App\Http\Controllers\Admin\POS\POSOrderController;
use App\Http\Controllers\Admin\Product\BrandController;
use App\Http\Controllers\Admin\Product\CategoryController;
use App\Http\Controllers\Admin\Product\ProductController;
use App\Http\Controllers\Admin\Product\ReviewController;
use App\Http\Controllers\Admin\ProductReportController;
use App\Http\Controllers\Admin\ProductStockReportController;
use App\Http\Controllers\Admin\ProductWishlistReportController;
use App\Http\Controllers\Admin\Promotion\BannerController;
use App\Http\Controllers\Admin\Promotion\ClearanceSaleController;
use App\Http\Controllers\Admin\Promotion\CouponController;
use App\Http\Controllers\Admin\Promotion\DealOfTheDayController;
use App\Http\Controllers\Admin\Promotion\FlashDealController;
use App\Http\Controllers\Admin\Promotion\MostDemandedController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\SalesChannels\ChannelAccountOperationsController;
use App\Http\Controllers\Admin\SalesChannels\ChannelInventoryController;
use App\Http\Controllers\Admin\SalesChannels\ChannelListingController;
use App\Http\Controllers\Admin\SalesChannels\ChannelOrderController;
use App\Http\Controllers\Admin\SalesChannels\ChannelProductController;
use App\Http\Controllers\Admin\SalesChannels\ChannelRoutingController;
use App\Http\Controllers\Admin\Settings\BusinessSettingsController;
use App\Http\Controllers\Admin\Settings\InhouseShopController;
use App\Http\Controllers\Admin\Settings\SeoHealthController;
use App\Http\Controllers\Admin\Settings\SeoTranslationController;
use App\Http\Controllers\Admin\Settings\SiteMapController;
use App\Http\Controllers\Admin\Settings\ThemeBuilderController;
use App\Http\Controllers\Admin\TransactionReportController;
use App\Http\Controllers\Admin\Vendor\VendorController;
use App\Http\Controllers\Admin\VendorProductSaleReportController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DashboardFiguresController;
use App\Http\Controllers\Admin\Marketplace\ProductChangeController;
use App\Http\Controllers\Admin\Notification\NotificationController;
use App\Http\Controllers\Admin\Product\ProductArchiveController;
use App\Http\Controllers\Admin\Product\ProductFactController;
use App\Http\Controllers\Admin\Product\ProductSheetController;
use App\Http\Controllers\Admin\Product\ProductsInBulkController;
use App\Http\Controllers\Admin\Profiles\AdviceController;
use App\Http\Controllers\Admin\Profiles\CommissionRuleController as ProfileCommissionRuleController;
use App\Http\Controllers\Admin\Profiles\ProfileController as PublicProfileController;
use App\Http\Controllers\Admin\Profiles\ProfileGoodsController;
use App\Http\Controllers\Admin\Profiles\ProfileLinkController;
use Modules\AI\app\Http\Controllers\Admin\AIProductController;
use Modules\AI\app\Http\Controllers\API\V3\AIAuctionProductController;

/**
 * Every controller of the admin panel that reads products or names one, and what a staff country scope does about it (GCC-14c). The table is exact, in the way of the
 * lookup table of the country-scoped codes: a controller the scan finds that is not here fails, an entry whose controller no longer reads products fails, and so
 * does an entry without a reason or with a slice nobody named. The same table is in docs/gcc/GCC-14C-STAFF-COUNTRY-SCOPES.md, and a test keeps the two in step.
 *
 * `scoped`: a slice narrows it, slice 1 when it names none (App\Services\Staff\StaffProductRoutes holds the rules of the product screens) and slice 2 for the order, POS and
 * refund screens (App\Services\Staff\StaffOrderRoutes) slice 4 for the promotion and content screens (App\Services\Staff\StaffPromotionRoutes) and slice 5 for the marketplace stock screens (App\Services\Staff\StaffMarketplaceRoutes). `not_needed`: it must keep seeing every country, or it has no product rows. `out`: it still shows every country's
 * products to a restricted employee; the slice that takes it is named.
 */
final class StaffProductInventory
{
    public const SCOPED = 'scoped';

    public const NOT_NEEDED = 'not_needed';

    public const OUT = 'out';

    /** The slices that follow slice 2 (the order, POS and refund screens), in the order proposed; slice 3 is the one that is being taken. */
    public const SLICES = [
        'slice 3' => 'reports, the dashboard counters and the counters of the shared layout',
        'slice 4' => 'promotions and storefront content: deals, banners, themes, the SEO pages and the site map',
        'slice 5' => 'vendors, reviews and the marketplace operations',
        'slice 6' => 'integrations and costs: sales channels, fulfilment providers and the operational costs',
    ];

    /** @var array<class-string, array{class: string, slice: string|null, reason: string}> */
    public const CONTROLLERS = [
        ProductController::class => [
            'class' => self::SCOPED, 'slice' => null,
            'reason' => 'The product screens: lists, counters, pickers, exports, the add and edit forms, and every action on a product. Every action has a rule in StaffProductRoutes.',
        ],
        ProductDestinationPermissionController::class => [
            'class' => self::SCOPED, 'slice' => null,
            'reason' => 'Which countries one product may be shipped to, and on whose authority (H1-03, H1-04). Reads the product by the id in the request and writes or withdraws its permissions, so both actions are judged by that id: granting another country\'s product permission to leave it is not a restricted employee\'s to do.',
        ],
        ProductModerationController::class => [
            'class' => self::SCOPED, 'slice' => null,
            'reason' => 'Approve, reject or suspend a seller product by its id, singly or in bulk, and read its history: an id route like the product screens.',
        ],
        BrandController::class => [
            'class' => self::NOT_NEEDED, 'slice' => null,
            'reason' => 'Reads the products of a brand to count them: beside its name in the list, and before it is deleted. It names no product. The count must take in every country, or a brand a product of another country uses would look as if nothing stood on it.',
        ],
        CategoryController::class => [
            'class' => self::NOT_NEEDED, 'slice' => null,
            'reason' => 'As the brands: the products of a category are counted beside its name and before it is deleted or moved, none is named, and that count must include every country.',
        ],
        BusinessSettingsController::class => [
            'class' => self::NOT_NEEDED, 'slice' => null,
            'reason' => 'The product settings page is a setting of the shop (brands, digital products, approval). It reads no product row.',
        ],
        AIProductController::class => [
            'class' => self::NOT_NEEDED, 'slice' => null,
            'reason' => 'Writes a title, a description or the SEO text of a product from what is typed in the form. It reads no product row.',
        ],
        AIAuctionProductController::class => [
            'class' => self::NOT_NEEDED, 'slice' => null,
            'reason' => 'As the product text generation, for the auction add-on, whose products are not in the products table.',
        ],
        ChannelAccountOperationsController::class => [
            'class' => self::NOT_NEEDED, 'slice' => null,
            'reason' => 'The two routes that mention a product are the Noon product group of a channel account, a setting of the account, and the read of the channel\'s own list of product types. Neither reads a product row.',
        ],
        FlashDealController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 4',
            'reason' => 'The deal pages pick products and list the ones in a deal. Narrowed in slice 4: the pickers and the search list the employee\'s countries\' products, a deal\'s product list and the count the deal list prints beside each deal hold only theirs (StaffCountryProductRowScope on FlashDealProduct), and adding or removing a product is judged by its id. The DEAL itself is judged by its own markets, which the storefronts read it through (a:234): the list shows the deals that run in a market of theirs, and its name, dates, markets and status are changed only by an employee every one of its markets belongs to.',
        ],
        DealOfTheDayController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 4',
            'reason' => 'Picks the product of the day. Narrowed in slice 4: the picker lists the employee\'s countries\' products, the deal rows are narrowed through the product each names (StaffCountryProductRowScope), and an edit is judged at both ends -- the row\'s product and the product it is being changed to.',
        ],
        CouponController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 4',
            'reason' => 'The answers of the shops to the platform\'s offers name the products of a set. The coupons are narrowed by StaffCountryCouponScope, a set by the market of the theme it stands in, its products by the product scope, and a shop\'s agreement given beforehand is shown to whoever may see that shop; the history of every shop is for an employee of every market (PlatformOffers).',
        ],
        ClearanceSaleController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 4',
            'reason' => 'Picks, lists and removes clearance products. Narrowed in slice 4: every picker, search and list holds the employee\'s countries\' products, and because these screens name their rows by `product_id` rather than by the row\'s own id -- the delete of every admin offer at once included -- what keeps the writes inside their countries is StaffCountryProductRowScope on the offers. The in-house shop\'s clearance SETUP and its SEO text change a sale that runs in markets, so they need every one of them (a:234).',
        ],
        MostDemandedController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 4',
            'reason' => 'The most-demanded screens were retired with the fashion theme and redirect to the dashboard; the writes still name a product, and in slice 4 they are judged by it at both ends, the row and the posted product.',
        ],
        BannerController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 4',
            'reason' => 'A banner can point at a product. Narrowed in slice 4: the product picker of the list and of the edit form holds the employee\'s countries\' products, and a form that says `resource_type=product` is judged by the product id it posts. The BANNER itself is judged by its own markets, as a deal is (a:234): the list shows the ones that run in a market of theirs, and editing, publishing or deleting one needs every market it runs in.',
        ],
        InhouseShopController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 4',
            'reason' => 'The in-house shop page counts the in-house products, the reviews of those products and the in-house ORDERS. Narrowed in slice 4: the product and review counts by the product scope, the order count by the order subject the rule names (`list:orders`).',
        ],
        ThemeBuilderController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 4',
            'reason' => 'The pickers of the theme builder list and name products. Narrowed in slice 4 twice over: the pickers hold the employee\'s countries\' products, and every version, section, block and asset the builder names is judged by the MARKET of the theme it belongs to -- a theme has one of its own (`themes.storefront_country`, F-01), so unlike a promotion it does not wait for GCC-17.',
        ],
        SeoHealthController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 4',
            'reason' => 'Audits the SEO of the products a storefront shows. Narrowed in slice 4: it reads them with the model, so the product scope holds the whole audit.',
        ],
        OrderController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 2',
            'reason' => 'Every order screen: the lists per status with their filters and counters, the exports, the details with the neighbours of an order, and every action on an order (status, payment, address, courier, invoice, bulk change). Every action has a rule in StaffOrderRoutes.',
        ],
        OrderEditController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 2',
            'reason' => 'The order edit: the product picker is narrowed by the product scope, the order is looked up by id and a product of another country is refused. Every action has a rule in StaffOrderRoutes.',
        ],
        POSController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 2',
            'reason' => 'The POS grid and search offer the products of the employee\'s countries (the product scope), and a product of another country is refused by id. Every action has a rule in StaffOrderRoutes.',
        ],
        PosCartController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 2',
            'reason' => 'The POS cart takes, prices and counts a product by id: a product of another country is refused. Every action has a rule in StaffOrderRoutes.',
        ],
        POSOrderController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 2',
            'reason' => 'Places a POS order only when every product of the cart is the employee\'s, and forwards a reader of one POS order to the orders screen, which the order.route:id rule narrows before the forward. Every action has a rule in StaffOrderRoutes. Its product read is `App\Services\Pos\TillSaleWriter`\'s rather than its own, so it was listed among the controllers found by hand while the scan read an action\'s own source alone; it is back in this table because the scan now follows the markers that name a call one delegation hop out.',
        ],
        DashboardController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 3',
            'reason' => 'The counters of products, stock and restock requests, and the top lists of products, narrowed to the employee\'s countries (the request is bound). Every action has a rule in StaffOrderRoutes.',
        ],
        ReportController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 3',
            'reason' => 'The earning and product counts of the reports are narrowed to the employee\'s countries. Every action has a rule in StaffOrderRoutes.',
        ],
        ProductReportController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 3',
            'reason' => 'The all-products report and its export list the products of the employee\'s countries. Every action has a rule in StaffOrderRoutes.',
        ],
        ProductStockReportController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 3',
            'reason' => 'The stock report and its export list the products of the employee\'s countries. Every action has a rule in StaffOrderRoutes.',
        ],
        ProductWishlistReportController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 3',
            'reason' => 'The wishlist report and its export list the products of the employee\'s countries. Every action has a rule in StaffOrderRoutes.',
        ],
        InhouseProductSaleController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 3',
            'reason' => 'The in-house sales report lists the in-house products of the employee\'s countries. Every action has a rule in StaffOrderRoutes.',
        ],
        TransactionReportController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 3',
            'reason' => 'The transaction report counts the products of the employee\'s countries. Every action has a rule in StaffOrderRoutes.',
        ],
        VendorProductSaleReportController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 3',
            'reason' => 'The vendor sales report lists the products of the employee\'s countries. Every action has a rule in StaffOrderRoutes.',
        ],
        ReviewController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 5',
            'reason' => 'The reviews of the catalogue. Narrowed in slice 5 through the product each review is about (StaffCountryProductRowScope on Review): the list, its export and the per-shop averages of the vendor picker hold one market, and publishing or replying to a review is judged by the product of the review the form names. Every action has a rule in StaffMarketplaceRoutes.',
        ],
        VendorController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 3',
            'reason' => 'The request is bound for the whole controller (it lists orders), so a vendor\'s product tab lists the products of the employee\'s countries only. Every action has a rule in StaffOrderRoutes.',
        ],
        BatchController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 5',
            'reason' => 'Batches of a marketplace product. Narrowed in slice 5: adding one is judged by the product id it posts, writing one off is judged by the product the BATCH is of, and the list is narrowed through that product (StaffCountryProductRowScope on ProductBatch).',
        ],
        BrandRegistryController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 5',
            'reason' => 'Settled in slice 5 by a REFUSAL rather than a narrowing, and the difference is written out: a brand decision crosses every market by construction (approving a claim says who may sell under that brand everywhere) and the exposure counts beside it are platform totals read with the query builder. Every action is `unavailable` in StaffMarketplaceRoutes, so a restricted employee is answered like for a page that does not exist.',
        ],
        CommissionRuleController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 5',
            'reason' => 'A commission rule can name a product. Narrowed in slice 5 the way a SEO override is, through the polymorphic pair (StaffCountryProductRowScope on scope_id where scope_type is product): a restricted employee lists their own countries\' product rules, and writing one is judged by the product it names. A global, category or vendor rule names no product, so it is left on the list -- it has no market to be hidden by -- and is refused to that employee for every write, because it changes what the sellers of every market are charged. Every action has a rule in StaffMarketplaceRoutes.',
        ],
        InventoryAdjustmentController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 5',
            'reason' => 'Adjusts the stock of a product by id. Narrowed in slice 5: the adjustment is judged by the product id it posts, and the movement history the screen lists is narrowed through the product of each movement (StaffCountryProductRowScope on StockMovement).',
        ],
        PurchaseOrderController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 5',
            'reason' => 'A purchase order line names a product. Narrowed in slice 5: creating one is judged by every line that names a catalogue product, and opening, placing, receiving or cancelling one is judged by EVERY line\'s product -- the rule an order follows, because a purchase order can buy two markets\' goods. One that buys nothing from the catalogue belongs to no market and is refused rather than guessed at.',
        ],
        ReturnLogisticsController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 5',
            'reason' => 'A return names a product, an order, a line, or several of those. Narrowed in slice 5 by whichever it names -- the product directly, or every product of the order or line it points at -- and the queue is narrowed through the order each return is of (StaffCountryOrderScope on ReturnShipment, subject `returns`). A return that names neither a product nor an order belongs to no market and fails closed. Every action has a rule in StaffMarketplaceRoutes.',
        ],
        WarehouseController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 5',
            'reason' => 'Places and transfers the stock of a product by id. Narrowed in slice 5: both writes are judged by the product id, and the per-shelf breakdown is narrowed through the product of each balance (StaffCountryProductRowScope on WarehouseStock). The WAREHOUSE itself carries no market -- inventory_locations gained one and the marketplace\'s own warehouses table did not -- so a restricted employee still sees every shelf on the list, which the survey says rather than implies.',
        ],
        IntegrationCenterController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 6',
            'reason' => 'The provider hub reads products only in its READINESS REPORT, which counts how many of the products an ACCOUNT serves are assigned to the provider and how many of those are mapped (GoLiveReadiness). Refused whole in slice 6, while a carrier had one account for every market; a country can have an account of its own since, so every page and every write is judged by the country of the account it is for (`carrier_account` in StaffIntegrationRoutes, g:342), the list shows the accounts of the employee\'s countries (`carrier_accounts`), and the platform-wide account, which serves several markets, is still refused to anybody who is restricted.',
        ],
        M5aznProductsController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 6',
            'reason' => 'A row of M5azn\'s own catalogue names the country of the ACCOUNT that lists it, and joins products with the QUERY BUILDER, so no scope reaches it. Settled by the account the page is for (`carrier_account` in StaffIntegrationRoutes, g:342): a country\'s own list belongs to that country\'s employees, and the platform-wide list, which holds the products of every country that has no account of its own, is refused to anybody who is restricted. Slice 6 had left it to whoever holds the default storefront\'s market.',
        ],
        TorodMatchingController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 6',
            'reason' => 'The warehouse\'s items and the courier\'s cities are those of the ACCOUNT whose list they are in. Settled the same way as M5azn\'s, by the account the page is for: `carrier_account` for all thirteen actions, so the platform-wide list is refused to anybody who is restricted.',
        ],
        ChannelProductController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 6',
            'reason' => 'A channel listing belongs to the market its ACCOUNT sells in, not to the product it points at -- product_id is NULL for exactly the rows this screen exists for. Narrowed in slice 6 by the account (StaffCountryChannelAccountScope), and LINKING one is judged by the listing\'s account AND the posted product. Every action has a rule in StaffIntegrationRoutes.',
        ],
        ChannelListingController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 6',
            'reason' => 'One of OUR products going out to a channel: judged by the product at the start and by the draft\'s product from then on (StaffCountryProductRowScope on ChannelListingDraft). Every action has a rule in StaffIntegrationRoutes.',
        ],
        ChannelInventoryController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 6',
            'reason' => 'The stock a channel holds, by warehouse. Narrowed in slice 6 by the market of the WAREHOUSE (inventory_locations.storefront_country, StaffCountryMarketRowScope and StaffCountryScope::coversEveryInventoryLocation), which is the first caller that question ever had. Every action has a rule in StaffIntegrationRoutes.',
        ],
        ChannelOrderController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 6',
            'reason' => 'A channel order belongs to its ACCOUNT: order_id stays NULL until we take responsibility for fulfilling it. Narrowed in slice 6 by the account. Every action has a rule in StaffIntegrationRoutes.',
        ],
        ChannelRoutingController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 6',
            'reason' => 'A routing rule is judged by the product or the country it names; one that names neither decides where every market\'s parcels go, so it stays on the list and every write of it is refused -- the rule a global commission rule follows. Every action has a rule in StaffIntegrationRoutes.',
        ],
        ProductCostController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 6',
            'reason' => 'A cost layer is what one product cost us in one warehouse, so it follows the product (StaffCountryProductRowScope on InventoryCostLayer), and recording one is judged by the product AND the warehouse. Every action has a rule in StaffCostRoutes.',
        ],
        ProfitabilityController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 6',
            'reason' => 'The page of one sale prints the names of the products of its lines and is judged by the sale it names; the list and its export are refused to a restricted employee. Every action has a rule in StaffCostRoutes.',
        ],
        OperationalCostsReturnController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 6',
            'reason' => 'A return decision is about a line of a channel order, so it follows that order\'s account (StaffCountryChannelAccountScope through external_order_mappings). Every action has a rule in StaffCostRoutes.',
        ],
        ProfitabilityController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 6',
            'reason' => 'The profit page of ONE sale is judged by the sale it names and prints the names of its goods, those of the employee\'s countries only (ProductNames::readBy). The list and its export are refused together. Every action has a rule in StaffCostRoutes.',
        ],
        CostEntryController::class => [
            'class' => self::NOT_NEEDED, 'slice' => null,
            'reason' => 'Prints beside the number of a product its name, and only of the products of the employee\'s countries (ProductNames::readBy asks the scope itself); the others keep their number. The entry carries no market and is not narrowed.',
        ],
        OperationalCostsInvoiceController::class => [
            'class' => self::NOT_NEEDED, 'slice' => null,
            'reason' => 'As the cost entries: a line of a supplier\'s invoice prints the name of a product of the employee\'s countries and the number of any other. The invoice carries no market and is not narrowed.',
        ],
        ProductChangeController::class => [
            'class' => self::SCOPED, 'slice' => null,
            'reason' => 'What a seller wants to be different on a product that is approved: the queue, both sides of one change, and the answer. The product is in the path and is judged by its id, and a change of a product outside the employee\'s countries is not found (ProductChange::whereHas on the product). Every action has a rule in StaffProductRoutes.',
        ],
        ProductArchiveController::class => [
            'class' => self::SCOPED, 'slice' => null,
            'reason' => 'The products that were deleted after they had been sold, and the way back for one of them. They are no rows of the products any more, so the controller itself asks for those whose country is one of the employee\'s, for the list and for the one that is brought back. Every action has a rule in StaffProductRoutes.',
        ],
        ProductSheetController::class => [
            'class' => self::SCOPED, 'slice' => null,
            'reason' => 'The shop\'s own products as a sheet, and what a sheet that was brought back does. The sheet holds the products of the employee\'s countries, and an employee of some countries reaches only the sheets they brought in themselves; the work asks for the countries again while it runs (AskerOfAWork). Every action has a rule in StaffProductRoutes.',
        ],
        ProductsInBulkController::class => [
            'class' => self::SCOPED, 'slice' => null,
            'reason' => 'One price or stock change for many products of the shop: chosen, shown first and written in the employee\'s countries. An employee of some countries reaches only the works they began themselves, and the work asks for the countries again while it runs (AskerOfAWork). Every action has a rule in StaffProductRoutes.',
        ],
        ProductFactController::class => [
            'class' => self::NOT_NEEDED, 'slice' => null,
            'reason' => 'The questions a product answers in fields of their own, such as its ingredients: they are the shop\'s and belong to no country. The list counts beside each how many products answer it, which must take in every country, or a fact another country\'s products use would look as if nothing stood on it.',
        ],
        AdvertisingController::class => [
            'class' => self::NOT_NEEDED, 'slice' => null,
            'reason' => 'Which goods are never advertised, one decision for the whole platform that only an administrator without a restriction may change (OperatorMarkets::mayActForThePlatform). The goods it names are read as the employee (StaffCountryScope::readAsTheEmployee), so those of other countries keep their number and have no name here.',
        ],
        CustomerMessagesController::class => [
            'class' => self::NOT_NEEDED, 'slice' => null,
            'reason' => 'Shows a letter as a customer would read it, about one product as an example. The example is read as the employee (StaffCountryScope::readAsTheEmployee), so it is a product of their countries. The page itself holds rules of the whole platform.',
        ],
        NotificationController::class => [
            'class' => self::NOT_NEEDED, 'slice' => null,
            'reason' => 'The finder of the page a broadcast leads to lists products by name. It stands behind ScopePromotionsToStaffCountries and has no rule there, so an employee of some countries is refused it whole. The broadcasts themselves are narrowed by the markets they were sent to (BroadcastMarkets).',
        ],
        AdviceController::class => [
            'class' => self::NOT_NEEDED, 'slice' => null,
            'reason' => 'What the figures of one person suggest, counted from the orders and products of every country at once, so the whole controller refuses an employee of some countries.',
        ],
        ProfileCommissionRuleController::class => [
            'class' => self::NOT_NEEDED, 'slice' => null,
            'reason' => 'Who earns what of a sale. What a person earns comes from every country at once, so CommissionPages refuses every page of it to an employee of some countries.',
        ],
        PublicProfileController::class => [
            'class' => self::NOT_NEEDED, 'slice' => null,
            'reason' => 'The page of a person or a shop belongs to no country, and the lists on it are shown whole, as its page shows them to everybody. The goods a new list is begun with are read as the employee (StaffCountryScope::readAsTheEmployee).',
        ],
        ProfileGoodsController::class => [
            'class' => self::NOT_NEEDED, 'slice' => null,
            'reason' => 'The lists of goods a person recommends. The goods to pick from are read as the employee (StaffCountryScope::readAsTheEmployee), so they are those of their countries. A list that is saved is kept whole: narrowing it would take the goods of the other countries off the page without a word.',
        ],
        ProfileLinkController::class => [
            'class' => self::NOT_NEEDED, 'slice' => null,
            'reason' => 'Makes the link of a page, of a list or of a product of one person, and offers only what that person\'s own page already shows to everybody. It lists no other product.',
        ],
        'App\Http\Controllers\Admin\Accounting\OdooTradeController' => [
            'class' => self::SCOPED, 'slice' => 'slice 6',
            'reason' => 'Which product and unit of Odoo one of ours is, by the key of the product. Every action has a rule in StaffIntegrationRoutes.',
        ],
        'App\Http\Controllers\Admin\Fulfillment\CarrierGoodsController' => [
            'class' => self::SCOPED, 'slice' => 'slice 6',
            'reason' => 'The goods a carrier stores for us, by product and account. Every action has a rule in StaffIntegrationRoutes.',
        ],
        'App\Http\Controllers\Admin\Fulfillment\CarrierStockController' => [
            'class' => self::SCOPED, 'slice' => 'slice 6',
            'reason' => 'What lies at a carrier and what is promised from it, by account. Every action has a rule in StaffIntegrationRoutes.',
        ],
        'App\Http\Controllers\Admin\Fulfillment\WhereGoodsStandController' => [
            'class' => self::SCOPED, 'slice' => 'slice 6',
            'reason' => 'From which store the goods of a market are sent. Every action has a rule in StaffIntegrationRoutes.',
        ],
        'App\Http\Controllers\Admin\Fulfillment\WhoShips\TryAnOrderController' => [
            'class' => self::SCOPED, 'slice' => 'slice 6',
            'reason' => 'A made-up order tried against the rules. It names products and keeps nothing. Every action has a rule in StaffIntegrationRoutes.',
        ],
        'App\Http\Controllers\Admin\Marketplace\SuggestedOrderController' => [
            'class' => self::SCOPED, 'slice' => 'slice 5',
            'reason' => 'What to buy again, by market, on the page and as a file. Every action has a rule in StaffMarketplaceRoutes.',
        ],
        'App\Http\Controllers\Admin\Odoo\Expenses\ExpenseController' => [
            'class' => self::NOT_NEEDED, 'slice' => null,
            'reason' => 'The expenses of a market, with their papers and files. ExpenseAccess gives every query the companies the employee may see, and another one answers 404.',
        ],
        'App\Http\Controllers\Admin\Odoo\Purchases\SaleController' => [
            'class' => self::SCOPED, 'slice' => 'slice 6',
            'reason' => 'What a sale of a supplier came to, by the order. Every action has a rule in StaffCostRoutes.',
        ],
        'App\Http\Controllers\Admin\Odoo\StockAndOrders\ShelfController' => [
            'class' => self::SCOPED, 'slice' => 'slice 6',
            'reason' => 'Which store of Odoo counts the pieces of a shelf of a company. Every action has a rule in StaffIntegrationRoutes.',
        ],
        'App\Http\Controllers\Admin\Payments\PayPlanGatewayController' => [
            'class' => self::NOT_NEEDED, 'slice' => null,
            'reason' => 'What one gateway offers in the plans of a market. MarketsOfTheShop takes only a market the employee holds, and any other answers 404.',
        ],
        'App\Http\Controllers\Admin\Payments\PayPlanPreviewController' => [
            'class' => self::NOT_NEEDED, 'slice' => null,
            'reason' => 'How the plans look beside a product or a basket of a market. MarketsOfTheShop takes only a market the employee holds, and any other answers 404.',
        ],
        'App\Http\Controllers\Admin\Product\ProductCardController' => [
            'class' => self::SCOPED, 'slice' => 'slice 5',
            'reason' => 'The cards that hold the offers of several sellers, by the card. Every action has a rule in StaffMarketplaceRoutes.',
        ],
        'App\Http\Controllers\Admin\Wholesale\WholesaleGroupController' => [
            'class' => self::SCOPED, 'slice' => 'slice 5',
            'reason' => 'The groups of wholesale buyers, each of one market. Every action has a rule in StaffMarketplaceRoutes.',
        ],
        'App\Http\Controllers\Admin\Wholesale\WholesalePriceController' => [
            'class' => self::SCOPED, 'slice' => 'slice 5',
            'reason' => 'The wholesale prices of a group, on the page and as a sheet. Every action has a rule in StaffMarketplaceRoutes.',
        ],
        'App\Http\Controllers\Admin\Fulfillment\WhoShips\KeptByTheCompanyController' => [
            'class' => self::SCOPED, 'slice' => 'slice 6',
            'reason' => 'The goods a carrier keeps for us, by its account. Every action has a rule in StaffIntegrationRoutes.',
        ],
        'App\Http\Controllers\Admin\Fulfillment\WhoShips\SuppliedGoodsController' => [
            'class' => self::SCOPED, 'slice' => 'slice 6',
            'reason' => 'The goods a supplier sends, by its account. Every action has a rule in StaffIntegrationRoutes.',
        ],
    ];

    /**
     * Controllers that reach products only through a service the scan does not read, found by hand. They are not checked against the scan, only against the route table:
     * a controller that is gone from it fails the guard. One that a slice has scoped says so with `class`.
     *
     * @var array<class-string, array{slice: string, reason: string, class?: string}>
     */
    public const READ_THROUGH_SERVICES = [
        'App\Http\Controllers\Admin\AdvancedSearchController' => ['class' => self::SCOPED, 'slice' => 'slice 3', 'by' => 'the search', 'reason' => 'The header search of the classic layout finds a product only when it is one of the employee\'s countries\' (StaffSearchHits), with no middleware: it fills a cache every employee shares.'],
        'App\Http\Controllers\Admin\V2AdvancedSearchController' => ['class' => self::SCOPED, 'slice' => 'slice 3', 'by' => 'the search', 'reason' => 'The header search of the new layout is the same search (StaffSearchHits).'],
        'App\Http\Controllers\Admin\Commerce\CollectionController' => ['class' => self::SCOPED, 'slice' => 'slice 4', 'reason' => 'The preview of a collection resolves its products through CollectionResolver, which reads them with the model, so the product scope narrows the preview as soon as the request is bound. Scoped in slice 4; a collection itself has no market.'],
        'App\Http\Controllers\Admin\Order\RefundController' => ['class' => self::SCOPED, 'slice' => 'slice 2', 'reason' => 'A refund request follows the country of the product of the order line it is about. The refund lists, their exports, the details and the decision on a request go through the scope of the refund requests and the rules of StaffOrderRoutes.'],
        DashboardFiguresController::class => ['class' => self::SCOPED, 'slice' => 'slice 3', 'reason' => 'The best products and categories of a period and the state of the stock, read by `App\Services\Dashboard\GoodsFigures` in the copy that keeps its sums for the readers who see the same orders, narrowed to the employee\'s countries (the request is bound); the stock is told only to those who hold the catalogue. Every action has a rule in StaffOrderRoutes.'],
        'App\Http\Controllers\Admin\Telemetry\AnalyticsController' => ['class' => self::SCOPED, 'slice' => 'slice 3', 'reason' => 'The analytics export by product counts the products of every country, so it is unavailable to a restricted employee (StaffOrderRoutes).'],
        'App\Http\Controllers\Admin\Marketplace\GoodsController' => ['class' => self::SCOPED, 'slice' => 'slice 5', 'reason' => 'Finds a product by its name for the forms of the marketplace desk that keep it by its number (GoodsByNumber, read with the model): `list` in StaffMarketplaceRoutes, so an employee finds the products of their own countries only.'],
        SeoTranslationController::class => ['class' => self::SCOPED, 'slice' => 'slice 4', 'reason' => 'Lists the products whose SEO text can be translated, finds one by its name and names the one that is open; `App\Services\Seo\WhatCanBeFound` asks the model, so the scan of the controller itself sees no product. Narrowed in slice 4: the screen is polymorphic, so `entity_id` is judged as a product id only when `entity_type` says `product`, and the twenty most recent overrides are narrowed through the product each hangs off (StaffCountryProductRowScope on SeoMetaTranslation, which leaves the overrides of a category, a brand, a shop or a page alone -- they have no market).'],
        SiteMapController::class => ['class' => self::SCOPED, 'slice' => 'slice 4', 'reason' => 'The site map lists the active products of every country, which `App\Services\Seo\PlatformSitemap` asks `StorefrontSitemap` for: two hops out, further than the scan reads. It is refused, not narrowed: a site map is a platform-wide artefact with no part a restricted employee owns, so every action of the screen is `unavailable` to them.'],
    ];

    /**
     * Controllers a staff scope covers that read no product, so that the survey above does not hold them: an order screen names an order, not a product.
     *
     * @var array<class-string, array{slice: string, reason: string}>
     */
    public const SCOPED_WITHOUT_PRODUCTS = [
        'App\Http\Controllers\Admin\Order\DeliverySyriaDispatchController' => ['slice' => 'slice 2', 'reason' => 'Dispatches an order to the Delivery Syria courier by its id: an order route like the order screens (StaffOrderRoutes). It reads no product.'],
        'App\Http\Controllers\Admin\Order\PayLaterOrderController' => ['slice' => 'slice 2', 'reason' => 'Takes, sends back or gives up the money a buy-now-pay-later provider promised for one order, by the id of the order (StaffOrderRoutes). It reads no product.'],
        'App\Http\Controllers\Admin\Order\CourierCashController' => ['slice' => 'slice 2', 'reason' => 'The cash couriers owe the shop, and the statements it is counted against: refused to a restricted employee, every action `unavailable` (StaffOrderRoutes). It reads no product.'],
        'App\Http\Controllers\Admin\Order\ExchangeController' => ['slice' => 'slice 2', 'reason' => 'Sends the other one of an exchange, by the id of the refund request (StaffOrderRoutes). It names no product.'],
        'App\Http\Controllers\Admin\Order\MarksOfAnOrderController' => ['slice' => 'slice 2', 'reason' => 'Answers a mark on one order, by the id of the order (StaffOrderRoutes). It reads no product.'],
        'App\Http\Controllers\Admin\Order\MoneyOfCancelledOrderController' => ['slice' => 'slice 2', 'reason' => 'The orders that were cancelled after they had been paid, in the employee\'s countries, and their money given back by the id of the order (StaffOrderRoutes). It reads no product.'],
        'App\Http\Controllers\Admin\Order\OrderPapersController' => ['slice' => 'slice 2', 'reason' => 'Prints the papers of the orders it is given, every one of which must be the employee\'s (StaffOrderRoutes). It reads no product.'],
        'App\Http\Controllers\Admin\Order\OrderStaffNoteController' => ['slice' => 'slice 2', 'reason' => 'Writes a word of the staff on one order, by the id of the order (StaffOrderRoutes). It reads no product.'],
        'App\Http\Controllers\Admin\Order\PayLaterPromiseController' => ['slice' => 'slice 3', 'reason' => 'The buy-now-pay-later payments that wait for a person, unavailable to a restricted employee (StaffOrderRoutes). It reads no product.'],
        'App\Http\Controllers\Admin\Customer\CustomerController' => ['slice' => 'slice 3', 'reason' => 'Lists the orders and refund requests of a customer and counts the orders of each customer (StaffOrderRoutes). It reads no product.'],
        'App\Http\Controllers\Admin\Deliveryman\DeliveryManController' => ['slice' => 'slice 3', 'reason' => 'Lists the orders, the earnings and the status history of a delivery man (StaffOrderRoutes). It reads no product.'],
        'App\Http\Controllers\Admin\Deliveryman\DeliveryManCashCollectController' => ['slice' => 'slice 3', 'reason' => 'The cash a rider holds and its collection, by the currency of the cash (StaffOrderRoutes). It reads no product.'],
        'App\Http\Controllers\Admin\Deliveryman\DeliverymanWithdrawController' => ['slice' => 'slice 3', 'reason' => 'The withdrawal requests of riders, by the currency each names (StaffOrderRoutes). It reads no product.'],
        'Modules\TaxModule\app\Http\Controllers\Admin\Reports\AdminTaxReportController' => ['slice' => 'slice 3', 'reason' => 'The tax report sums the taxes of the orders of the employee\'s countries (StaffOrderRoutes). It reads no product.'],
        'Modules\TaxModule\app\Http\Controllers\Admin\Reports\VendorTaxReportController' => ['slice' => 'slice 3', 'reason' => 'The vendor tax reports sum the orders and taxes of the employee\'s countries (StaffOrderRoutes). They read no product.'],
        'App\Http\Controllers\Admin\OrderReportController' => ['slice' => 'slice 3', 'reason' => 'The order report sums the orders of the employee\'s countries (StaffOrderRoutes). It reads no product.'],
        'App\Http\Controllers\Admin\ExpenseTransactionReportController' => ['slice' => 'slice 3', 'reason' => 'The expense transaction report sums the discounts and delivery expenses of the orders of the employee\'s countries (StaffOrderRoutes). It reads no product.'],
        'App\Http\Controllers\Admin\Report\RefundTransactionController' => ['slice' => 'slice 3', 'reason' => 'The refund transaction report lists the money records of the refunds about a line of the employee\'s countries (StaffOrderRoutes). It reads no product.'],
        'App\Http\Controllers\Admin\Customer\CustomerWalletController' => ['slice' => 'slice 3', 'reason' => 'The wallet report and a customer\'s wallet movements, narrowed by the market each ledger row records (StaffCountryLedgerScope; StaffOrderRoutes). It reads no product.'],
        'App\Http\Controllers\Admin\Customer\CustomerLoyaltyController' => ['slice' => 'slice 3', 'reason' => 'A customer\'s loyalty movements, narrowed the same way (StaffCountryLedgerScope; StaffOrderRoutes). It reads no product.'],
        'App\Http\Controllers\Admin\Marketplace\FulfillmentController' => ['slice' => 'slice 5', 'reason' => 'The pick, pack and ship queue of the marketplace: a fulfilment names an ORDER and reads no product of its own (StaffMarketplaceRoutes).'],
        'App\Http\Controllers\Admin\Marketplace\SellerScorecardController' => ['slice' => 'slice 5', 'reason' => 'The seller scorecard, refused rather than narrowed: its figures are a seller\'s across the whole platform and it reads no product of its own (StaffMarketplaceRoutes, every action `unavailable`).'],
        'App\Http\Controllers\Admin\Marketplace\SettlementController' => ['slice' => 'slice 5', 'reason' => 'The settlements, refused rather than narrowed: a seller\'s money is not split by market and the page reads no product (StaffMarketplaceRoutes, every action `unavailable`).'],
        'App\Http\Controllers\Admin\Marketplace\SettlementPapersController' => ['slice' => 'slice 5', 'reason' => 'The bank file and the papers of the settlements, refused rather than narrowed, as the settlements themselves are: one file pays shops of every market (StaffMarketplaceRoutes, every action `unavailable`).'],
        'App\Http\Controllers\Admin\Product\ProductQuestionController' => ['slice' => 'slice 5', 'reason' => 'What customers ask about a product. The questions are read through their own model: the list holds those about products of the employee\'s countries, and one is answered, hidden or deleted by its id (StaffMarketplaceRoutes).'],
        'App\Http\Controllers\Admin\Promotion\FeaturedDealController' => ['slice' => 'slice 4', 'reason' => 'The featured deals are rows of the same table as the flash deals: the list shows the ones that run in a market of the employee\'s, and editing one or switching it needs every market it runs in (StaffPromotionRoutes, a:234). It reads no product: a deal\'s products are managed on the flash deal\'s screen.'],
        'App\Http\Controllers\Admin\Promotion\ClearanceSaleVendorOfferController' => ['slice' => 'slice 4', 'reason' => 'The clearance sales of the shops: the list holds the ones that run in a market of the employee\'s, the picker the ones they may change, and putting one on the home page, switching it or taking it off needs every market it runs in (StaffPromotionRoutes, a:234). It reads no product.'],
        'App\Http\Controllers\Admin\Promotion\ClearanceSalePrioritySetupController' => ['slice' => 'slice 4', 'reason' => 'The order the clearance offers are shown in, which every market shares, so it is for an employee of every market (StaffPromotionRoutes, a:234). It reads no product.'],
        'App\Http\Controllers\Admin\Settings\PrioritySetupController' => ['slice' => 'slice 4', 'reason' => 'The order the lists of the shop are shown in. The box of the deals\' pages orders the products of every market\'s deals, so it is for an employee of every market (StaffPromotionRoutes, a:234); the general screen orders no promotion. It reads no product.'],
        'App\Http\Controllers\Admin\Settings\ThemeManagementController' => ['slice' => 'slice 4', 'reason' => 'The theme library, its versions, sections, blocks and assets, and the version EXPORT, each judged by the market of the theme it names (`themes.storefront_country`, F-01; StaffPromotionRoutes). It reads no product: a theme is a shop front, not a catalogue.'],
        'App\Http\Controllers\Admin\Settings\ThemeSettingsController' => ['slice' => 'slice 4', 'reason' => 'The global styles of a theme version -- its branding, colours, typography and layout -- judged by the market of the theme the version it names belongs to (`themes.storefront_country`, F-01; StaffPromotionRoutes, F-15). It reads no product: a palette is a shop front, not a catalogue.'],
        'App\Http\Controllers\Admin\Settings\ThemeStudioController' => ['slice' => 'slice 4', 'reason' => 'The theme studio: the look of a draft, its steps back and forward, and a copy of sections into another market\'s draft, judged by the market of the theme the version it names belongs to, and by the target market as well for the copy (`themes.storefront_country`, F-01; StaffPromotionRoutes, F-033). It reads no product: a look is a shop front, not a catalogue.'],
        'App\Http\Controllers\Admin\Settings\AppBuilderController' => ['slice' => 'slice 4', 'reason' => 'The App Builder: its screens are left whole, and renaming or deleting a page is judged by the market of the theme that page belongs to (`experience_pages.theme_id` -> `themes.storefront_country`, F-01; StaffPromotionRoutes, F-15). It reads no product: a page of the shop front holds no catalogue of its own.'],
        'App\Http\Controllers\Admin\Wholesale\WholesaleMemberController' => ['slice' => 'slice 5', 'reason' => 'The wholesale buyers of a market. It names no product (StaffMarketplaceRoutes).'],
        'App\Http\Controllers\Admin\Wholesale\WholesaleReportController' => ['slice' => 'slice 5', 'reason' => 'What the wholesale of a market came to. It names no product (StaffMarketplaceRoutes).'],
        'App\Http\Controllers\Admin\Wholesale\WholesaleRequestController' => ['slice' => 'slice 5', 'reason' => 'Who asks for a place in a group of a market. It names no product (StaffMarketplaceRoutes).'],
    ];

    /** @return array<string, int> how many controllers there are of each status: scoped in slice 1, 2, 3, 4 and 5, not needed, out */
    public static function countsByStatus(): array
    {
        $counts = ['slice 1' => 0, 'slice 2' => 0, 'slice 3' => 0, 'slice 4' => 0, 'slice 5' => 0, 'slice 6' => 0, self::NOT_NEEDED => 0, self::OUT => 0];
        foreach (self::CONTROLLERS as $entry) {
            $counts[self::statusKeyOf($entry)]++;
        }

        return $counts;
    }

    /** @param array{class: string, slice: string|null} $entry */
    public static function statusKeyOf(array $entry): string
    {
        return $entry['class'] === self::SCOPED ? ($entry['slice'] === null ? 'slice 1' : $entry['slice']) : $entry['class'];
    }
}
