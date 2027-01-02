<?php

namespace Tests\Support;

/**
 * Everything of the admin side that runs away from the request, and what the employee's country scope has to do about each one (G-11,
 * GCC-14c): the queued jobs, the queued listeners and the bulk routes.
 *
 * It exists because a scope that stops at the controller is not a scope. A request is narrowed to the employee's countries; a queue worker
 * is a console process with no request and no employee, so a job started by a restricted employee runs with no scope at all unless it
 * carries one. The question for each entry is therefore not "is it narrowed" but "is there anything to narrow": a job whose payload names
 * one record reads nothing across countries, and one that rebuilds the whole platform was never an employee's decision to scope -- its
 * control is the permission on the route that starts it.
 *
 * Each class is listed with the category, how an employee can reach it (or that none can), and the reason. A job or listener added to
 * app/Jobs or app/Listeners, and a bulk route added to the admin panel, appears in the scan and fails StaffJobInventoryTest until somebody
 * classifies it here -- which is the point of the list.
 *
 * **Blind spot, stated rather than hidden:** reachability was derived by reading which files fire a listener's events and which dispatch a
 * job, so an event fired inside a service that an employee's screen calls reads as "no admin path" at first glance. The two of those found
 * by hand name the service in their reason.
 */
final class StaffJobInventory
{
    /** Its payload names one record. Nothing is read across countries, so the employee's scope has nothing to narrow. */
    public const ONE_RECORD = 'one record';

    /** It reaches every country by design. The control is the permission on the route that starts it, not a country scope. */
    public const PLATFORM_WIDE = 'platform wide';

    /** No admin path starts it: a customer, a seller, the clock or the queue does. */
    public const NOT_STAFF_STARTED = 'not staff started';

    /** A bulk route another inventory already classifies, named in the reason. */
    public const SCOPED_ELSEWHERE = 'scoped elsewhere';

    /** A bulk route an employee can run across countries with nothing narrowing it: the finding this list exists to surface. */
    public const NOT_YET_SCOPED = 'not yet scoped';

