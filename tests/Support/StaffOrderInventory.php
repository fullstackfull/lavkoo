<?php

namespace Tests\Support;

use App\Http\Controllers\Admin\ChattingController;
use App\Http\Controllers\Admin\Customer\CustomerController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DashboardFiguresController;
use App\Http\Controllers\Admin\Deliveryman\DeliveryManCashCollectController;
use App\Http\Controllers\Admin\Deliveryman\DeliveryManController;
use App\Http\Controllers\Admin\Deliveryman\DeliverymanWithdrawController;
use App\Http\Controllers\Admin\ExpenseTransactionReportController;
use App\Http\Controllers\Admin\Fulfillment\ProviderFulfillmentController;
use App\Http\Controllers\Admin\Marketplace\FulfillmentController;
use App\Http\Controllers\Admin\Marketplace\PurchaseOrderController;
use App\Http\Controllers\Admin\Marketplace\ReturnLogisticsController;
use App\Http\Controllers\Admin\Marketplace\SlaController;
use App\Http\Controllers\Admin\MyFatoorah\SettingsController as MyFatoorahSettingsController;
use App\Http\Controllers\Admin\OperationalCosts\ProfitabilityController;
use App\Http\Controllers\Admin\Order\DeliverySyriaDispatchController;
use App\Http\Controllers\Admin\Order\OrderController;
use App\Http\Controllers\Admin\Order\OrderEditController;
use App\Http\Controllers\Admin\Order\PayLaterOrderController;
use App\Http\Controllers\Admin\Order\PayLaterPromiseController;
use App\Http\Controllers\Admin\Order\RefundController;
use App\Http\Controllers\Admin\OrderReportController;
use App\Http\Controllers\Admin\POS\POSController;
use App\Http\Controllers\Admin\POS\POSOrderController;
use App\Http\Controllers\Admin\Product\ProductController;
use App\Http\Controllers\Admin\Product\ReviewController;
use App\Http\Controllers\Admin\ProductReportController;
use App\Http\Controllers\Admin\Report\RefundTransactionController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\SalesChannels\ChannelOrderController;
use App\Http\Controllers\Admin\Fulfillment\TorodMatchingController;
use App\Http\Controllers\Admin\GroupMessagesController;
use App\Http\Controllers\Admin\Marketplace\BatchController;
use App\Http\Controllers\Admin\Marketplace\ReconciliationController;
use App\Http\Controllers\Admin\Order\CourierCashController;
use App\Http\Controllers\Admin\Order\ExchangeController;
use App\Http\Controllers\Admin\Order\MarksOfAnOrderController;
use App\Http\Controllers\Admin\Order\MoneyOfCancelledOrderController;
use App\Http\Controllers\Admin\Order\OrderPapersController;
use App\Http\Controllers\Admin\Order\OrderStaffNoteController;
use App\Http\Controllers\Admin\Profiles\CommissionLineController;
use App\Http\Controllers\Admin\Profiles\CommissionStatementController;
use App\Http\Controllers\Admin\Profiles\ProfileCompareController;
use App\Http\Controllers\Admin\Profiles\ProfileLinkController;
use App\Http\Controllers\Admin\Settings\AbandonedCartSettingsController;
use App\Http\Controllers\Admin\Settings\BusinessSettingsController;
use App\Http\Controllers\Admin\Settings\InhouseShopController;
use App\Http\Controllers\Admin\Settings\OrderSettingsController;
use App\Http\Controllers\Admin\Storefront\MarketSetupController;
use App\Http\Controllers\Admin\Telemetry\AnalyticsController;
use App\Http\Controllers\Admin\TransactionReportController;
use App\Http\Controllers\Admin\V2AdvancedSearchController;
use App\Http\Controllers\Admin\Vendor\VendorController;
use App\Http\Controllers\Admin\VendorProductSaleReportController;
use Modules\TaxModule\app\Http\Controllers\Admin\Reports\AdminTaxReportController;
use Modules\TaxModule\app\Http\Controllers\Admin\Reports\VendorTaxReportController;

