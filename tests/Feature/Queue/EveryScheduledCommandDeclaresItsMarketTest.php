<?php

namespace Tests\Feature\Queue;

use App\Console\ScheduleDefinition;
use App\Services\Coupon\CouponsOfAGroup;
use App\Services\Platform\PolicyRegistry;
use App\Services\Staff\StaffMarketScreens;
use App\Services\Staff\StaffModuleAccess;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use ReflectionClass;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * Where every SCHEDULED command gets its market from — one list, enforced (M-504's schedule half, M2-V7, M-888).
 *
 * Two tracker rows are held at CODED by one clause and it is this one: "the schedule has no enforced market list of
 * the kind `EveryQueuedClassDeclaresItsMarketTest` is for the queue". The queue has had its census since round 9;
 * the clock has had none, and the reason recorded by the lane that stopped was honest -- classifying
 * `theme:publish-due`, `commerce:campaigns-tick`, `myfatoorah:reconcile` and `monitoring:evaluate` "means asserting
 * things about four axes that track did not read".
 *
 * So this census is built the other way round: every classification is anchored to a MEASURED signal in the source
 * rather than to a reading of what a command ought to do, and the commands whose market question belongs to an axis
 * nobody has read are a CLASS OF THEIR OWN -- named, counted, and refused the right to grow silently. A register
 * with four confident wrong reasons would be worse than no register; a register that says which four it has not
 * read is the thing an owner can act on.
 *
 * **What a scheduled command's market even means.** A console process serves no storefront: `StorefrontCatalog`
 * refuses to resolve one while the application is running in the console, deliberately, because a sweep bound to
 * one market is a sweep that stops sweeping. So the question per command is not "which market is it in" but "where
 * does the market of each piece of work it does come from", and "from nowhere, and here is why" is one of the
 * lawful answers -- the same shape the queue's census uses.
 *
 * **Enforced in both directions.** A command added to the schedule fails this test until somebody classifies it; a
 * command removed from the schedule fails it until the entry goes; an entry that claims the market comes from a
 * record must name the file and the token that is its evidence, and that file must still contain it; and an entry
 * that claims no market must not have a market service in the command's own source. The three conditional families
 * (operational costs, MyFatoorah, the push of the platform owner's alerts) are enumerated with their switches ON as
 * well as off, so a command behind a switch cannot escape the census by shipping dormant.
 *
 * **What this does not prove**, and the queue's census says the same of itself: that the market a command's work
 * ends up in is the RIGHT one. That is `QueuedWorkRunsInTheMarketOfItsRecordTest`'s and the per-family suites'.
 *
 * **The PAUSE, corrected in round 13.** This file used to say that no scheduled command consults the market pause,
 * and it asserted that in a test that was green because it read each command's own file rather than what the
 * command calls. `cart:remind-abandoned` does consult it, through
 * `AbandonedCartService` -> `StorefrontMarketingStop` -> `StorefrontSellingGate` -> `StorefrontLifecycle` -- and
 * `MarketingStopAbandonedCartTest` had been driving it in all three pause modes since I1-07.2. The register is now
 * {@see self::WHICH_COMMANDS_CONSULT_THE_PAUSE}, measured over the whole call chain, and the others are asserted to
 * run whether their market is paused or not, which is the half the tracker rows are about.
 */
class EveryScheduledCommandDeclaresItsMarketTest extends TestCase
{
    /** The market of each record the sweep touches, read from that record (or from the account, connection or theme version it belongs to). */
    private const THE_RECORD_IT_SWEEPS = 'the record it sweeps';

    /** It finds work and queues it; the market is bound by the queued class, which EveryQueuedClassDeclaresItsMarketTest classifies. */
    private const THE_JOB_IT_QUEUES = 'the job it queues';

    /** It must see every market at once. Binding one would narrow the very thing the sweep exists to do. */
    private const EVERY_MARKET_AT_ONCE = 'every market at once';

    /** Its work touches nothing a market decides: its own counters, series, logs and housekeeping. */
    private const NO_MARKET_OF_ITS_OWN = 'no market of its own';

    /** The question belongs to an axis nobody has read for this purpose. Named and counted rather than guessed. */
    private const NOT_READ_YET = 'not read yet';

    /** The market services whose presence in a command's own source would contradict a claim of "no market". */
    private const MARKET_SERVICES = [
        'StorefrontCurrency', 'StorefrontCatalog', 'StorefrontContext', 'StorefrontResolver', 'StorefrontLifecycle',
        'StorefrontQueues', 'MarketOfTheWork', 'MarketBalanceReader', 'StorefrontThemeResolver', 'MarketLanguage',
    ];

    /**
     * Every command the clock runs, and where the market of its work comes from.
     *
     * @var array<string, array{market: string, reason: string, evidence?: array{0: string, 1: string}}>
     */
    private const WHERE_ITS_MARKET_COMES_FROM = [
        'cart:remind-abandoned' => [
            'market' => self::THE_RECORD_IT_SWEEPS,
            'reason' => 'It puts mail in front of a customer, so the sender, the language, the money in the mail and the consent that allows it are all the market\'s. The market is the cart\'s, which is the market of the products in it.',
            'evidence' => ['app/Services/Retention/AbandonedCartService.php', 'StorefrontCatalog'],
        ],
        'theme:publish-due' => [
            'market' => self::THE_RECORD_IT_SWEEPS,
            'reason' => 'A scheduled publish belongs to the storefront whose theme it is, and publishing it into another market\'s storefront would change a shop nobody scheduled.',
            'evidence' => ['app/Services/Theme/StorefrontThemeResolver.php', 'storefront_country'],
        ],
        'commerce:campaigns-tick' => [
            'market' => self::THE_RECORD_IT_SWEEPS,
            'reason' => 'It tidies a campaign\'s status at its own transition and flushes the caches of what serves it, and both the serving and the caches are per storefront.',
            'evidence' => ['app/Services/Theme/StorefrontThemeResolver.php', 'StorefrontContext'],
        ],
        'channels:sync' => [
            'market' => self::THE_RECORD_IT_SWEEPS,
            'reason' => 'It sweeps sales-channel ACCOUNTS, and an account belongs to one market: its orders land in that market\'s inventory and its money is that market\'s.',
            'evidence' => ['app/Models/SalesChannelAccount.php', 'storefront_country'],
        ],
        'channels:publish' => [
            'market' => self::THE_RECORD_IT_SWEEPS,
            'reason' => 'As the sync: per account, and what it publishes is a price and a quantity of that account\'s market.',
            'evidence' => ['app/Models/SalesChannelAccount.php', 'storefront_country'],
        ],
        'channels:stock-events' => [
            'market' => self::THE_RECORD_IT_SWEEPS,
            'reason' => 'The outbox of one account\'s stock changes. A quantity divided across markets is the pool\'s business and the pool is per market.',
            'evidence' => ['app/Models/SalesChannelAccount.php', 'storefront_country'],
        ],
        'channels:dispatch' => [
            'market' => self::THE_RECORD_IT_SWEEPS,
            'reason' => 'It turns an external order into an internal one, and which market that order is sold in is the account\'s.',
            'evidence' => ['app/Models/SalesChannelAccount.php', 'storefront_country'],
        ],
        'channels:amazon-reports' => [
            'market' => self::THE_RECORD_IT_SWEEPS,
            'reason' => 'A report run belongs to the account that asked for it, and a settlement report is money in that market\'s currency.',
            'evidence' => ['app/Models/SalesChannelAccount.php', 'storefront_country'],
        ],
        'channels:decisions' => [
            'market' => self::THE_RECORD_IT_SWEEPS,
            'reason' => 'It carries out a refund somebody approved and a package split somebody asked for. A refund is money, and the money is the account\'s market\'s.',
            'evidence' => ['app/Models/SalesChannelAccount.php', 'storefront_country'],
        ],
        'channels:find-shipments' => [
            'market' => self::THE_RECORD_IT_SWEEPS,
            'reason' => 'It asks a provider\'s own list about the orders of one account that nobody has linked yet, so the account decides whose provider is asked.',
            'evidence' => ['app/Models/SalesChannelAccount.php', 'storefront_country'],
        ],
        'odoo:enqueue' => [
            'market' => self::THE_RECORD_IT_SWEEPS,
            'reason' => 'A cost entry goes to the books of the company that bore it, and which Odoo connection that is depends on the market.',
            'evidence' => ['app/Services/Accounting/Odoo/OdooConnections.php', 'storefront_country'],
        ],
        'odoo:drain' => [
            'market' => self::THE_RECORD_IT_SWEEPS,
            'reason' => 'As the enqueue: a posting is drained to the connection its own market names, never to whichever connection the sweep met first.',
            'evidence' => ['app/Services/Accounting/Odoo/OdooConnections.php', 'storefront_country'],
        ],
        'odoo:reconcile' => [
            'market' => self::THE_RECORD_IT_SWEEPS,
            'reason' => 'It reads three sources for a period and compares them, and the three belong to one market\'s books.',
            'evidence' => ['app/Services/Accounting/Odoo/OdooConnections.php', 'storefront_country'],
        ],
        'fulfillment:poll' => [
            'market' => self::EVERY_MARKET_AT_ONCE,
            'reason' => 'READ 2026-12-03. It sweeps `provider_fulfillments` with no country condition at all -- the table carries none of its own, a shipment following the market of its ORDER through `StaffCountryOrderScope` -- so one pass asks about every market\'s open shipments, which for a safety net under a missed webhook is the only right outcome. WHICH ACCOUNT it asks is a second question and the answer is the platform-wide one: `FulfillmentRecovery` calls `canCall($code)` and every adapter calls `config()` with no country, which `ProviderConnectionManager` answers from the `\'\'` row.',
        ],
        'fulfillment:sync' => [
            'market' => self::NO_MARKET_OF_ITS_OWN,
            'reason' => 'READ 2026-12-03. It iterates PROVIDERS and never countries -- `ProviderCode::cases()` filtered by `connections->config($code)->enabled` -- and `ProviderSyncService` reads `config($provider)` with no country too, so what it pulls is the product list, the stock figures and the city list OF THE PLATFORM-WIDE ACCOUNT. Reference data of one account is not one market\'s work, which is why this is a declaration of none rather than of all.',
        ],
        'fulfillment:recover' => [
            'market' => self::THE_JOB_IT_QUEUES,
            'reason' => 'The safety net dispatches the three fulfilment jobs through `FulfillmentQueue`, and all three are classified `the record it names` by the queue\'s own census, so the market is the order\'s wherever the sweep found the work.',
        ],
        'seller:retry-webhooks' => [
            'market' => self::THE_JOB_IT_QUEUES,
            'reason' => 'It re-queues `DeliverSellerWebhook`, which the queue\'s census classifies and which carries a payload built when the delivery row was written -- so nothing market-dependent is rendered in the worker at all.',
        ],
        'seller:run-stuck-bulk-jobs' => [
            'market' => self::THE_JOB_IT_QUEUES,
            'reason' => 'It runs the bulk jobs a worker never picked up, by the same service the queue runs them with, so whatever market those jobs bind they bind here too.',
        ],
        'search:reindex-products' => [
            'market' => self::EVERY_MARKET_AT_ONCE,
            'reason' => 'The index is one table over every market\'s products and the rebuild must cover all of them. Narrowing happens on the READ: `ProductSearchService` restricts the ids by `StorefrontCatalog` before the cap, so a market never sees another market\'s hits.',
        ],
        'commerce:metrics-refresh' => [
            'market' => self::EVERY_MARKET_AT_ONCE,
            'reason' => 'It rebuilds the per-product engagement summary over the whole catalogue; which products a market then ranks is the catalogue reader\'s business and is narrowed there.',
        ],
        'marketplace:settle' => [
            'market' => self::EVERY_MARKET_AT_ONCE,
            'reason' => 'It sweeps every seller of the platform, and each settlement is written in the currency its own ledger entries carry -- `SettlementCurrency` exists to tell those apart rather than to convert them. A run bound to one market would settle one market\'s sellers and leave the rest unpaid.',
        ],
        'channels:prune' => [
            'market' => self::EVERY_MARKET_AT_ONCE,
            'reason' => 'Housekeeping over every account\'s stock events, reservations and API logs. Pruning one market\'s rows and not another\'s is the one outcome this must not have.',
        ],
        'fulfillment:prune' => [
            'market' => self::EVERY_MARKET_AT_ONCE,
            'reason' => 'As the channels\' prune: provider logs, fulfilments and events of every market, by age.',
        ],
        'channels:purge-buyer-data' => [
            'market' => self::NO_MARKET_OF_ITS_OWN,
            'reason' => 'It wipes a buyer\'s details out of an order once nobody needs them, keeping the city and the country. Deleting personal data is the same act in every market and is owed to the buyer, not to the market.',
        ],
        'channels:dispatch-sync' => [
            'market' => self::NO_MARKET_OF_ITS_OWN,
            'reason' => 'It copies a status, a reference and a tracking number between the channel order and the provider shipment of the same order. Neither is written in a market\'s money or language, and it creates and sends nothing.',
        ],
        'marketplace:evaluate-sla' => [
            'market' => self::NO_MARKET_OF_ITS_OWN,
            'reason' => 'It measures a seller against the platform\'s thresholds and writes a breach row. A threshold is the platform\'s rule; a seller is not country-owned.',
        ],
        'seller:refresh-insights' => [
            'market' => self::NO_MARKET_OF_ITS_OWN,
            'reason' => 'It recomputes what a seller should be looking at and pushes the urgent part to that seller\'s device. The recipient is a token, not a market, and a seller is not country-owned.',
        ],
        'seller:escalate-issues' => [
            'market' => self::NO_MARKET_OF_ITS_OWN,
            'reason' => 'It promotes a seller\'s own unanswered issue by how long it has stood. Nothing in the comparison is a market\'s.',
        ],
        'seller:run-automation' => [
            'market' => self::NO_MARKET_OF_ITS_OWN,
            'reason' => 'It evaluates a seller\'s own rules against that seller\'s listings. The rules belong to the seller; the listings carry their own markets and are read through the catalogue.',
        ],
        'monitoring:flush' => [
            'market' => self::NO_MARKET_OF_ITS_OWN,
            'reason' => 'It drains the request counters and reads the gauges of this installation. There is one platform to monitor.',
        ],
        'monitoring:check' => [
            'market' => self::NO_MARKET_OF_ITS_OWN,
            'reason' => 'It asks the database, the queue, the certificate, the disk and the watched pages of this installation whether they answer. One server serves every market.',
        ],
        'monitoring:evaluate' => [
            'market' => self::NO_MARKET_OF_ITS_OWN,
            'reason' => 'It compares the series the flush just wrote against the alert rules. An alert about the platform is not an alert about a market.',
        ],
        'monitoring:rollup' => [
            'market' => self::NO_MARKET_OF_ITS_OWN,
            'reason' => 'Minutes into hours into days, and pruning past each retention, over the platform\'s own series.',
        ],
        'analytics:rollup' => [
            'market' => self::NO_MARKET_OF_ITS_OWN,
            'reason' => 'It rolls the platform\'s analytics rows into days and prunes the raw ones. Which market a figure belongs to is a column of the row, not a scope of the run.',
        ],
        'telemetry:rollup' => [
            'market' => self::NO_MARKET_OF_ITS_OWN,
            'reason' => 'As the analytics rollup, for request telemetry: the platform\'s own request counters compressed into days, with the nightly pass pruning the raw rows past their retention. A request\'s market is a column of the row it was written on.',
        ],
        'api:snapshot' => [
            'market' => self::NO_MARKET_OF_ITS_OWN,
            'reason' => 'It records the shape of this platform\'s API so a later snapshot can be compared with it. One API, one snapshot.',
        ],
        'costs:refresh' => [
            'market' => self::EVERY_MARKET_AT_ONCE,
            'reason' => 'READ 2026-12-03. `SaleDocumentReader::storeOrdersChangedSince()` and `channelOrdersChangedSince()` filter on TIME and on nothing else, so one run brings every market\'s recently changed sales up to date. A finding worth keeping beside the classification: the operational-cost tables carry NO market column (`2026_11_07_100000_create_operational_cost_tables`), so a cost entry cannot be attributed to a storefront even after the fact -- the same shape as `vendor_ledger_entries`.',
        ],
        'costs:accrue-storage' => [
            'market' => self::THE_RECORD_IT_SWEEPS,
            'reason' => 'READ 2026-12-03. It accrues per WAREHOUSE -- `InventoryLocation::where(is_active)->whereNotNull(provider)` -- and a warehouse carries its own market since G1-05, so the storage charge of a day belongs to the market of the shelf the stock was kept on whatever started the run. Unlike the refresh, this one HAS a record with a market on it.',
            'evidence' => ['app/Models/InventoryLocation.php', 'storefront_country'],
        ],
        'myfatoorah:reconcile' => [
            'market' => self::EVERY_MARKET_AT_ONCE,
            'reason' => 'READ 2026-12-03. `MyFatoorahPaymentAttempt::inFlight()` is narrowed by age and by the interval between verifications and by nothing else, and the attempts table carries no market, so one sweep verifies every market\'s payments in flight -- which is right, since a customer who paid must get their order whichever market they paid in. Which merchant account a payment is asked of is not the sweep\'s to choose: each attempt is verified through the account its payment is stamped with, a company\'s own or the platform\'s where it names none (`AccountThatTookThePayment`), so one run asks several merchants and each of them only about its own payments.',
        ],
        'payments:reconcile-bnpl' => [
            'market' => self::THE_RECORD_IT_SWEEPS,
            'reason' => 'Every buy-now-pay-later attempt records the market it was started in, is asked about through the merchant account its own payment is stamped with, and has its order built inside that market by the payment\'s success hook. One sweep takes the attempts of every market, and each of them is answered in its own.',
            'evidence' => ['app/Services/Payments/Bnpl/BnplPaymentStart.php', 'storefront_country'],
        ],
        'gcc:invoice-numbers:issue' => [
            'market' => self::THE_RECORD_IT_SWEEPS,
            'reason' => 'It numbers the invoices of what every market sold, and an order names the company that sold it: the number is the next one of that company\'s own series, from the day that company named. One run over all of them leaves no company a gap and no company another\'s number.',
            'evidence' => ['app/Services/Storefront/InvoiceNumberAllocator.php', 'orders.legal_entity_id'],
        ],
        'gcc:platform-admin:alerts:push' => [
            'market' => self::EVERY_MARKET_AT_ONCE,
            'reason' => 'It tells the platform owner\'s operators of the alerts of every market in one pass, from `PlatformAlertService::forMarkets()` over the whole list of markets. Each alert names the one market it is about and is sent to the topic of that market and no other, and who is on a topic is decided by the grant: a run bound to one market would leave the operators of the other five untold.',
        ],
        'customer-messages:gather' => [
            'market' => self::THE_RECORD_IT_SWEEPS,
            'reason' => 'Writes down what customers are to be told: a product is back, a price went down, an order may be reviewed. Each message is written with the market of the product or the order it is about, so one pass gathers for every market.',
            'evidence' => ['app/Services/CustomerMessages/StockCameBack.php', 'MarketOfTheMessage::ofProduct'],
        ],
        'customer-messages:send' => [
            'market' => self::THE_RECORD_IT_SWEEPS,
            'reason' => 'Sends the messages that wait. Each one names its market, and the shop it is written in, the account it leaves from, the consent it needs and the stop of its market are all asked for with that one.',
            'evidence' => ['app/Services/CustomerMessages/CustomerMessenger.php', 'country: $market'],
        ],
        'ads:tell-sales' => [
            'market' => self::THE_RECORD_IT_SWEEPS,
            'reason' => 'Tells the houses that sell advertising of a sale one of their visitors made. The row of a sale names the market it was made in, and only the keys of that market are used for it.',
            'evidence' => ['app/Services/Advertising/AdSales.php', 'inUse(market: $waiting->market)'],
        ],
        'product-feed:write' => [
            'market' => self::EVERY_MARKET_AT_ONCE,
            'reason' => 'Writes the lists of goods that search engines and advertisers fetch, one file for each country and language that may be shown to them. Each file is written inside its own market, with the prices of that market.',
        ],
        'creators:commissions' => [
            'market' => self::EVERY_MARKET_AT_ONCE,
            'reason' => 'Holds every line of a commission against its order once a night. It goes over the orders of every market, and each line keeps the country and the currency of the order it came from.',
        ],
        'profiles:hide-quiet' => [
            'market' => self::NO_MARKET_OF_ITS_OWN,
            'reason' => 'Hides the pages of people on which nothing happened for longer than the days the shop set. Such a page stands in every market and is hidden in all of them, so there is no market to narrow it by.',
        ],
        'creators:write-figures' => [
            'market' => self::NO_MARKET_OF_ITS_OWN,
            'reason' => 'Writes to each person who looks after a page what the page brought in the month. The letter is about a page that stands in every market, and goes to its one reader in their own language.',
        ],
        'profiles:publish-due' => [
            'market' => self::THE_RECORD_IT_SWEEPS,
            'reason' => 'Publishes the sheets of settings whose hour has come. A sheet is of the whole shop, of one page or of one country, and it says which on its own row, so only what was planned is published.',
            'evidence' => ['app/Services/Profiles/ProfileSheets.php', 'storefront_country'],
        ],
        'sitemap:write' => [
            'market' => self::EVERY_MARKET_AT_ONCE,
            'reason' => 'Writes one sitemap over the pages of every market a search engine may be shown, as the page of the administration does when somebody asks for it. One market alone would leave the others out.',
        ],
        'pictures:sizes' => [
            'market' => self::NO_MARKET_OF_ITS_OWN,
            'reason' => 'Makes the smaller copies of pictures that were uploaded before there were any. A picture is one file on the disk, and the same file is shown in every market that sells the product.',
        ],
        'payments:follow-up' => [
            'market' => self::EVERY_MARKET_AT_ONCE,
            'reason' => 'Asks the gateways about payments whose customer never came back, by how long each of them waits and by nothing else. A payment is settled where its own return would have settled it, in the market it was started in.',
        ],
        'orders:reconcile' => [
            'market' => self::EVERY_MARKET_AT_ONCE,
            'reason' => 'Compares what every order costs with its lines, its payment, its delivery and its refunds, and changes nothing. It reads the orders of all markets in one pass and counts what it finds by market and by currency.',
        ],
        'orders:tax-rows-reconcile' => [
            'market' => self::EVERY_MARKET_AT_ONCE,
            'reason' => 'Compares the tax written on every order with the rows it was added up from, and changes nothing. It reads the orders of all markets in one pass, each in the money it was sold in.',
        ],
        'gcc:audit:verify' => [
            'market' => self::NO_MARKET_OF_ITS_OWN,
            'reason' => 'Looks whether a line of the log of the panels was changed past the application. All lines stand in one chain, each sealed over the one before it, so a look at one market alone would find a broken chain.',
        ],
        'gcc:guests:forget' => [
            'market' => self::NO_MARKET_OF_ITS_OWN,
            'reason' => 'Takes away the network address of visitors without an account once the days the owner named are over. A visitor is written down once and names no market, and the days are the same for all of them.',
        ],
        'cache:forget-expired' => [
            'market' => self::NO_MARKET_OF_ITS_OWN,
            'reason' => 'Deletes the files of the cache whose time is over. It reads nothing but the hour a file ends at, and what the file holds, of whichever market, is not looked at.',
        ],
        'sheets:write' => [
            'market' => self::NO_MARKET_OF_ITS_OWN,
            'reason' => 'Writes the long lists of the panels that no worker took. Each list asks its page again as the person who wanted it, and that request finds its own market and rights; the sweep reads only the number of the list.',
        ],
        'product-cards:keep' => [
            'market' => self::EVERY_MARKET_AT_ONCE,
            'reason' => 'Works out which offer of a shared card stands first, for the cards of every market in one pass. A card belongs to one market, and only the offers of that market are compared with each other.',
        ],
        'buying:count-paces' => [
            'market' => self::EVERY_MARKET_AT_ONCE,
            'reason' => 'Counts how fast goods are sold, a line for each product of each market, so one run counts all of them. It orders nothing: what to buy is a suggestion that waits for a person.',
        ],
        'geography:carrier-places' => [
            'market' => self::EVERY_MARKET_AT_ONCE,
            'reason' => 'Reads the places each carrier delivers to, account by account, in the country the account ships from. Reading a list sells nothing, so the accounts of every market are read in one run.',
        ],
        'geography:go-on' => [
            'market' => self::NO_MARKET_OF_ITS_OWN,
            'reason' => 'Does what a person asked of the directory of places, a portion at a time. A place is a fact of the world: it belongs to a country and to no shop, and the same directory serves all of them.',
        ],
        'geography:refresh' => [
            'market' => self::NO_MARKET_OF_ITS_OWN,
            'reason' => 'Asks once a month whether a newer list of places stands at its source. A place is a fact and belongs to no shop, and a country that would lose many of them waits for a person.',
        ],
        'odoo:tell' => [
            'market' => self::EVERY_MARKET_AT_ONCE,
            'reason' => 'Tells Odoo what happened in the shop, event by event. Each event names its company and its market, and the connection of that company is the one that is told, so one run serves every market.',
        ],
        'odoo:hear' => [
            'market' => self::EVERY_MARKET_AT_ONCE,
            'reason' => 'Takes in what changed in Odoo, connection by connection. Each connection is of one company and its streams name their market, which is the one the change is written for.',
        ],
        'odoo:trade-sweep' => [
            'market' => self::EVERY_MARKET_AT_ONCE,
            'reason' => 'Notes what changed in the catalogue and in the prices, for each connection that is switched on. A product and its price belong to one market, and the note carries that market.',
        ],
        'odoo:trade-prices' => [
            'market' => self::EVERY_MARKET_AT_ONCE,
            'reason' => 'Puts a price that came from Odoo in force on its first day and takes it away after its last one, in the market its rule names. The rules of all markets are read in one pass.',
        ],
        'payments:settlements' => [
            'market' => self::EVERY_MARKET_AT_ONCE,
            'reason' => 'Lays the statements of the gateways beside the payments, each by the rules of its own merchant account. Every account is of one company, all are read in one run, and no money is moved.',
        ],
        'odoo:read-stock' => [
            'market' => self::EVERY_MARKET_AT_ONCE,
            'reason' => 'Reads the shelves that Odoo counts for the shop. Each shelf is of one company and one place, so the run goes from connection to connection and writes each figure where it belongs.',
        ],
        'odoo:let-holds-go' => [
            'market' => self::EVERY_MARKET_AT_ONCE,
            'reason' => 'Lets go of the pieces that were kept in Odoo for somebody who did not pay in time. Each hold is of one order, which names its market, and a hold is let go whatever its market does.',
        ],
        'odoo:note-sales' => [
            'market' => self::EVERY_MARKET_AT_ONCE,
            'reason' => 'Notes the sales that moved since the last look, each in the market and for the company of its order. It reads the orders of every market in one pass and writes nothing on them.',
        ],
        'odoo:note-money' => [
            'market' => self::EVERY_MARKET_AT_ONCE,
            'reason' => 'Notes the payments and the refunds that moved since the last look, each in the market and for the company of its order. It moves no money and reads all markets in one pass.',
        ],
        'expenses:contracts' => [
            'market' => self::EVERY_MARKET_AT_ONCE,
            'reason' => 'Writes the draft of an expense that comes back by a contract, in the market and for the company of that contract. A draft waits for a person, so nothing is booked by the run.',
        ],
        'odoo:taxes:decide' => [
            'market' => self::EVERY_MARKET_AT_ONCE,
            'reason' => 'Decides the tax of the documents of a period, for the companies that switched it on, each by the rules of its own country. It changes no document and sends nothing.',
        ],
        'odoo:match' => [
            'market' => self::EVERY_MARKET_AT_ONCE,
            'reason' => 'Compares what the shop knows with what Odoo holds, company by company, and writes down where the two differ. It changes neither side and runs over every company in one pass.',
        ],
    ];

    /**
     * The commands behind a switch, which must be enumerated with the switch ON as well as off: a command that
     * ships dormant is still a command the clock will run the day somebody turns it on.
     */
    private const CONDITIONAL_SWITCHES = [
        'operational_costs.enabled' => true,
        'operational_costs.schedule_enabled' => true,
        'myfatoorah.enabled' => true,
        'myfatoorah.schedule_enabled' => true,
        'gcc.payments.bnpl.mode' => 'prepared',
        'gcc.invoice.series.enabled' => true,
        'gcc.platform_admin.alerts.push.enabled' => true,
    ];

    /** The closure on the schedule, which runs no command and is named instead. */
    private const THE_HEARTBEAT = 'scheduler-heartbeat';

    /**
     * Every artisan command the schedule runs, as shipped and with every conditional family switched on.
     *
     * @return list<string>
     */
    private function scheduledCommands(): array
    {
        $names = $this->commandsOfTheSchedule();

        config(self::CONDITIONAL_SWITCHES);
        $names = [...$names, ...$this->commandsOfTheSchedule()];

        $names = array_values(array_unique($names));
        sort($names);

        return $names;
    }

    /** @return list<string> */
    private function commandsOfTheSchedule(): array
    {
        $schedule = new Schedule();
        ScheduleDefinition::define($schedule);

        $names = [];
        foreach ($schedule->events() as $event) {
            if (preg_match("/'artisan' ([a-z0-9:_-]+)/", (string) $event->command, $matched) === 1) {
                $names[] = $matched[1];
            }
        }

        return $names;
    }

    // ---- the list is complete, in both directions -------------------------------------------------------------

    public function test_every_command_the_clock_runs_is_classified(): void
    {
        $unclassified = array_values(array_diff($this->scheduledCommands(), array_keys(self::WHERE_ITS_MARKET_COMES_FROM)));

        $this->assertSame(
            [],
            $unclassified,
            'a scheduled command whose market nobody has declared: say where the market of its work comes from, or that it has none and why',
        );
    }

    public function test_the_list_names_no_command_the_clock_does_not_run(): void
    {
        $gone = array_values(array_diff(array_keys(self::WHERE_ITS_MARKET_COMES_FROM), $this->scheduledCommands()));

        $this->assertSame([], $gone, 'the list classifies a command that is no longer scheduled');
    }

    public function test_the_census_covers_the_commands_behind_a_switch_as_well(): void
    {
        $asShipped = $this->commandsOfTheSchedule();

        config(self::CONDITIONAL_SWITCHES);
        $withTheSwitchesOn = $this->commandsOfTheSchedule();

        $onlyWithASwitch = array_values(array_diff($withTheSwitchesOn, $asShipped));
        sort($onlyWithASwitch);

        $this->assertSame(
            ['costs:accrue-storage', 'costs:refresh', 'gcc:invoice-numbers:issue', 'gcc:platform-admin:alerts:push', 'myfatoorah:reconcile', 'payments:reconcile-bnpl'],
            $onlyWithASwitch,
            'the commands that only exist with a switch on are the ones on record; another is a command that would escape a census taken as shipped',
        );
    }

    public function test_the_heartbeat_is_the_only_thing_on_the_schedule_that_is_not_a_command(): void
    {
        $schedule = new Schedule();
        ScheduleDefinition::define($schedule);

        $notCommands = [];
        foreach ($schedule->events() as $event) {
            if (preg_match("/'artisan' [a-z0-9:_-]+/", (string) $event->command) !== 1) {
                $notCommands[] = (string) ($event->description ?? $event->command);
            }
        }

        $this->assertSame(
            [self::THE_HEARTBEAT],
            $notCommands,
            'a closure on the schedule is work with no command to classify, so it is named here or it is invisible to this census',
        );
    }

    // ---- each class means what it says --------------------------------------------------------------------------

    public function test_a_command_whose_market_comes_from_a_record_names_the_file_that_reads_it(): void
    {
        $checked = 0;
        foreach (self::WHERE_ITS_MARKET_COMES_FROM as $command => $entry) {
            if ($entry['market'] !== self::THE_RECORD_IT_SWEEPS) {
                continue;
            }

            $this->assertArrayHasKey('evidence', $entry, $command . ' claims the market comes from a record and names no file that reads one');
            [$file, $token] = $entry['evidence'];

            $this->assertFileExists(base_path($file), $command . ' names a file that is not there');
            $this->assertStringContainsString(
                $token,
                (string) file_get_contents(base_path($file)),
                $command . ' names ' . $file . ' as where the market is read and that file no longer names ' . $token,
            );
            $checked++;
        }

        $this->assertGreaterThanOrEqual(13, $checked, 'the walk checked too few entries to be the walk of this list');
    }

    public function test_a_command_that_claims_no_market_has_no_market_service_in_its_own_source(): void
    {
        $contradicted = [];
        foreach (self::WHERE_ITS_MARKET_COMES_FROM as $command => $entry) {
            if (!in_array($entry['market'], [self::NO_MARKET_OF_ITS_OWN, self::EVERY_MARKET_AT_ONCE], true)) {
                continue;
            }

            $source = $this->sourceOf($command);
            foreach (self::MARKET_SERVICES as $service) {
                if ($source !== null && str_contains($source, $service)) {
                    $contradicted[] = $command . ' names ' . $service;
                }
            }
        }

        $this->assertSame(
            [],
            $contradicted,
            'a command declared to have no market of its own asks a market service by name: either the declaration is wrong, or the ask is',
        );
    }

    public function test_every_class_in_the_list_is_one_of_the_five(): void
    {
        $classes = array_values(array_unique(array_column(self::WHERE_ITS_MARKET_COMES_FROM, 'market')));
        sort($classes);

        $this->assertSame(
            [self::EVERY_MARKET_AT_ONCE, self::NO_MARKET_OF_ITS_OWN, self::THE_JOB_IT_QUEUES, self::THE_RECORD_IT_SWEEPS],
            $classes,
            self::NOT_READ_YET . ' is the fifth class and no entry uses it any more: every command the clock runs has a market answer read'
                . ' out of the code. A new command nobody has read would put it back and redden this case AND the count below, which is the'
                . ' point -- the number of unread commands moves only deliberately, in both places.',
        );
    }

    public function test_every_entry_says_why(): void
    {
        foreach (self::WHERE_ITS_MARKET_COMES_FROM as $command => $entry) {
            $this->assertGreaterThan(
                80,
                strlen($entry['reason']),
                $command . '\'s reason is too short to be a reason somebody can disagree with',
            );
        }
    }

    // ---- what the census has not read ---------------------------------------------------------------------------

    /**
     * The number this census cannot answer, and it is now ZERO. It was FIVE, across three axes nobody had read for this purpose, and each
     * was read on 2026-12-03 by following what the command actually calls rather than by reasoning about what it is for:
     *
     * - `fulfillment:poll` sweeps `provider_fulfillments` with no country condition, so EVERY MARKET AT ONCE. The account it asks through
     *   is the platform-wide `integration_settings` row, because `FulfillmentRecovery` and every adapter resolve `canCall()` and `config()`
     *   with no country.
     * - `fulfillment:sync` iterates `ProviderCode::cases()` and reads `config($provider)` with no country, so what it pulls is one
     *   account's reference data: NO MARKET OF ITS OWN.
     * - `costs:refresh` reads sales changed since a time and nothing else, so EVERY MARKET AT ONCE — and the cost tables carry no market
     *   column at all, which is recorded on the entry because it is the more useful half of the answer.
     * - `costs:accrue-storage` accrues per warehouse, and a warehouse carries its own market since G1-05: THE RECORD IT SWEEPS, with the
     *   file and token that prove it, which the evidence case above reads.
     * - `myfatoorah:reconcile` sweeps in-flight attempts by age alone, and the gateway has one deployment-wide configuration, so EVERY
     *   MARKET AT ONCE and the cross-credentials question cannot arise until a second account exists.
     *
     * TWO LATENT GAPS FOUND WHILE READING, neither a defect today because `''` is the only `integration_settings` row an installation has:
     * the day an operator gives a carrier a second market's account, `fulfillment:sync` would keep syncing only the platform-wide one and
     * `fulfillment:poll` would keep asking through it. Recorded here rather than fixed, because which account a sweep should ask is axis H's
     * decision and not a test's.
     */
    public function test_no_commands_market_question_is_unread_any_more(): void
    {
        $unread = [];
        foreach (self::WHERE_ITS_MARKET_COMES_FROM as $command => $entry) {
            if ($entry['market'] === self::NOT_READ_YET) {
                $unread[] = $command;
            }
        }
        sort($unread);

        $this->assertSame(
            [],
            $unread,
            'a command\'s market question is recorded as unread. That is allowed -- a new command nobody has read belongs here rather than'
                . ' in a guessed class -- but it is not allowed silently: read the axis, write the reason on the entry, and this case and the'
                . ' class list above both say so.',
        );
    }

    /** The named suite runs the scheduled command itself, so a paused market stopping that command's work is what it proves. */
    private const DRIVES_THE_COMMAND = 'the scheduled command itself';

    /** The named suite drives the gate the command calls. The gate is proved; that this command reaches it is the chain scan's half. */
    private const DRIVES_THE_MECHANISM = 'the gate the command calls';

    /**
     * WHICH scheduled commands ask whether a market is PAUSED, measured through everything the command CALLS, and through what.
     *
     * Each entry is a CHAIN, because the question is never answered in a command's own file: a command finds work and hands it to a
     * service, and the service is where a market is consulted or is not. Two mechanisms answer it, and they are different gates --
     * {@see \App\Services\Storefront\StorefrontMarketingStop} for a send to a market's customers and
     * {@see \App\Services\SalesChannels\Support\ChannelAccountMarketStop} for a call out to a market's marketplaces, and for an order one
     * of them brings after the stop -- both reaching the same decision, `StorefrontSellingGate::maySell` ->
     * `StorefrontLifecycle::isOpenForSale`, which refuses a market paused in any of the three modes.
     *
     * @var array<string, array{through: list<string>, driven_by: class-string, drives: string, reason: string}>
     */
    private const WHICH_COMMANDS_CONSULT_THE_PAUSE = [
        'cart:remind-abandoned' => [
            'through' => [
                'app/Services/Retention/AbandonedCartService.php',
                'app/Services/Storefront/StorefrontMarketingStop.php',
                'app/Services/Storefront/StorefrontSellingGate.php',
            ],
            'driven_by' => \Tests\Feature\Storefront\MarketingStopAbandonedCartTest::class,
            'drives' => self::DRIVES_THE_COMMAND,
            'reason' => 'A reminder invites a purchase, so a cart of a market that may not sell is neither selected nor reminded nor recorded, and is reminded once the market sells again (I1-07.2). The pause is reached through StorefrontMarketingStop::skips, and the suite runs this command with the market paused in each of the three modes.',
        ],
        'channels:amazon-reports' => [
            'through' => [
                'app/Services/SalesChannels/Support/ChannelAccountMarketStop.php',
                'app/Services/Storefront/StorefrontSellingGate.php',
            ],
            'driven_by' => \Tests\Feature\SalesChannels\ChannelMarketStopTest::class,
            'drives' => self::DRIVES_THE_MECHANISM,
            'reason' => 'It pulls Amazon reports for an account, and every call out passes ChannelHttp, which asks the per-market stop of a '
                . 'write that changes what is offered for sale (H2-12, I2-09). A report is a read and is asked for while its market is '
                . 'paused. Its chain names an Amazon client directly, which is how this scan can see the gate at all.',
        ],
        'channels:decisions' => [
            'through' => [
                'app/Services/SalesChannels/Support/ChannelAccountMarketStop.php',
                'app/Services/Storefront/StorefrontSellingGate.php',
            ],
            'driven_by' => \Tests\Feature\SalesChannels\AStoppedMarketFinishesItsChannelOrdersTest::class,
            'drives' => self::DRIVES_THE_MECHANISM,
            'reason' => 'It sends the decisions taken on returns and on package splits to the marketplace, and every call out passes '
                . 'ChannelHttp, which asks the per-market stop only of a write that changes what is offered for sale (H2-12). Both finish '
                . 'an order that was already placed, so a paused market goes on sending them (I2-09, GCC-12), which the named suite '
                . 'drives.',
        ],
        'channels:dispatch' => [
            'through' => [
                'app/Services/SalesChannels/Dispatch/OrderPlacedAfterTheStop.php',
                'app/Services/SalesChannels/Support/ChannelAccountMarketStop.php',
                'app/Services/Storefront/StorefrontSellingGate.php',
            ],
            'driven_by' => \Tests\Feature\SalesChannels\AnOrderPlacedAfterTheStopWaitsForAPersonTest::class,
            'drives' => self::DRIVES_THE_COMMAND,
            'reason' => 'It turns an open marketplace order into a shipment, and every order passes DispatchGate, which asks whether its '
                . 'buyer ordered after the market of the account had stopped (I2-09, GCC-12). Only such an order is held, and only where '
                . 'gcc.sales_channels.dispatch.an_order_placed_after_the_stop says held_for_a_person: one placed before the stop is '
                . 'dispatched while its market is paused, and in the default reading so is every other.',
        ],
        'customer-messages:send' => [
            'through' => [
                'app/Services/CustomerMessages/CustomerMessenger.php',
                'app/Services/Storefront/StorefrontMarketingStop.php',
                'app/Services/Storefront/StorefrontSellingGate.php',
            ],
            'driven_by' => \Tests\Feature\Storefront\StorefrontMarketingStopTest::class,
            'drives' => self::DRIVES_THE_MECHANISM,
            'reason' => 'It sends what customers are to be told, and CustomerMessenger::mayWrite asks the stop of the message\'s own market before an offer leaves. News of an order is no offer and leaves while its market is paused, because the order it is about was already placed.',
        ],
        'odoo:drain' => [
            'through' => [
                'app/Services/SalesChannels/Support/ChannelAccountMarketStop.php',
                'app/Services/Storefront/StorefrontSellingGate.php',
            ],
            'driven_by' => \Tests\Feature\SalesChannels\ChannelMarketStopTest::class,
            'drives' => self::DRIVES_THE_MECHANISM,
            'reason' => 'It drains the accounting outbox to Odoo through OdooClient, which calls out through ChannelHttp (H2-12). The journal '
                . 'entry it writes records a cost that was incurred and says of itself that it finishes what was already placed, and an '
                . 'accounting account names no market, so a paused market holds back no entry (I2-09, A1-02).',
        ],
        'odoo:hear' => [
            'through' => [
                'app/Services/SalesChannels/Support/ChannelAccountMarketStop.php',
                'app/Services/Storefront/StorefrontSellingGate.php',
            ],
            'driven_by' => \Tests\Feature\SalesChannels\ChannelMarketStopTest::class,
            'drives' => self::DRIVES_THE_MECHANISM,
            'reason' => 'It asks Odoo what changed there, through the one OdooClient and its ChannelHttp. It writes nothing in Odoo, and the per-market stop is asked only of a write that changes what is offered for sale, so a paused market goes on hearing of its papers.',
        ],
        'odoo:note-money' => [
            'through' => [
                'app/Services/SalesChannels/Support/ChannelAccountMarketStop.php',
                'app/Services/Storefront/StorefrontSellingGate.php',
            ],
            'driven_by' => \Tests\Feature\SalesChannels\ChannelMarketStopTest::class,
            'drives' => self::DRIVES_THE_MECHANISM,
            'reason' => 'It notes the payments and refunds of the shop for Odoo and sends none itself. Its chain names the connection, and through it the one ChannelHttp, which is how this scan sees the gate: money that was paid is written down whatever its market does.',
        ],
        'odoo:reconcile' => [
            'through' => [
                'app/Services/SalesChannels/Support/ChannelAccountMarketStop.php',
                'app/Services/Storefront/StorefrontSellingGate.php',
            ],
            'driven_by' => \Tests\Feature\SalesChannels\ChannelMarketStopTest::class,
            'drives' => self::DRIVES_THE_MECHANISM,
            'reason' => 'It reads back from Odoo to reconcile what was sent, through the same OdooClient and the same ChannelHttp. It writes '
                . 'nothing there, and the per-market stop is asked only of a write that changes what is offered for sale, so a paused '
                . 'market is reconciled like any other (H2-12, I2-09).',
        ],
        'odoo:tell' => [
            'through' => [
                'app/Services/SalesChannels/Support/ChannelAccountMarketStop.php',
                'app/Services/Storefront/StorefrontSellingGate.php',
            ],
            'driven_by' => \Tests\Feature\SalesChannels\ChannelMarketStopTest::class,
            'drives' => self::DRIVES_THE_MECHANISM,
            'reason' => 'It sends Odoo what happened in the shop, through the one OdooClient and its ChannelHttp, which asks the per-market stop of a write that changes what is offered for sale. A paper of a sale that was made is none, so it goes out while its market is paused.',
        ],
        'product-feed:write' => [
            'through' => [
                'app/Services/Seo/StorefrontSeo.php',
                'app/Services/Storefront/StorefrontSellingGate.php',
            ],
            'driven_by' => \Tests\Feature\Storefront\StorefrontLifecycleTest::class,
            'drives' => self::DRIVES_THE_MECHANISM,
            'reason' => 'It writes the goods of every market a search engine may be shown, and StorefrontSeo::isIndexable asks whether that market may sell. A paused market is left out of the run, as it is left out of the pages that name the other languages and countries of an address.',
        ],
        'sitemap:write' => [
            'through' => [
                'app/Services/Seo/StorefrontSeo.php',
                'app/Services/Storefront/StorefrontSellingGate.php',
            ],
            'driven_by' => \Tests\Feature\Storefront\StorefrontLifecycleTest::class,
            'drives' => self::DRIVES_THE_MECHANISM,
            'reason' => 'It writes the addresses of every market a search engine may be shown, and StorefrontSeo::isIndexable asks whether that market may sell. A paused market is in no file while it is paused and comes back with the night after it sells again.',
        ],
    ];

    /**
     * The two gates a chain reaches the PAUSE through. Naming either is asking the question, wherever in the chain it happens.
     *
     * `StorefrontQueues` is deliberately NOT one of them, and the test it used to sit in is the reason to say so. A market's queue name is
     * how a market's queued work can be HELD -- `queue:pause storefront-kw`, driven by `APausedMarketsJobsWaitRatherThanVanishTest` -- and
     * that is the framework's pause of a QUEUE, not the lifecycle's pause of a MARKET. Every command that dispatches a job which carries
     * its market reaches `StorefrontQueues` through `CarriesItsStorefront`, so counting it would have answered that most of the schedule
     * consults the pause, which is false in the direction that matters: none of those commands asks whether the market is paused, and the
     * work they queue waits only because a person has also paused that market's queue.
     */
    private const THE_GATES_THAT_ASK = ['StorefrontSellingGate', 'StorefrontMarketingStop'];

    /**
     * The lifecycle's readers that no other class on this platform declares: naming one is asking it, and nothing else need be named.
     *
     * Measured and not assumed, by `test_the_readers_matched_on_their_own_are_the_lifecycles_alone`, so a second class declaring an
     * `apiPause()` tomorrow fails that test rather than quietly widening this rule.
     */
    private const READERS_THE_LIFECYCLE_ALONE_DECLARES = ['isOpenForSale', 'stopModeOf', 'customerMessageOf', 'apiPause', 'stopsOf'];

    /**
     * A reader whose NAME is common property, so the lifecycle has to be named beside it -- and the reason the bare class name is not
     * enough on its own, which cost a run to learn.
     *
     * Until this round the rule held the bare name `StorefrontLifecycle` and read "names the class that knows about pauses" as "asks
     * whether this market is paused". Then `MarketsAnOperatorHasOpened` -- reached from `StorefrontResolver`, which nearly the whole
     * schedule reaches -- named `StorefrontLifecycle::ACTIVE` to read a STATE NAME, and the census answered thirty-two of thirty-eight. It
     * is the same mistake `StorefrontQueues` would have made in the paragraph above: borrowing the vocabulary is not putting the question.
     *
     * `statusOf` cannot be matched on its own either, in the other direction: `ProductList`, `ShipmentDiscovery` and a dozen more declare
     * one and answer about their own subject with it. Named beside the lifecycle it is a call to the lifecycle and nothing else.
     */
    private const READERS_WHOSE_NAME_IS_COMMON_PROPERTY = ['statusOf'];

    /**
     * The one class the scan does not follow. It says whose a screen of the panel is, for the request that opens it, and names every screen to do so.
     *
     * `ThemePermissionService` asks it which theme a request works on, and a command that publishes a theme or draws a storefront reaches that service.
     * Followed through it, `commerce:campaigns-tick` and `theme:publish-due` would be said to consult the pause because the cart marketing screen does.
     * Without the modules a panel route names, the service answers before it asks; that is asserted below, with the list of who else names the class.
     */
    private const WHOSE_A_SCREEN_IS = StaffMarketScreens::class;

    /**
     * Two more the scan does not follow. Each names every rule or every coupon of the shop, the pause among them, and is asked by a command for one of them only:
     * followed through them, twenty commands would be said to ask for the pause because a page beside them does.
     */
    private const NAMES_THEM_ALL = [PolicyRegistry::class, CouponsOfAGroup::class];

    /** The class the readers belong to: a chain that calls a common-named one names this too, as an import, a type or a `::`. */
    private const THE_LIFECYCLE = 'StorefrontLifecycle';

    /**
     * WHAT THIS REPLACED, and why it is the kind of test this programme calls worse than none.
     *
     * Until round 13 this file asserted `no scheduled command asks whether its market is PAUSED` and was GREEN, and two tracker rows
     * (M2-V7, M-504) carried that sentence as a known gap with `pausing Kuwait ... does not stop its abandoned-cart mail` written out as
     * the consequence. Both were FALSE. The scan read `sourceOf($command)` -- the command CLASS's own file -- and a command class names no
     * market service: `SendAbandonedCartReminders` mentions none of these four names once. The consultation is one call further in, in
     * `AbandonedCartService`, and `MarketingStopAbandonedCartTest` had been driving it in all three pause modes since I1-07.2. So the
     * census asserted a gap that the suite beside it disproved, and the assertion passed because it looked in the wrong file.
     *
     * The measured answer is NINE of the fifty-nine, through two gates. It was six of forty-two until 2026-12-31, when the seventeen commands written since were read:
     * the messages to customers, the list of goods for the advertisers and the sitemap ask as well. The register is enforced in both directions: a command that
     * starts consulting the pause fails this test until it is entered, and an entry naming a command that does not fails until it goes.
     */
    public function test_which_scheduled_commands_consult_the_market_pause_is_measured_through_what_they_call(): void
    {
        $consultThePause = [];

        foreach ($this->scheduledCommands() as $command) {
            if ($this->whereTheChainOf($command)->consultsThePause !== []) {
                $consultThePause[] = $command;
            }
        }

        sort($consultThePause);

        $this->assertSame(
            array_keys(self::WHICH_COMMANDS_CONSULT_THE_PAUSE),
            $consultThePause,
            'which scheduled commands consult the market pause has changed: enter or remove it above, and re-read M2-V7 and M-504 with it',
        );
    }

    /** The other fifty run whether their market is paused or not, which is the half the tracker rows that cite this census are about. */
    public function test_the_other_scheduled_commands_run_whether_their_market_is_paused_or_not(): void
    {
        $doNot = array_values(array_diff($this->scheduledCommands(), array_keys(self::WHICH_COMMANDS_CONSULT_THE_PAUSE)));

        $this->assertCount(12, self::WHICH_COMMANDS_CONSULT_THE_PAUSE, 'the count the tracker rows quote');
        $this->assertCount(64, $doNot, 'the schedule has changed size: this count is what the tracker rows quote');

        foreach ($doNot as $command) {
            $this->assertSame(
                [],
                $this->whereTheChainOf($command)->consultsThePause,
                "{$command} now consults the market pause: enter it in WHICH_COMMANDS_CONSULT_THE_PAUSE",
            );
        }
    }

    /**
     * WHAT THIS SCAN DOES NOT SAY, stated here rather than left for a reader to assume: that the fifty CANNOT reach the pause.
     *
     * The closure follows what a class NAMES. A marketplace connector is chosen per channel at runtime, so `channels:sync`,
     * `channels:publish` and the rest reach `ChannelHttp` -- and therefore the same per-market stop -- through a client this scan cannot
     * see from their source. The entries above that go through `ChannelHttp` are the commands whose chains name a client outright. So "does
     * not consult" here means "by no path this scan can follow", and the gate itself is the thing to read: every call out passes it,
     * whichever command made the call.
     */
    public function test_the_gate_the_scan_cannot_always_see_is_the_one_every_marketplace_call_passes(): void
    {
        $http = $this->withoutComments((string) file_get_contents(base_path('app/Services/SalesChannels/Support/ChannelHttp.php')));

        // ChannelHttp holds none of the four names itself: it asks the per-market stop, and the stop asks the gate. That is the chain,
        // and writing it out is the point -- a reader who expected `isOpenForSale` in ChannelHttp would conclude the gate was gone.
        $this->assertStringContainsString(
            'ChannelAccountMarketStop',
            $http,
            'the per-market channel stop is no longer asked inside the one place every channel call goes through',
        );

        $this->assertTrue(
            $this->namesThePause((string) file_get_contents(base_path('app/Services/SalesChannels/Support/ChannelAccountMarketStop.php'))),
            'the per-market channel stop no longer reaches the market pause, so the channel entries above prove nothing',
        );
    }

    /**
     * The teeth of the sharpened rule: asking about a stop is told apart from borrowing the lifecycle's vocabulary.
     *
     * Without this the rule above is unmeasured in both directions at once, which is how a census comes to answer thirty-two of
     * thirty-eight and stay green. The four real files are the four cases there are: a file that calls a reader on the lifecycle, a file
     * that names a gate, the lifecycle itself, and a file that names the lifecycle to read a state NAME and asks nothing.
     */
    public function test_asking_whether_a_market_is_stopped_is_told_apart_from_naming_the_class_that_knows(): void
    {
        $sourceOf = fn (string $file): string => (string) file_get_contents(base_path($file));

        $this->assertTrue(
            $this->namesThePause($sourceOf('app/Services/Storefront/StorefrontSellingGate.php')),
            'the gate calls isOpenForSale on the lifecycle and reads as asking nothing, so every entry above proves nothing',
        );
        $this->assertTrue(
            $this->namesThePause($sourceOf('app/Services/Storefront/StorefrontMarketingStop.php')),
            'naming a gate is asking through it, and the abandoned-cart entry is reached this way and no other',
        );
        $this->assertFalse(
            $this->namesThePause($sourceOf('app/Services/Storefront/StorefrontLifecycle.php')),
            'the lifecycle reads as CONSULTING itself, so every chain that reaches its file at all would count as a consultation',
        );
        $this->assertFalse(
            $this->namesThePause($sourceOf('app/Services/Storefront/MarketsAnOperatorHasOpened.php')),
            'a file that names the lifecycle to read a STATE NAME reads as asking about a stop, which is the over-count this replaced',
        );

        // The rule's halves, as the smallest sources that hold them, so none of them can quietly stop mattering.
        $this->assertTrue(
            $this->namesThePause('<?php function f(StorefrontLifecycle $lifecycle, string $c) { return $lifecycle->statusOf($c); }'),
            'a common reader called on a named lifecycle is the shape of a real consultation and reads as none',
        );
        $this->assertFalse(
            $this->namesThePause('<?php $state = StorefrontLifecycle::ACTIVE;'),
            'the lifecycle named without a reader is vocabulary, not a question',
        );
        $this->assertFalse(
            $this->namesThePause('<?php class ProductList { public function statusOf(Product $p): string { return $p->status; } }'),
            'another class with a statusOf of its own answers about its own subject and must not count',
        );
        $this->assertTrue(
            $this->namesThePause('<?php $this->lifecycle->isOpenForSale($country);'),
            'a reader the lifecycle alone declares is a call to it whether or not its class is named in the same file',
        );
    }

    /**
     * The readers this rule matches on their own really are the lifecycle's own, measured rather than assumed.
     *
     * This is what lets `isOpenForSale` count without `StorefrontLifecycle` beside it. A second class declaring an `apiPause()` or a
     * `stopModeOf()` would make that shortcut answer about something else entirely, and it fails here the day it is written.
     */
    public function test_the_readers_matched_on_their_own_are_the_lifecycles_alone(): void
    {
        foreach (self::READERS_THE_LIFECYCLE_ALONE_DECLARES as $reader) {
            $found = (string) shell_exec(sprintf(
                'cd %s && grep -rlI --include=%s -E %s app Modules 2>/dev/null',
                escapeshellarg(base_path()),
                escapeshellarg('*.php'),
                escapeshellarg('function\s+' . $reader . '\s*\('),
            ));

            $declaredIn = array_values(array_filter(array_map('trim', explode("\n", $found))));
            sort($declaredIn);

            $this->assertSame(
                ['app/Services/Storefront/StorefrontLifecycle.php'],
                $declaredIn,
                $reader . ' is declared outside the lifecycle now, so matching it on its own answers about something else: move it '
                    . 'to READERS_WHOSE_NAME_IS_COMMON_PROPERTY',
            );
        }
    }

    /**
     * The teeth of the scan, and the reason the old one was green: the consultation is NOT in the command's own file, so a scan that reads
     * only that file finds nothing. This asserts both halves -- each command's own source is clean, and each chain is not.
     */
    public function test_no_consultation_is_in_a_commands_own_file_which_is_why_reading_only_that_file_proved_nothing(): void
    {
        foreach (array_keys(self::WHICH_COMMANDS_CONSULT_THE_PAUSE) as $command) {
            $own = $this->withoutComments((string) $this->sourceOf($command));

            foreach ([...self::THE_GATES_THAT_ASK, ...self::READERS_THE_LIFECYCLE_ALONE_DECLARES, ...self::READERS_WHOSE_NAME_IS_COMMON_PROPERTY, self::THE_LIFECYCLE] as $name) {
                $this->assertStringNotContainsString(
                    $name,
                    $own,
                    "{$command} now names {$name} itself, so this test no longer demonstrates why a one-file scan was wrong: say so here",
                );
            }

            $this->assertNotSame([], $this->whereTheChainOf($command)->consultsThePause, "{$command} is declared to consult the pause and its chain does not");
        }
    }

    /** Stopping at that class is right only while nothing asks it outside a request for a screen: a file that starts to name it has to be read. */
    public function test_whose_a_screen_is_is_asked_only_of_a_request_for_one(): void
    {
        $askers = [];
        foreach ((new Finder())->files()->in(app_path())->name('*.php') as $file) {
            if ($file->getBasename('.php') !== class_basename(self::WHOSE_A_SCREEN_IS)
                && str_contains($this->withoutComments($file->getContents()), class_basename(self::WHOSE_A_SCREEN_IS))) {
                $askers[] = $file->getRelativePathname();
            }
        }
        sort($askers);

        $this->assertSame([
            'Http/Controllers/Admin/LongSheetController.php',
            'Http/Middleware/ModulePermissionMiddleware.php',
            // A long list is written behind the panel. It asks for which countries the page of its address answers the employee who wanted it, and no market whether it is paused.
            'Services/Documents/LongSheets.php',
            'Services/Theme/ThemePermissionService.php',
        ], $askers);
        $this->assertSame([], StaffModuleAccess::modulesOf(request: request()), 'a command serves no route of the panel');
        $this->assertMatchesRegularExpression(
            '/if \(StaffModuleAccess::modulesOf\(request: \$request\) === \[\]\) \{\s+return [^;]+;\s+\}\s+\$named = StaffMarketScreens::/',
            (string) file_get_contents(app_path('Services/Theme/ThemePermissionService.php')),
            'and the service answers a request without one before it asks whose the screen is',
        );
    }

    /** Every file an entry names is really in that command's chain and its code really reaches the pause: an entry cannot cite a file at random. */
    public function test_each_entry_names_the_files_the_pause_is_actually_reached_through(): void
    {
        foreach (self::WHICH_COMMANDS_CONSULT_THE_PAUSE as $command => $declared) {
            $chain = $this->whereTheChainOf($command);

            $this->assertGreaterThan(200, strlen($declared['reason']), "{$command} needs a reason a person can disagree with");
            $this->assertTrue(class_exists($declared['driven_by']), "{$command} names a suite that does not exist");
            $this->assertContains($declared['drives'], [self::DRIVES_THE_COMMAND, self::DRIVES_THE_MECHANISM], "{$command} says its suite drives something that is neither");

            foreach ($declared['through'] as $file) {
                $this->assertContains($file, $chain->files, "{$command} names {$file} and it is not in what the command calls");
                $this->assertTrue(
                    $this->namesThePause((string) file_get_contents(base_path($file))),
                    "{$command} names {$file} as a step to the pause and its code holds none of the names that reach it",
                );
            }
        }
    }

    /**
     * What a source scan can never say: that the pause really stops the work. The suite each entry names does, and the entry has to say
     * WHICH of the two things that suite drives -- the command, or the gate the command calls. The distinction is the honest one: a suite
     * that drives the gate proves the gate and leaves the chain scan above to say that this command reaches it.
     */
    public function test_the_suite_each_entry_names_drives_what_the_entry_says_it_drives(): void
    {
        foreach (self::WHICH_COMMANDS_CONSULT_THE_PAUSE as $command => $declared) {
            $source = (string) file_get_contents((string) (new ReflectionClass($declared['driven_by']))->getFileName());

            $this->assertStringContainsString(
                'StorefrontLifecycle',
                $source,
                "{$declared['driven_by']} is named as the proof of a PAUSE and never puts a market into one",
            );

            if ($declared['drives'] === self::DRIVES_THE_COMMAND) {
                $this->assertStringContainsString($command, $source, "{$declared['driven_by']} is said to drive {$command} and does not run it");

                continue;
            }

            $gate = basename((string) end($declared['through']), '.php');
            $named = array_filter($declared['through'], fn (string $file): bool => str_contains($source, basename($file, '.php')));

            $this->assertNotSame([], $named, "{$declared['driven_by']} is said to drive the gate {$command} calls and names none of its steps ({$gate})");
        }
    }

    /**
     * Everything one scheduled command calls, within this repository, and which of those files consult the pause.
     *
     * The closure is over what a class NAMES: its `use` imports, and the bare class names resolved against its own namespace. The second
     * half is not an extra -- it is the half that was missing. `StorefrontMarketingStop` reaches the pause through
     * `StorefrontSellingGate`, and the two live in the same namespace, so there is no import to follow and an import-only closure stops
     * one step short of the decision. Comments are stripped with PHP's own tokeniser before names are read, so a class a docblock
     * MENTIONS is not followed: a mention is not a call, and this suite has been caught by its own explanations before.
     *
     * It stops at {@see self::WHOSE_A_SCREEN_IS}, which is asked about a request for a screen of the panel, and a command has none.
     *
     * Followed only into `app/` and `Modules/`: a framework class is not where this platform decides about a market, and following vendor
     * would walk the world.
     */
    private function whereTheChainOf(string $command): object
    {
        $resolved = Artisan::all()[$command] ?? null;

        if ($resolved === null) {
            return new class {
                /** @var list<string> */
                public array $files = [];
                /** @var list<string> */
                public array $consultsThePause = [];
            };
        }

        $start = (new ReflectionClass($resolved))->getFileName();
        $seen = [];
        $queue = $start === false ? [] : [(string) $start];

        while ($queue !== []) {
            $file = array_shift($queue);

            if (isset($seen[$file]) || !is_file($file)) {
                continue;
            }

            $seen[$file] = true;

            foreach ($this->classesNamedIn((string) file_get_contents($file)) as $class) {
                $next = in_array($class, [self::WHOSE_A_SCREEN_IS, ...self::NAMES_THEM_ALL], true) ? null : $this->fileOfOurOwn($class);

                if ($next !== null && !isset($seen[$next])) {
                    $queue[] = $next;
                }
            }
        }

        $files = array_map(fn (string $path): string => str_replace(base_path() . DIRECTORY_SEPARATOR, '', $path), array_keys($seen));
        sort($files);

        $consults = array_values(array_filter($files, fn (string $file): bool => $this->namesThePause((string) file_get_contents(base_path($file)))));

        return new class($files, $consults) {
            /**
             * @param list<string> $files
             * @param list<string> $consultsThePause
             */
            public function __construct(public array $files, public array $consultsThePause)
            {
            }
        };
    }

    /**
     * Whether one file's CODE -- not its comments -- ASKS whether a market is stopped.
     *
     * A name the file DECLARES is not a question it asks: `StorefrontLifecycle` holds every reader in the list and is the answer, not a
     * caller of it, and counting it would have made every chain that merely reaches the lifecycle's file read as a consultation.
     */
    private function namesThePause(string $source): bool
    {
        $code = $this->withoutComments($source);

        foreach ([...self::THE_GATES_THAT_ASK, ...self::READERS_THE_LIFECYCLE_ALONE_DECLARES] as $name) {
            if ($this->namesWithoutDeclaring($code, $name)) {
                return true;
            }
        }

        if (!$this->namesWithoutDeclaring($code, self::THE_LIFECYCLE)) {
            return false;
        }

        foreach (self::READERS_WHOSE_NAME_IS_COMMON_PROPERTY as $reader) {
            if ($this->namesWithoutDeclaring($code, $reader)) {
                return true;
            }
        }

        return false;
    }

    /** One name, present in this code and not declared by it -- a call or a reference rather than the thing itself. */
    private function namesWithoutDeclaring(string $code, string $name): bool
    {
        if (!str_contains($code, $name)) {
            return false;
        }

        return preg_match('/\b(?:function|class|interface|trait|enum)\s+' . preg_quote($name, '/') . '\b/', $code) !== 1;
    }

    /** PHP's own tokeniser rather than a regular expression, so a string holding `//` is not mistaken for a comment. */
    private function withoutComments(string $source): string
    {
        $code = '';

        foreach (token_get_all($source) as $token) {
            $code .= is_array($token) ? (in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true) ? ' ' : $token[1]) : $token;
        }

        return $code;
    }

    /**
     * Every class one file names: the imports, and the bare names resolved against the file's own namespace.
     *
     * @return list<string>
     */
    private function classesNamedIn(string $source): array
    {
        preg_match('/^namespace\s+([^;]+);/m', $source, $own);
        $namespace = isset($own[1]) ? trim($own[1]) : null;

        $code = $this->withoutComments($source);

        preg_match_all('/^use\s+([A-Za-z0-9_\\\\]+)(?:\s+as\s+\w+)?;/m', $code, $imported);
        $named = $imported[1];

        if ($namespace !== null) {
            preg_match_all('/\b([A-Z][A-Za-z0-9_]*)\b/', $code, $bare);

            foreach (array_unique($bare[1]) as $name) {
                $named[] = $namespace . '\\' . $name;
            }
        }

        return array_values(array_unique($named));
    }

    /** Where one of this repository's own classes lives, or null for a framework or package class, which this scan does not follow. */
    private function fileOfOurOwn(string $class): ?string
    {
        if (!str_starts_with($class, 'App\\') && !str_starts_with($class, 'Modules\\')) {
            return null;
        }

        if (!class_exists($class) && !interface_exists($class) && !trait_exists($class)) {
            return null;
        }

        $file = (new ReflectionClass($class))->getFileName();

        return $file === false ? null : (string) $file;
    }

    private function sourceOf(string $command): ?string
    {
        $resolved = Artisan::all()[$command] ?? null;

        if ($resolved === null) {
            return null;
        }

        $file = (new ReflectionClass($resolved))->getFileName();

        return $file === false ? null : (string) file_get_contents($file);
    }
}