    /** @var array<string, array{class: string, started: string, reason: string}> */
    public const QUEUED = [
        'App\Jobs\DeliverSellerWebhook' => [
            'class' => self::NOT_STAFF_STARTED, 'started' => 'SellerWebhookDispatcher, the seller API and the retry command',
            'reason' => 'Delivers one seller\'s webhook to the URL that seller configured. It belongs to the shop, not to a country of the platform, and no admin screen dispatches it.',
        ],
        'App\Jobs\Fulfillment\CancelProviderFulfillment' => [
            'class' => self::NOT_STAFF_STARTED, 'started' => 'FulfillmentQueue',
            'reason' => 'Dispatched by the fulfilment queue for one shipment. It already carries the storefront of the request that queued it (A1-14, CarriesItsStorefront).',
        ],
        'App\Jobs\Fulfillment\DispatchProviderFulfillment' => [
            'class' => self::NOT_STAFF_STARTED, 'started' => 'FulfillmentQueue',
            'reason' => 'As CancelProviderFulfillment: one shipment, queued by the fulfilment machinery, carrying its storefront.',
        ],
        'App\Jobs\Fulfillment\ProcessProviderEvent' => [
            'class' => self::NOT_STAFF_STARTED, 'started' => 'FulfillmentQueue',
            'reason' => 'One webhook event of one provider, queued when the webhook arrives. No employee starts it.',
        ],
        'App\Jobs\Fulfillment\ReconcileProviderFulfillment' => [
            'class' => self::NOT_STAFF_STARTED, 'started' => 'FulfillmentQueue',
            'reason' => 'One shipment reconciled against its provider, queued by the recovery pass.',
        ],
        'App\Jobs\Fulfillment\RouteOrderFulfillment' => [
            'class' => self::NOT_STAFF_STARTED, 'started' => 'FulfillmentQueue',
            'reason' => 'Splits one order into its provider shipments, queued when the order reaches a dispatchable status.',
        ],
        'App\Jobs\RebuildProductSearchIndex' => [
            'class' => self::PLATFORM_WIDE, 'started' => 'Admin\Telemetry\MonitoringController',
            'reason' => 'Rebuilds the search index of every product of every country. A restricted employee who can reach the monitoring screen rebuilds the whole platform\'s index, which is a platform action and not a country one: narrowing it to their countries would leave the index half built. Its control is the permission on that screen.',
        ],
        'App\Jobs\RunSellerBulkJob' => [
            'class' => self::NOT_STAFF_STARTED, 'started' => 'SellerBulkJobService, from the seller panel',
            'reason' => 'A seller\'s own bulk operation. It is the pattern G-11 names for a staff job -- only the job id travels, and the runner re-reads the principal and the permission when it starts -- but no employee dispatches it.',
        ],
        'App\Jobs\SalesChannels\DrainStockEvents' => [
            'class' => self::NOT_STAFF_STARTED, 'started' => 'StockEventNudge',
            'reason' => 'Drains the stock outbox for the marketplace channels. Queued by the outbox itself when rows appear.',
        ],
        'App\Jobs\SendEmailJob' => [
            'class' => self::NOT_STAFF_STARTED, 'started' => 'the queued listeners, through QueuedMailDelivery',
            'reason' => 'Sends one message to one address. Nothing dispatches it directly; the listeners below do, and the language and sender it renders with are the A1-17 question, not a scope question.',
        ],
        'App\Jobs\GoOnWithAProductWork' => [
            'class' => self::ONE_RECORD, 'started' => 'Admin\Product\ProductsInBulkController and ProductSheetController, and the seller panel, through ProductWorks',
            'reason' => 'One work, whose lines were chosen on the request inside the employee\'s countries. The account, the role and the countries of whoever asked are read again before every portion (AskerOfAWork): a line of a country they no longer hold is refused with a reason, and the work stops when they may not change products any more.',
        ],
        'App\Jobs\SendPushToDevices' => [
            'class' => self::ONE_RECORD, 'started' => 'Admin\Notification\NotificationController and the listeners that tell one person something',
            'reason' => 'Carries the devices and the words it was given, chosen on the request by the markets the broadcast names (BroadcastMarkets, SellerPhones). It reads no list of its own.',
        ],
        'App\Jobs\WriteALongSheet' => [
            'class' => self::ONE_RECORD, 'started' => 'LongSheets, from the export of a list that is too long for a page',
            'reason' => 'Writes one file by asking the export of one list again as the person who asked, through every middleware of that route, so their permission and their countries are read anew when it runs.',
        ],
        'App\Jobs\WriteToACreator' => [
            'class' => self::ONE_RECORD, 'started' => 'MemberLetters, from the pages of the people of the shop',
            'reason' => 'Writes one letter to the one person it names, about the page they look after. It reads nobody else.',
        ],
        'App\Listeners\AddFundToWalletListener' => [
            'class' => self::ONE_RECORD, 'started' => 'Admin\Customer\CustomerWalletController',
            'reason' => 'Tells one customer their wallet was topped up. The customer is named in the event; the employee\'s right to top them up was decided on the request, by the scope of the wallet screen.',
        ],
        'App\Listeners\CustomerRegistrationListener' => [
            'class' => self::ONE_RECORD, 'started' => 'Admin\Customer\CustomerController',
            'reason' => 'Welcomes the one customer the event names, created on that request.',
        ],
        'App\Listeners\CustomerStatusUpdateListener' => [
            'class' => self::ONE_RECORD, 'started' => 'Admin\Customer\CustomerController',
            'reason' => 'Tells the one customer the event names that their account was blocked or unblocked.',
        ],
        'App\Listeners\DeliverymanPasswordResetListener' => [
            'class' => self::NOT_STAFF_STARTED, 'started' => 'the delivery-man login API',
            'reason' => 'Sends the reset code one delivery man asked for, on their own account. No admin screen fires it.',
        ],
        'App\Listeners\DigitalProductDownloadListener' => [
            'class' => self::ONE_RECORD, 'started' => 'Admin\POS\POSOrderController',
            'reason' => 'Sends the download link of one digital line of one order, the order the request names.',
        ],
        'App\Listeners\DigitalProductOtpVerificationListener' => [
            'class' => self::NOT_STAFF_STARTED, 'started' => 'the customer order API and the website',
            'reason' => 'Sends the one-time code a customer needs to download the digital line they bought. Started by that customer, on their own order.',
        ],
        'App\Listeners\EmailVerificationListener' => [
            'class' => self::NOT_STAFF_STARTED, 'started' => 'the customer sign-up paths',
            'reason' => 'Sends the verification message for the address a customer signed up with. Started by that customer, on their own account.',
        ],
        'App\Listeners\MaintenanceModeNotificationListener' => [
            'class' => self::PLATFORM_WIDE, 'started' => 'BusinessSettingService, which the admin settings screens call',
            'reason' => 'Announces maintenance mode, which is one setting for the whole platform and reaches every country. An employee reaches it through a service rather than by firing the event, which is the blind spot this list states; the decision it carries is a platform one either way.',
        ],
        'App\Listeners\OrderEditDuePaymentListener' => [
            'class' => self::NOT_STAFF_STARTED, 'started' => 'OrderManager',
            'reason' => 'Tells the one customer whose edited order still owes money what it owes. Fired by OrderManager, not by a screen.',
        ],
        'App\Listeners\OrderEditListener' => [
            'class' => self::NOT_STAFF_STARTED, 'started' => 'OrderEditManager',
            'reason' => 'Tells the one customer whose order was edited that it changed. Fired by the edit manager the panels share.',
        ],
        'App\Listeners\OrderEditReturnPaymentListener' => [
            'class' => self::ONE_RECORD, 'started' => 'Admin\Order\OrderController',
            'reason' => 'Tells one customer about the amount returned on the one order the request names.',
        ],
        'App\Listeners\OrderPlacedListener' => [
            'class' => self::NOT_STAFF_STARTED, 'started' => 'OrderManager, at checkout',
            'reason' => 'Confirms the one order the event names to the customer who placed it, fired at checkout.',
        ],
        'App\Listeners\OrderStatusListener' => [
            'class' => self::ONE_RECORD, 'started' => 'Admin\Order\OrderController singly and in bulk, Vendor\Order\OrderController, the seller API v2 and v3, the delivery-man API v2 and the seller API\'s RefundController',
            'reason' => 'Tells the buyer, the shop or the delivery man that the one order the event names changed status. All three recipients come off that order, so there is no list of a country to narrow, and the employee\'s right to change that order was decided on the request by StaffOrderRoutes. It was not on this list until it was queued at all: the file named ShouldQueue nowhere, so the scan could not see it.',
        ],
        'App\Listeners\PasswordResetListener' => [
            'class' => self::NOT_STAFF_STARTED, 'started' => 'the customer password-reset paths',
            'reason' => 'Sends the reset link for the account a customer asked about. Started by that customer, on their own account.',
        ],
        'App\Listeners\RefundListener' => [
            'class' => self::ONE_RECORD, 'started' => 'Admin\Order\RefundController, the seller API\'s RefundController, the vendor panel and the customer\'s own refund request',
            'reason' => 'Tells the shop and the buyer about the one refund the event names, on the one order it names. An employee reaches it by deciding a refund, and both recipients come off that order, so there is no list of a country to narrow. It was not on this list until it was queued at all: the file named ShouldQueue and implemented nothing.',
        ],
        'App\Listeners\RequestProductRestockListener' => [
            'class' => self::NOT_STAFF_STARTED, 'started' => 'the cart, on the website and in the API',
            'reason' => 'Records that one customer wants to hear when one product is back in stock. Started by that customer, from the cart.',
        ],
        'App\Listeners\RestockProductNotificationListener' => [
            'class' => self::NOT_STAFF_STARTED, 'started' => 'ProductService, when stock returns',
            'reason' => 'Tells the customers who asked about one product that it is back. The list it reads is the requests for that one product, not a country\'s customers.',
        ],
        'App\Listeners\VendorRegistrationListener' => [
            'class' => self::ONE_RECORD, 'started' => 'Admin\Vendor\VendorController',
            'reason' => 'Welcomes the one seller the event names, created on that request.',
        ],
        'App\Jobs\TellTheFormerAddress' => [
            'class' => self::NOT_STAFF_STARTED, 'started' => 'ProofBeforeAWeightyChange, from the account of a customer',
            'reason' => 'Tells one address that the account it belonged to was given another one. Started by the change of that account, on their own account.',
        ],
        'App\Jobs\WriteACopyOfACustomersData' => [
            'class' => self::NOT_STAFF_STARTED, 'started' => 'the customer, on the website and in the API',
            'reason' => 'Writes the copy of their own data that one customer asked for. No employee starts it.',
        ],
        'App\Jobs\WritePlatformSitemap' => [
            'class' => self::PLATFORM_WIDE, 'started' => 'Admin\Settings\SiteMapController',
            'reason' => 'Writes the site map of every market. The screen that starts it answers a restricted employee like something that does not exist, and the job remembers who asked and does nothing if they have been restricted since (RemembersTheStaffWhoDispatchedIt).',
        ],
        'App\Jobs\Fulfillment\WorkOnEntrustedNotice' => [
            'class' => self::NOT_STAFF_STARTED, 'started' => 'the address Bosta and Flextock send to',
            'reason' => 'One message of a company about one parcel, worked on in the market of the order the parcel is of. No employee starts it.',
        ],
        'App\Jobs\Fulfillment\WorkOnOtoNotification' => [
            'class' => self::NOT_STAFF_STARTED, 'started' => 'the address OTO sends to, and fulfillment:poll',
            'reason' => 'One message of OTO about one parcel, worked on in the market of the order the parcel is of. No employee starts it.',
        ],
        'App\Jobs\ReadThePlacesOfACarrier' => [
            'class' => self::NOT_STAFF_STARTED, 'started' => 'geography:carrier-places',
            'reason' => 'The places one account of a carrier delivers to, in the country of that account. The clock starts it; the page only says that it is due.',
        ],
    ];