/**
 * Every controller of the admin panel that reads orders, their lines, their money records, refunds or the earnings and counters made of them, or names an order, and what a staff
 * country scope does about it (GCC-14c, slice 3). The table is exact, in the way of StaffProductInventory: a controller the scan finds that is not here fails, an entry whose
 * controller no longer reads orders fails, and so does an entry without a reason or with a slice nobody named. The same table is in docs/gcc/GCC-14C-STAFF-COUNTRY-SCOPES.md,
 * and a test keeps the two in step.
 *
 * `scoped`: a slice narrows it (App\Services\Staff\StaffOrderRoutes holds the rules): slice 2 for the order, POS and refund screens, slice 3 for the screens that read orders.
 * `not_needed`: it must keep seeing every order, or it holds no order row. `out`: it still shows every country's orders to a restricted employee; the slice that takes it is
 * named, or `owner` when what it shows cannot be told apart by country and the owner has to decide what an employee may see. `by` names what narrows a controller whose
 * rules are NOT in StaffOrderRoutes: the header search, which narrows what it hands back rather than its query, the promotion screens, whose own registry carries the
 * order subject for the one page of slice 4 that counts orders, and `the page itself`, which is about something else and counts some orders beside it: it asks for the
 * employee's countries right before it reads them (StaffCountryScope::readAsTheEmployee).
 */
final class StaffOrderInventory
{
    public const SCOPED = 'scoped';

    public const NOT_NEEDED = 'not_needed';

    public const OUT = 'out';

    /** The slices that follow slice 3, in the order proposed, and the decisions that wait for the owner. */
    public const SLICES = [
        'slice 3' => 'the rest of the order reads, the shared layout, the dashboard and the reports',
        'slice 4' => 'promotions and storefront content: deals, banners, themes, the SEO pages and the site map',
        'slice 5' => 'vendors, reviews and the marketplace operations',
        'slice 6' => 'integrations and costs: sales channels, fulfilment providers and the operational costs',
        'owner' => 'figures that cannot be told apart by country, until the owner says what an employee may see',
    ];

    /** @var array<class-string, array{class: string, slice: string|null, reason: string}> */
    public const CONTROLLERS = [
        OrderController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 2',
            'reason' => 'Every order screen: the lists per status with their filters and counters, the exports, the details with the neighbours of an order, and every action on an order. Every action has a rule in StaffOrderRoutes.',
        ],
        OrderEditController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 2',
            'reason' => 'The order edit: the order is looked up by id, the product picker is narrowed by the product scope and a product of another country is refused. Every action has a rule in StaffOrderRoutes.',
        ],
        DeliverySyriaDispatchController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 2',
            'reason' => 'Dispatches an order to the Delivery Syria courier by its id: an order route like the order screens. Every action has a rule in StaffOrderRoutes.',
        ],
        PayLaterOrderController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 2',
            'reason' => 'Takes, sends back or gives up the money a buy-now-pay-later provider promised for one order, by the id of the order. Every action has a rule in StaffOrderRoutes.',
        ],
        PayLaterPromiseController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 3',
            'reason' => 'The buy-now-pay-later payments nobody\'s order explains: most have no order, so there is nothing to judge a restricted employee\'s countries by, and every action answers them that it is unavailable.',
        ],
        RefundController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 2',
            'reason' => 'The refund requests: the lists, their exports, the details and the decision follow the order line each request is about. Every action has a rule in StaffOrderRoutes.',
        ],
        POSController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 2',
            'reason' => 'The POS grid lists the products of the employee\'s countries and the filter of the POS orders reads the orders of the scope. Every action has a rule in StaffOrderRoutes.',
        ],
        POSOrderController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 2',
            'reason' => 'Places a POS order only when every product of the cart is the employee\'s, and forwards a reader of one POS order to the orders screen, which the order.route:id rule narrows before the forward. Every action has a rule in StaffOrderRoutes.',
        ],
        CustomerController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 3',
            'reason' => 'The list of customers counts the orders of each, the screen of one customer lists their orders and counts their refund requests, and the export holds their orders: all in the employee\'s countries. A customer belongs to no country, so the list of customers is not narrowed. Every action has a rule in StaffOrderRoutes.',
        ],
        DeliveryManController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 3',
            'reason' => 'The orders, the earnings per order and the status history of a delivery man, and the status history of an order by its number, in the employee\'s countries. The wallet overview and the ratings of a delivery man are unavailable to a restricted employee. Every action has a rule in StaffOrderRoutes.',
        ],
        VendorController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 3',
            'reason' => 'The orders of a vendor and their export, an order read by its number, the money records of a vendor and the order counts of the list of vendors, in the employee\'s countries. The request is bound for the whole controller, so the product tab of a vendor lists the employee\'s countries too. Every action has a rule in StaffOrderRoutes.',
        ],
        DashboardController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 3',
            'reason' => 'The counters, earnings and graphs, the top lists and the real-time poller of the dashboard read the orders, lines, money records and refunds of the employee\'s countries. The wallets (the admin wallet, the top vendors by earning, the auction wallet) cannot be told apart by country and are not shown to a restricted employee. Every action has a rule in StaffOrderRoutes.',
        ],
        DashboardFiguresController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 3',
            'reason' => 'What a period sold, how the money was shared, the stages, hours and channels of its orders and its best products, all counted from the orders and money records of the employee\'s countries. The goal of a market is set by those who see the whole platform. Every action has a rule in StaffOrderRoutes.',
        ],
        OrderReportController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 3',
            'reason' => 'The order report, its totals and its charts sum the orders of the employee\'s countries. Every action has a rule in StaffOrderRoutes.',
        ],
        ReportController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 3',
            'reason' => 'The earning reports sum the orders, their money records and refunds of the employee\'s countries, and its export by vendor does the same. The vendor earning report is made of the wallets of the vendors and is unavailable to a restricted employee. Every action has a rule in StaffOrderRoutes.',
        ],
        TransactionReportController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 3',
            'reason' => 'The order transaction report lists and sums the money records of the orders of the employee\'s countries. The wallet bonus tab, its sheet and its paper read the customers\' ledger, each row by the country it records. Every action has a rule in StaffOrderRoutes.',
        ],
        ExpenseTransactionReportController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 3',
            'reason' => 'The expense transaction report lists and sums the discounts and delivery expenses of the orders of the employee\'s countries. Every action has a rule in StaffOrderRoutes.',
        ],
        RefundTransactionController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 3',
            'reason' => 'The refund transaction report lists the money records of the refunds about a line of the employee\'s countries. Every action has a rule in StaffOrderRoutes.',
        ],
        VendorProductSaleReportController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 3',
            'reason' => 'The vendor sales report sums the orders, lines and refund money records of the employee\'s countries. Every action has a rule in StaffOrderRoutes.',
        ],
        ProductReportController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 3',
            'reason' => 'The all-products report sums the sales of the order lines of the employee\'s countries, for the products of their countries. Every action has a rule in StaffOrderRoutes.',
        ],
        AnalyticsController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 3',
            'reason' => 'The analytics screens count visits, orders and revenue from rollups that carry no country of the shop, so they cannot be told apart by country: every action is unavailable to a restricted employee until the owner decides what they may see. Every action has a rule in StaffOrderRoutes.',
        ],
        AdminTaxReportController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 3',
            'reason' => 'The tax report and its details and exports sum the taxes of the money records of the orders of the employee\'s countries. Every action has a rule in StaffOrderRoutes.',
        ],
        VendorTaxReportController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 3',
            'reason' => 'The vendor tax reports and their exports sum the orders and taxes of the employee\'s countries; the raw sum over the orders table is narrowed by the same rule. Every action has a rule in StaffOrderRoutes.',
        ],
        ProductController::class => [
            'class' => self::NOT_NEEDED, 'slice' => null,
            'reason' => 'Counts the order lines of a product the employee works with: the lines of their own products, narrowed by the product scope of slice 1. It lists no order.',
        ],
        TorodMatchingController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 6', 'by' => 'the integration screens',
            'reason' => 'The Torod matching reads orders twice through the helpers of its own services: the city review reads the shipping-address snapshots of the HELD shipments whose city is unmapped (ProviderCityReview), and approving a match counts the orders still depending on the provider the product has now (ProductProviderAssignmentService::activeOperations). Both belong to the ACCOUNT the page is for, like the list they are about: every one of its thirteen actions is `carrier_account` in StaffIntegrationRoutes.',
        ],
        AbandonedCartSettingsController::class => [
            'class' => self::NOT_NEEDED, 'slice' => null,
            'reason' => 'The abandoned-cart reminder is one setting of the installation -- one idle window, one maximum age, one minimum cart value -- and the two figures the page shows are the platform\'s counts: the reminders sent, clicked and recovered, and how many carts are pending now. The pending count asks each candidate\'s orders whether they have already bought (AbandonedCartService), which is the order read the scan finds; it lists no order and names none, and the settings family of the admin panel is outside the six slices, as the refund setup and the order settings pages beside it are.',
        ],
        BusinessSettingsController::class => [
            'class' => self::NOT_NEEDED, 'slice' => null,
            'reason' => 'The refund setup page is a setting of the shop. It reads no order.',
        ],
        OrderSettingsController::class => [
            'class' => self::NOT_NEEDED, 'slice' => null,
            'reason' => 'The order settings page is a setting of the shop. It reads no order.',
        ],
        PurchaseOrderController::class => [
            'class' => self::NOT_NEEDED, 'slice' => null,
            'reason' => 'Purchase orders to suppliers are not customer orders: they have no order, no order line and no country of their own.',
        ],
        MarketSetupController::class => [
            'class' => self::NOT_NEEDED, 'slice' => null,
            'reason' => 'One question of the numbering of the invoices: whether an order of the company was already placed on the day its numbers are to start (SellingCompanyWriter). It lists no order, answers yes or no, and the setup of a market is judged by the country in its own path, as every screen of the storefronts is (StorefrontPermissionService).',
        ],
        DeliveryManCashCollectController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 3',
            'reason' => 'The platform takes the cash a rider is holding. A rider belongs to no market, so what is judged is the currency of the cash: with the money switch on an employee sees and collects a rider\'s cash in the currencies whose every market is theirs, and nothing of it while a rider has one wallet for the money of every market. With that switch off the screen names no order and is not narrowed. Every action has a rule in StaffOrderRoutes.',
        ],
        DeliverymanWithdrawController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 3',
            'reason' => 'The withdrawal requests of riders: with the money switch on the list, its export, the details and the decision follow the currency the request names, and a request that names none is refused to a restricted employee. With that switch off they are not narrowed. Every action has a rule in StaffOrderRoutes.',
        ],
        InhouseShopController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 4', 'by' => 'the promotion screens',
            'reason' => 'The in-house shop page counts the in-house orders. Narrowed in slice 4 by the `list:orders` part of its rule in StaffPromotionRoutes, which is the slice that took the page: an order and a product are two subjects, and one middleware carries both.',
        ],
        FulfillmentController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 5', 'by' => 'the marketplace screens',
            'reason' => 'The marketplace fulfilments are shipments of orders. Narrowed in slice 5 through the order each one ships (StaffCountryOrderScope on OrderFulfillment, subject `fulfillments`), and opening, advancing or cancelling one is judged by that order. Only the queue is narrowed: the service that opens one has to see the fulfilments an order already has, whatever market they are in. Every action has a rule in StaffMarketplaceRoutes.',
        ],
        ReturnLogisticsController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 5', 'by' => 'the marketplace screens',
            'reason' => 'A marketplace return names an order, a line, a product or several of those, and is judged by whichever it names; the queue is narrowed through the order each return is of. Every action has a rule in StaffMarketplaceRoutes.',
        ],
        ReviewController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 5', 'by' => 'the marketplace screens',
            'reason' => 'The reviews list loads the order behind a review, and the review itself is narrowed by the market of its PRODUCT -- which is the market of the review, and the one key a review always has, since a review may name no order. Every action has a rule in StaffMarketplaceRoutes.',
        ],
        ProviderFulfillmentController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 6', 'by' => 'the integration screens',
            'reason' => 'A provider shipment is a shipment of one order, so it follows that order where a screen asked to be narrowed (StaffCountryOrderScope on ProviderFulfillment, subject `provider_fulfillments`), and an action on one is judged by the order it ships. The provider API logs are the provider\'s traffic for the whole platform and are refused. Every action has a rule in StaffIntegrationRoutes.',
        ],
        ChannelOrderController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 6', 'by' => 'the integration screens',
            'reason' => 'A channel order belongs to its ACCOUNT, not to an order of ours: order_id stays NULL until we take responsibility for fulfilling it, so the account is the key the row always has. Narrowed in slice 6 by the account (StaffCountryChannelAccountScope). Every action has a rule in StaffIntegrationRoutes.',
        ],
        ProfitabilityController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 6', 'by' => 'the cost screens',
            'reason' => 'The profit page of ONE sale names an order of ours or a channel order and is judged by whichever it names. The LIST and its export are read by SaleDocumentReader with the query builder and the rollup has no market dimension, so both are refused together rather than narrowing a page whose export hands over every market. Every action has a rule in StaffCostRoutes.',
        ],
        ChattingController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 3', 'by' => 'the page itself',
            'reason' => 'Beside a conversation stand the figures of the person who writes: the orders a delivery man has on the way, what he delivered and his last orders, and a customer\'s own. WhatIsKnownOfWhoWrites reads them in the employee\'s countries, and only for an employee who may read orders at all; the conversations carry no country and are not narrowed.',
        ],
        SlaController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 5', 'by' => 'the page itself',
            'reason' => 'The page of the deadlines counts the orders that still wait for their shop, by the time they have left. OrdersAgainstTheClock counts them in the employee\'s countries; the deadlines are one setting of the marketplace and the breaches are the shops\' own.',
        ],
        MyFatoorahSettingsController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 6', 'by' => 'the integration screens',
            'reason' => 'A payment ATTEMPT names a payment_request_id and not an order -- the order does not exist yet when the attempt is made -- so no row of this monitor can be told apart by market, while its actions refund money and re-run webhooks. Settled in slice 6 by a REFUSAL: every action is `unavailable` in StaffIntegrationRoutes.',
        ],
        CourierCashController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 2',
            'reason' => 'The cash couriers owe the shop for the orders they delivered, and the statements it is counted against. A statement of a courier holds the orders of every country, so every action answers a restricted employee that it is unavailable. Every action has a rule in StaffOrderRoutes.',
        ],
        ExchangeController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 2',
            'reason' => 'Sends the other one of an exchange as an order of its own, by the id of the refund request, which must be the employee\'s. Every action has a rule in StaffOrderRoutes.',
        ],
        MarksOfAnOrderController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 2',
            'reason' => 'Answers a mark the shop put on one order, by the id of the order. Every action has a rule in StaffOrderRoutes.',
        ],
        MoneyOfCancelledOrderController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 2',
            'reason' => 'The orders that were cancelled after they had been paid: the list is narrowed to the employee\'s countries, and the money is given back by the id of the order. Every action has a rule in StaffOrderRoutes.',
        ],
        OrderPapersController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 2',
            'reason' => 'The invoices and packing slips of the orders it is given: one order outside the employee\'s countries refuses the whole request. Every action has a rule in StaffOrderRoutes.',
        ],
        OrderStaffNoteController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 2',
            'reason' => 'Writes a word of the staff on one order, by the id of the order. Every action has a rule in StaffOrderRoutes.',
        ],
        BatchController::class => [
            'class' => self::SCOPED, 'slice' => 'slice 5', 'by' => 'the marketplace screens',
            'reason' => 'The page of one batch lists the orders that still have units of it. The batch is judged by its product, and the orders beside it are narrowed to the employee\'s own (`batch.route:id` and `list:orders` in StaffMarketplaceRoutes).',
        ],
        ReconciliationController::class => [
            'class' => self::NOT_NEEDED, 'slice' => null,
            'reason' => 'Beside the payments that wait for a person it names the orders they paid for. PaymentCases narrows both itself: the payments by the market each records, the orders as the employee\'s own lists show them. The books, the last runs and the gateway statement are of every country at once, so an employee of some countries is told whether they agree and not whose figure differs.',
        ],
        GroupMessagesController::class => [
            'class' => self::NOT_NEEDED, 'slice' => null,
            'reason' => 'The messages to groups of the employee\'s own markets (OperatorMarkets). Orders are read for one figure beside each message, how many of those who opened it ordered within a week; no order is listed or named.',
        ],
        CommissionLineController::class => [
            'class' => self::NOT_NEEDED, 'slice' => null,
            'reason' => 'What each line of an order came to for somebody. What a person earns comes from every country at once, so CommissionPages refuses every page of it to an employee of some countries.',
        ],
        CommissionStatementController::class => [
            'class' => self::NOT_NEEDED, 'slice' => null,
            'reason' => 'What each person is to be paid, and the orders of one statement. CommissionPages refuses every page of it to an employee of some countries.',
        ],
        ProfileCompareController::class => [
            'class' => self::NOT_NEEDED, 'slice' => null,
            'reason' => 'The people of the shop beside each other, by the orders each brought. PeopleCompared is handed the countries of the employee and counts the orders of those alone; what people earn is left out for an employee of some countries, because it comes from every country at once.',
        ],
        ProfileLinkController::class => [
            'class' => self::NOT_NEEDED, 'slice' => null,
            'reason' => 'The figures and the last orders of one person\'s links. CreditFigures and CreditSheet are handed the countries of the employee, so the figures, the list and the file hold the orders of those alone.',
        ],
        'App\Http\Controllers\Admin\Fulfillment\CarrierPlacesController' => [
            'class' => self::SCOPED, 'slice' => 'slice 6', 'by' => 'the integration screens',
            'reason' => 'The places a carrier delivers to, with the count of orders waiting for one. Every action has a rule in StaffIntegrationRoutes.',
        ],
        'App\Http\Controllers\Admin\Fulfillment\CarrierStockController' => [
            'class' => self::SCOPED, 'slice' => 'slice 6', 'by' => 'the integration screens',
            'reason' => 'What lies at a carrier and what is promised from it, by account. Every action has a rule in StaffIntegrationRoutes.',
        ],
        'App\Http\Controllers\Admin\Fulfillment\OtoParcelController' => [
            'class' => self::SCOPED, 'slice' => 'slice 6', 'by' => 'the integration screens',
            'reason' => 'The parcels OTO carries, each by its order. Every action has a rule in StaffIntegrationRoutes.',
        ],
        'App\Http\Controllers\Admin\Fulfillment\WhoShips\ParcelsOfAnOrderController' => [
            'class' => self::SCOPED, 'slice' => 'slice 6', 'by' => 'the integration screens',
            'reason' => 'The parcels of one order and the choice of their carrier, by the order. Every action has a rule in StaffIntegrationRoutes.',
        ],
        'App\Http\Controllers\Admin\Marketplace\SuggestedOrderController' => [
            'class' => self::SCOPED, 'slice' => 'slice 5', 'by' => 'the marketplace screens',
            'reason' => 'What to buy again, by market, on the page and as a file. Every action has a rule in StaffMarketplaceRoutes.',
        ],
        'App\Http\Controllers\Admin\Odoo\Documents\OdooDocumentController' => [
            'class' => self::SCOPED, 'slice' => 'slice 6', 'by' => 'the integration screens',
            'reason' => 'The documents of one order in Odoo, by the order. Every action has a rule in StaffIntegrationRoutes.',
        ],
        'App\Http\Controllers\Admin\Odoo\Expenses\ExpenseController' => [
            'class' => self::NOT_NEEDED, 'slice' => null,
            'reason' => 'The expenses of a market, with their papers and files. ExpenseAccess gives every query the companies the employee may see, and another one answers 404.',
        ],
        'App\Http\Controllers\Admin\Odoo\Purchases\DirectOrderController' => [
            'class' => self::SCOPED, 'slice' => 'slice 6', 'by' => 'the cost screens',
            'reason' => 'An order a supplier sends to the customer, by the order. Every action has a rule in StaffCostRoutes.',
        ],
        'App\Http\Controllers\Admin\Odoo\Purchases\SaleController' => [
            'class' => self::SCOPED, 'slice' => 'slice 6', 'by' => 'the cost screens',
            'reason' => 'What a sale of a supplier came to, by the order. Every action has a rule in StaffCostRoutes.',
        ],
        'App\Http\Controllers\Admin\Odoo\StockAndOrders\SaleSettingsController' => [
            'class' => self::SCOPED, 'slice' => 'slice 6', 'by' => 'the integration screens',
            'reason' => 'How a sale of a company is written into Odoo. Every action has a rule in StaffIntegrationRoutes.',
        ],
        'App\Http\Controllers\Admin\Odoo\StockAndOrders\SetAsideController' => [
            'class' => self::SCOPED, 'slice' => 'slice 6', 'by' => 'the integration screens',
            'reason' => 'Orders and deliveries of Odoo set aside for a person, each of one company. Every action has a rule in StaffIntegrationRoutes.',
        ],
        'App\Http\Controllers\Admin\Odoo\StockAndOrders\ShelfController' => [
            'class' => self::SCOPED, 'slice' => 'slice 6', 'by' => 'the integration screens',
            'reason' => 'Which store of Odoo counts the pieces of a shelf of a company. Every action has a rule in StaffIntegrationRoutes.',
        ],
        'App\Http\Controllers\Admin\Payments\PayPlanDeskController' => [
            'class' => self::NOT_NEEDED, 'slice' => null,
            'reason' => 'The plans of paying later of one market, tried on an order. MarketsOfTheShop takes only a market the employee holds, and any other answers 404.',
        ],
        'App\Http\Controllers\Admin\Payments\RefundForAPersonController' => [
            'class' => self::NOT_NEEDED, 'slice' => null,
            'reason' => 'Money a person has to give back by hand, each of one order and market. MarketsOfTheShop takes only a market the employee holds, and any other answers 404.',
        ],
        'App\Http\Controllers\Admin\Fulfillment\ParcelStepsController' => [
            'class' => self::SCOPED, 'slice' => 'slice 6', 'by' => 'the integration screens',
            'reason' => 'The steps of one parcel: asking for it, looking and settling, by its order. Every action has a rule in StaffIntegrationRoutes.',
        ],
        'App\Http\Controllers\Admin\Fulfillment\WhoShips\BookedThereController' => [
            'class' => self::SCOPED, 'slice' => 'slice 6', 'by' => 'the integration screens',
            'reason' => 'A parcel booked on the page of the company, brought to an order of the market of the account. Every action has a rule in StaffIntegrationRoutes.',
        ],
        'App\Http\Controllers\Admin\Fulfillment\WishesOfAParcelController' => [
            'class' => self::SCOPED, 'slice' => 'slice 6', 'by' => 'the integration screens',
            'reason' => 'What a carrier is asked for one parcel or one order, by its id. Every action has a rule in StaffIntegrationRoutes.',
        ],
    ];

    /**
     * Controllers that reach orders or their money only through a service or a trait the scan does not read, found by hand. They are not checked against the scan, only against
     * the route table: a controller that is gone from it fails the guard.
     *
     * @var array<class-string, array{slice: string, reason: string, class?: string}>
     */
    public const READ_THROUGH_SERVICES = [
        'App\Http\Controllers\Admin\V2AdvancedSearchController' => ['class' => self::SCOPED, 'slice' => 'slice 3', 'by' => 'the search', 'reason' => 'The header search of the new layout finds an order or a refund request by its number only when it is the employee\'s, and a product only when it is one of their countries\'. It narrows what it hands back, with no middleware: it fills a cache every employee shares (App\Services\Staff\StaffSearchHits).'],
        'App\Http\Controllers\Admin\AdvancedSearchController' => ['class' => self::SCOPED, 'slice' => 'slice 3', 'by' => 'the search', 'reason' => 'The header search of the classic layout is the same search as the new one (StaffSearchHits): an order or a refund request is found only when it is the employee\'s, with no middleware.'],
        'App\Http\Controllers\Admin\InhouseProductSaleController' => ['class' => self::SCOPED, 'slice' => 'slice 3', 'reason' => 'The in-house sales report counts the sales of the order lines of the employee\'s countries through the product repository, for their products. Every action has a rule in StaffOrderRoutes.'],
        'App\Http\Controllers\Admin\Customer\CustomerWalletController' => ['class' => self::SCOPED, 'slice' => 'slice 3', 'reason' => 'The wallet report and a customer\'s wallet movements. The reason they were the owner\'s to decide -- "they carry no order and no country" -- stopped being true when wallet_transactions gained storefront_country: each row records its own market, so a restricted employee is shown the movements of their markets through StaffCountryLedgerScope. The bonus setup is the platform\'s own configuration and lists nothing. Every action has a rule in StaffOrderRoutes.'],
        'App\Http\Controllers\Admin\Customer\CustomerLoyaltyController' => ['class' => self::SCOPED, 'slice' => 'slice 3', 'reason' => 'A customer\'s loyalty movements, narrowed the same way through loyalty_point_transactions.storefront_country. Every action has a rule in StaffOrderRoutes.'],
        'App\Http\Controllers\Admin\HelpAndSupport\SupportTicketController' => ['class' => self::SCOPED, 'slice' => 'slice 3', 'by' => 'the page itself', 'reason' => 'Beside a support ticket stand the orders, the refunds and the money of the customer who wrote it (WhatIsKnownOfWhoWrites through CustomerAtAGlance), read in the employee\'s countries as in the customer\'s own file; the tickets carry no country and are not narrowed.'],
        'App\Http\Controllers\Admin\Marketplace\SellerScorecardController' => ['class' => self::SCOPED, 'slice' => 'slice 5', 'by' => 'the marketplace screens', 'reason' => 'The scorecard of a seller is made of its orders of every country, through SellerScorecardService, which reads them with the QUERY BUILDER so no scope reaches them -- and which market\'s orders count towards a seller\'s tier is a question nobody has answered. Settled in slice 5 by a REFUSAL: `unavailable` in StaffMarketplaceRoutes, so a restricted employee is answered like for a page that does not exist rather than shown a platform total.'],
        'App\Http\Controllers\Admin\Marketplace\SettlementController' => ['class' => self::SCOPED, 'slice' => 'slice 5', 'by' => 'the marketplace screens', 'reason' => 'The settlements of the sellers are made of their orders of every country, through a vendor ledger keyed by seller, currency and legal entity and not by market (E-17.2 ships off), so a settlement cannot be split by country at all; and the separation of duties and the payment terms on that page change what happens in every market. Settled in slice 5 by a REFUSAL: every action is `unavailable` in StaffMarketplaceRoutes.'],
        'App\Http\Controllers\Admin\OperationalCosts\OverviewController' => ['class' => self::SCOPED, 'slice' => 'slice 6', 'reason' => 'The overview of the operational costs aggregates the profit of the orders of every country, and the rollup has no market dimension to narrow. Settled in slice 6 by a REFUSAL: `unavailable` in StaffCostRoutes, so an employee of one market is not shown a platform total as though it were theirs.'],
        'App\Http\Controllers\Admin\SalesChannels\ChannelAccountOperationsController' => ['class' => self::SCOPED, 'slice' => 'slice 6', 'reason' => 'Everything that CALLS a marketplace is an account\'s connection, so each action is judged by the market that account sells in (StaffCountryScope::coversEveryChannelAccount). An account whose settings name no country belongs to no market and is refused. Every action has a rule in StaffIntegrationRoutes.'],
    ];

    /**
     * Controllers a staff scope covers for orders that read no order themselves, so that the survey above does not hold them: the POS cart names a product, not an order.
     *
     * @var array<class-string, array{slice: string, reason: string}>
     */
    public const SCOPED_WITHOUT_ORDER_READS = [
        'App\Http\Controllers\Admin\POS\CartController' => ['slice' => 'slice 2', 'reason' => 'The POS cart takes, prices and counts a product by id and reads no order (StaffOrderRoutes).'],
        'App\Http\Controllers\Admin\ProductStockReportController' => ['slice' => 'slice 3', 'reason' => 'The stock report and its export list the products of the employee\'s countries and read no order (StaffOrderRoutes).'],
        'App\Http\Controllers\Admin\ProductWishlistReportController' => ['slice' => 'slice 3', 'reason' => 'The wishlist report and its export list the products of the employee\'s countries and read no order (StaffOrderRoutes).'],
    ];

    /** @return array<string, int> how many controllers there are of each status: scoped in slice 2, 3, 4 and 5, not needed, out */
    public static function countsByStatus(): array
    {
        $counts = ['slice 2' => 0, 'slice 3' => 0, 'slice 4' => 0, 'slice 5' => 0, 'slice 6' => 0, self::NOT_NEEDED => 0, self::OUT => 0];
        foreach (self::CONTROLLERS as $entry) {
            $counts[self::statusKeyOf($entry)]++;
        }

        return $counts;
    }

    /** @param array{class: string, slice: string|null} $entry */
    public static function statusKeyOf(array $entry): string
    {
        return $entry['class'] === self::SCOPED ? (string) $entry['slice'] : $entry['class'];
    }
}