    /**
     * The schedule, classified as one thing rather than entry by entry, because one sentence is true of all of it: a scheduled run has no
     * employee and no request, so there is no scope to carry and none to leak. `schedule:run` is a console process; what it starts runs for
     * the platform, every country at once, which is what a settlement sweep or a stock drain is for.
     *
     * What has to stay true for that sentence to hold is asserted rather than asserted-of: the schedule binds no staff scope, and its one
     * non-command entry is a named heartbeat that writes a single setting. A closure added to the schedule could close over anything,
     * including a scope, so a second one fails the test and has to be read by a person.
     */
    // 49 since D2-09 put `payments:reconcile-bnpl` there while paying later is on: it asks about the payments of every company.
    // 48 since H2-04 put the Odoo outbox on the schedule: `odoo:enqueue`, `odoo:drain` and the reconciliation that was written and never
    // scheduled. All three are sweeps over every company's books, so they are the sentence above and not an exception to it -- a scheduled
    // run has no employee behind it and therefore runs for every country.
    //
    // 50 since L-16 gave the platform's alerts a push (`gcc:platform-admin:alerts:push`, on the clock only while its switch is on). It reads every
    // market, as the sentence above says. Who hears of which market is not decided by the run: a phone hears the topics its operator's grant gives, and
    // an operator who is also an employee reaches no market through a grant that their staff scope withholds.
    //
    // 51 since D1-03 numbers the invoices nobody opens (`gcc:invoice-numbers:issue`, on the clock only while its switch is on): every company's sales, each
    // in the series of the company its order names.
    //
    // 52 since the probes of the monitoring run again (`monitoring:check`, whose configuration the first copy of the platform had lost): they ask whether the
    // database, the queue and the services outside answer, and read nobody's rows.
    //
    // 67 since fifteen came at once. They write files and pictures (`sheets:write`, which asks each list again as the person who asked for it, `sitemap:write`,
    // `product-feed:write`, `pictures:sizes`), keep the platform (`shop:backup --due`, `cache:forget-expired`, `gcc:audit:verify`, `gcc:guests:forget`), tell
    // customers and advertising houses what they agreed to hear (`customer-messages:gather`, `customer-messages:send`, `cart:remind-abandoned --stage=2`,
    // `ads:tell-sales`) and carry the pages of the people of the shop (`creators:commissions`, `profiles:hide-quiet`, `profiles:publish-due`). None has an
    // employee behind it.
    public const SCHEDULE_ENTRIES = 78;

    public const SCHEDULE_CLOSURE = 'call: scheduler-heartbeat';

    /** @var array<string, array{class: string, reason: string}> "POST uri" => its classification */
    public const BULK_ROUTES = [
        'POST admin/coupon/bulk-status' => [
            'class' => self::SCOPED_ELSEWHERE,
            'reason' => 'StaffCouponRoutes rates CouponController::bulkStatus `inputs:ids`, and ScopeCouponsToStaffCountries refuses the whole list before the action runs when one id is a coupon of a country the employee does not work with, or not a coupon at all (StaffCouponRoutesTest). It was this list\'s first finding and it is the first one closed.',
        ],
        'POST admin/customer/bulk-status' => [
            'class' => self::NOT_YET_SCOPED,
            'reason' => 'Blocks or unblocks any list of customer ids. StaffOrderRoutes rates it `none` for the ORDER dimension, which is true and is not the same statement: the customer dimension of slice 2 does not narrow these ids.',
        ],
        'POST admin/marketplace/exchange-rates/bulk-update' => [
            'class' => self::NOT_YET_SCOPED,
            'reason' => 'Writes the marketplace exchange rates. Arguably platform-wide rather than country-owned, which is exactly why it is listed: nobody has decided, and the rates are money.',
        ],
        'POST admin/marketplace/product-moderation/bulk' => [
            'class' => self::SCOPED_ELSEWHERE,
            'reason' => 'StaffProductInventory classifies ProductModerationController as SCOPED: an id route like the product screens, singly or in bulk. StaffProductIdRoutesTest refuses a list holding one foreign or unknown id.',
        ],
        'POST admin/orders/bulk-status' => [
            'class' => self::SCOPED_ELSEWHERE,
            'reason' => 'StaffOrderRoutes rates OrderController::bulkUpdateStatus `order.inputs:ids`, so the list is refused whole when one id is outside the employee\'s countries (StaffOrderRoutesTest).',
        ],
        'POST admin/products/bulk-import' => [
            'class' => self::SCOPED_ELSEWHERE,
            'reason' => 'StaffBulkImportTest: an employee holding one country imports every row into it, and one holding several or none is refused before the sheet is read.',
        ],
        'POST admin/products/bulk-product-status' => [
            'class' => self::SCOPED_ELSEWHERE,
            'reason' => 'StaffProductActionsTest::test_a_bulk_change_is_all_or_nothing: one foreign, unknown or junk id refuses the whole list and touches nothing.',
        ],
        'POST admin/products/in-bulk' => [
            'class' => self::SCOPED_ELSEWHERE,
            'reason' => 'StaffProductRoutes rates ProductsInBulkController::store `list`: the products are asked for inside the employee\'s countries, whatever the request names, and the work asks for the countries again before each portion (AskerOfAWork).',
        ],
        'POST admin/products/in-bulk/preview' => [
            'class' => self::SCOPED_ELSEWHERE,
            'reason' => 'StaffProductRoutes rates it `list`: what a change would do, shown for the products of the employee\'s countries. It writes nothing.',
        ],
        'POST admin/products/in-bulk/{work}/go-on' => [
            'class' => self::SCOPED_ELSEWHERE,
            'reason' => 'Names one work and no product. ProductsInBulkController answers an employee of some countries like something that does not exist for a work somebody else began, and the lines are judged by their countries again.',
        ],
        'POST admin/products/in-bulk/{work}/take-back' => [
            'class' => self::SCOPED_ELSEWHERE,
            'reason' => 'As go-on: one work of their own, taken back under whoever pressed the button, with the countries they hold then.',
        ],
        'POST admin/vendors/bulk-status' => [
            'class' => self::NOT_YET_SCOPED,
            'reason' => 'Blocks or unblocks any list of seller ids. A seller is not country-owned today, which may be the answer -- but it is G-12\'s question (a company dimension on staff scopes), and until it is answered this route narrows nothing.',
        ],
    ];
}
