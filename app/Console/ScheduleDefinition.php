<?php

namespace App\Console;

use App\Services\Backup\BackupPlan;
use App\Services\Documents\LongSheets;
use App\Services\Geography\Matching\CarrierPlacesSwitch;
use App\Services\Geography\GeographySwitch;
use App\Services\Geography\Works\DirectoryWorks;
use App\Services\Odoo\Contracts\RunsByTheClock;
use App\Services\OperationalCosts\Support\OperationalCostsSwitch;
use App\Services\Payments\Bnpl\BnplMode;
use App\Services\Payments\ChecksOfTheMoney;
use App\Services\Payments\FollowsUpPayments;
use Illuminate\Console\Scheduling\Schedule;

/**
 * Everything this platform runs on a clock, in one readable place.
 *
 * It lived in the `withSchedule` closure in `bootstrap/app.php`, which Laravel invokes from
 * `Artisan::starting` — so the schedule exists only inside a console process. A web request never
 * starts Artisan, which meant the admin Scheduler page could show the runs it had recorded and
 * could not show what is *supposed* to run: an operator could see that `payouts:mature` failed last
 * night and not that it should fire again at 02:00, and a task that had never run once was
 * indistinguishable from a task that does not exist.
 *
 * Naming it lets both callers read the same definition: the console registers it as before, and the
 * monitoring collector applies it to a throwaway Schedule to enumerate what is defined. There is
 * still exactly one list, so a task added here is monitored the moment it exists.
 */
class ScheduleDefinition
{
    public static function define(Schedule $schedule): void
    {
        // Abandoned-cart reminder emails. This command is the only sender of them, so without a
        // schedule the retention feature ships but never actually emails anyone.
        $schedule->command('cart:remind-abandoned')->everyThirtyMinutes()->withoutOverlapping();

        // What the shop has to say to single customers. The first finds what is worth saying, the second says it; both do nothing while every kind is off.
        $schedule->command('customer-messages:gather')->hourlyAt(12)->withoutOverlapping();
        $schedule->command('customer-messages:send')->everyMinute()->withoutOverlapping(30);

        // The sales told to the houses the shop advertises with, by the server beside the browser. Nothing while the owner has it off.
        $schedule->command('ads:tell-sales')->everyMinute()->withoutOverlapping(30);
        $schedule->command('product-feed:write')->hourlyAt(41)->withoutOverlapping(120);

        // Which offer of a shared card stands first, for what no saved product tells of: a delivery table, a rating, a clearance sale that ran out. Nothing while the shop has it off.
        $schedule->command('product-cards:keep')->everyTenMinutes()->withoutOverlapping(30);
        $schedule->command('product-cards:keep --find')->hourlyAt(27)->withoutOverlapping(60);

        // Mature vendor earnings out of the return window and roll up settlements. Order earnings are
        // recorded pending with an available_at; `--release` matures a delivered order's earning to
        // available so the seller can be settled and paid. Without this run nothing ever matures and no
        // seller can be paid through the ledger. (Requires the server cron `* * * * * php artisan
        // schedule:run` to be installed — a deployment step.)
        $schedule->command('marketplace:settle --release')->dailyAt('02:00')->withoutOverlapping();

        // Holds what the people of the shop earn against their orders, after the sellers' run because both read the same days of holding. It pays nobody, and reads
        // nothing while the shop has it off.
        $schedule->command('creators:commissions')->dailyAt('02:40')->withoutOverlapping();

        // How fast the goods sell, for the orders the shop suggests. It reads nothing while the suggestions are off.
        $schedule->command('buying:count-paces')->dailyAt('00:50')->withoutOverlapping(120)->runInBackground();

        // Hides the pages of people nothing happened on for a long time, only where the shop has both switches for it on.
        $schedule->command('profiles:hide-quiet')->dailyAt('02:55')->withoutOverlapping();

        // Tells each person who looks after a page what their links brought. It writes to nobody while the shop has that off, and to nobody twice in a month.
        $schedule->command('creators:write-figures')->monthlyOn(1, '09:20')->withoutOverlapping();

        // Second-touch abandoned-cart reminder. The command supports staged drips but only stage 1 was
        // scheduled, so a second reminder never sent. Runs daily; still gated by the admin toggle.
        $schedule->command('cart:remind-abandoned --stage=2')->dailyAt('10:00')->withoutOverlapping();

        // Evaluate seller SLA thresholds into the breach ledger. Previously only the admin button ran
        // this, so breaches went stale between manual clicks.
        $schedule->command('marketplace:evaluate-sla')->dailyAt('03:00')->withoutOverlapping();

        // Recompute what each seller should be looking at. Hourly rather than daily because the
        // things it raises — stock about to run out, an order approaching its deadline — stop being
        // useful the moment they are stale.
        $schedule->command('seller:refresh-insights')->hourly()->withoutOverlapping();

        // Publish the theme versions a merchant scheduled. Five minutes is the resolution the
        // builder promises, and matches the heartbeat that tells the dashboard the cron is alive —
        // a scheduled publish is only as trustworthy as the run that fires it.
        $schedule->command('theme:publish-due')->everyFiveMinutes()->withoutOverlapping();
        $schedule->command('profiles:publish-due')->everyFiveMinutes()->withoutOverlapping();

        // Promote issues nobody has answered. Every four hours rather than hourly: escalation asks
        // how long something has stood, and that answer changes slowly. Running it as often as
        // detection would spend a sweep to learn nothing almost every time.
        $schedule->command('seller:escalate-issues')->everyFourHours()->withoutOverlapping();

        // Seller rules. Every fifteen minutes is the floor a rule's own cooldown is measured
        // against — a rule set to run hourly still runs hourly; this only decides how often the
        // sweep asks. Non-overlapping, because two sweeps evaluating the same rule would each see
        // the pre-run state and could both act on the same listing.
        $schedule->command('seller:run-automation')->everyFifteenMinutes()->withoutOverlapping();

        // Webhook retries. The schedule lives on the delivery row rather than in the queue's own
        // delayed jobs, so that a seller can read "next attempt in eight minutes" on their screen —
        // and so nothing is lost to a worker restart. This sweep is what turns the schedule into
        // work.
        $schedule->command('seller:retry-webhooks')->everyFiveMinutes()->withoutOverlapping();

        // Bulk price and stock changes are queued, which makes them depend on a worker running. A
        // deployment without one would leave every bulk job at `queued` for ever while the app shows
        // the seller a change that is never going to happen — the exact failure the receipt exists to
        // prevent. Where a worker does exist this sweep finds nothing.
        $schedule->command('seller:run-stuck-bulk-jobs')->everyMinute()->withoutOverlapping();

        // The map search engines read. It walks every page of the shop, which takes minutes, so it does not hold up the minute it starts in.
        $schedule->command('sitemap:write')->dailyAt('04:50')->withoutOverlapping(60)->runInBackground();
        // The smaller copies of pictures uploaded before there were any, or by an import. A part each time, so a large shop is done within days and never held up.
        $schedule->command('pictures:sizes')->everyTwoHours(40)->withoutOverlapping(60)->runInBackground();

        // Reconcile the storefront search index against the catalogue in case a bulk import bypassed the
        // model observer that keeps it fresh in realtime.
        $schedule->command('search:reindex-products')->weekly()->sundays()->at('04:00')->withoutOverlapping();

        /*
        | Provider fulfillment (M5AZN / Torod Point).
        |
        | All of these do nothing unless FULFILLMENT_INTEGRATIONS_ENABLED is on, and what asks the provider is
        | started only then: a command that does nothing still starts PHP. The recovery sweep is the
        | safety net under every event-driven path (checkout hook, status hook, webhooks, queue jobs): it
        | finds work by state, so a missed hook costs a minute, not correctness. With the `sync` queue
        | driver it also does the dispatching itself, so the scheduler alone is enough to be correct.
        */
        // withoutOverlapping() keeps a cache mutex that, if a run is killed (OOM, deploy restart), would otherwise
        // survive for the default 24 hours and silence the sweep. Each expiry is a few times the run's real length.
        $schedule->command('fulfillment:recover')->everyMinute()->withoutOverlapping(10);
        // The net under a webhook that never arrived: ask the provider about shipments we have not heard of.
        $schedule->command('fulfillment:poll')->everyFifteenMinutes()->withoutOverlapping(30)->runInBackground()->when((bool) config('fulfillment.enabled'));
        // Wakes every five minutes; each provider's own interval setting (default 30) decides whether it is due.
        $schedule->command('fulfillment:sync --only=products,inventory --due')->everyFiveMinutes()->withoutOverlapping(60)->runInBackground()->when((bool) config('fulfillment.enabled'));
        $schedule->command('fulfillment:sync --only=cities')->weekly()->sundays()->at('03:30')->withoutOverlapping(60)->when((bool) config('fulfillment.enabled'));
        $schedule->command('fulfillment:prune')->dailyAt('03:50');
        // Reads for under a minute at a time and goes on where it stopped; while the places of the carriers are switched off, nothing is started.
        $schedule->command('geography:carrier-places')->everyFiveMinutes()->withoutOverlapping(30)->runInBackground()->when(static fn (): bool => app(CarrierPlacesSwitch::class)->isOn());
        // One at a time by a lock of its own that a killed run gives back, so what was cut goes on with the next minute.
        $schedule->command('geography:go-on')->everyMinute()->runInBackground()->when(static fn (): bool => app(GeographySwitch::class)->isOn() && app(DirectoryWorks::class)->hasSomethingToDo());
        $schedule->command('geography:refresh')->monthlyOn(5, '02:40')->when(static fn (): bool => app(GeographySwitch::class)->looksForNewReleases());

        /*
        | Sales channels (Amazon, Trendyol) and operational costs.
        |
        | The channel commands do nothing unless SALES_CHANNELS_ENABLED is on and an account is enabled and holds the matching capability, and the publishing ones write only with
        | the environment write switch, the account's write switch and a recorded approval. Reads and writes are separate commands so each can be scheduled, paused or removed alone.
        | The cost commands are scheduled only while OPERATIONAL_COSTS_ENABLED and OPERATIONAL_COSTS_SCHEDULE_ENABLED are both on (both ship off): running the migrations starts
        | no cost entry, no FIFO consumption and no storage charge. channels:prune is channel housekeeping: it posts nothing, calls nothing outside the server, and stays scheduled
        | whatever the cost switches say.
        */
        $schedule->command('channels:sync --due')->everyFiveMinutes()->withoutOverlapping(30)->runInBackground()->when((bool) config('sales_channels.enabled'));
        $schedule->command('channels:publish --only=stock,price,shipments')->everyFifteenMinutes()->withoutOverlapping(30)->runInBackground()->when((bool) config('sales_channels.enabled'));
        // Two minutes after each order import: divide the pools whose orders changed and send what lowers a quantity (never a raise).
        $schedule->command('channels:publish --only=allocate')->cron('2-59/5 * * * *')->withoutOverlapping(30)->runInBackground()->when((bool) config('sales_channels.enabled'));
        // The outbox, every minute: what changed since the last pass is divided again and what lowers a quantity is sent. A queue worker does this within seconds of the change;
        // this is the net beneath it, and the whole of it on a host with no worker running. It is the same work as the line above, so neither can double-send: the publisher
        // compares every quantity with what it last wrote.
        $schedule->command('channels:stock-events')->everyMinute()->withoutOverlapping(10)->runInBackground()->when((bool) config('sales_channels.enabled'));
        $schedule->command('channels:publish --only=settle')->everyTenMinutes()->withoutOverlapping(30)->when((bool) config('sales_channels.enabled'));
        if (OperationalCostsSwitch::scheduled()) {
            $schedule->command('costs:refresh --days=3')->hourlyAt(37)->withoutOverlapping(60);
            $schedule->command('costs:accrue-storage')->dailyAt('01:20')->withoutOverlapping(60);
        }
        /*
        | Odoo accounting (H2-04). `OdooOutbox::enqueue()` had no caller outside the tests, the drain was a button on a screen and
        | odoo:reconcile was not scheduled at all -- so every piece of this integration existed and nothing ever put a cost into the
        | queue or took one out by itself. A shop that switched the family on and waited saw nothing reach its accountant.
        |
        | All three are behind ODOO_ENABLED and ODOO_AUTO_ENQUEUE_ENABLED, both off as shipped, and each command says which switch
        | stopped it. The cadences differ because the three cost different things: queueing is a row in our own table and contacts
        | nobody, so it is cheap and frequent; the drain talks to Odoo and asks it about every reference before any create, so it is
        | ten-minutely; the reconciliation reads three sources for a whole period, so it is daily and after the hour the channels'
        | own statements have landed. Draining is still behind ODOO_EXTERNAL_WRITES_ENABLED, ODOO_DRAFT_CREATION_ENABLED and the
        | connection's own write permission and recorded approval, which the run asks for itself -- so none of this being scheduled
        | can by itself put a line in anybody's books.
        */
        $schedule->command('odoo:enqueue')->everyFiveMinutes()->withoutOverlapping(30)->runInBackground()->when((bool) config('odoo.enabled'));
        $schedule->command('odoo:drain')->everyTenMinutes()->withoutOverlapping(30)->when((bool) config('odoo.enabled'));
        $schedule->command('odoo:reconcile')->dailyAt('05:25')->withoutOverlapping(60)->runInBackground()->when((bool) config('odoo.enabled'));
        // What the shop and Odoo tell each other (docs/odoo/engine.md). Nothing leaves before the centre has opened a scope and a domain in it.
        $schedule->command('odoo:tell')->everyMinute()->withoutOverlapping(30)->runInBackground()->when((bool) config('odoo.enabled'));
        $schedule->command('odoo:hear')->everyMinute()->withoutOverlapping(30)->runInBackground()->when((bool) config('odoo.enabled'));
        // Goods, prices and partners that changed past the models, and the lines of a price list whose day has come (docs/odoo/trade.md).
        $schedule->command('odoo:trade-sweep')->dailyAt('03:40')->withoutOverlapping(120)->runInBackground()->when((bool) config('odoo.enabled'));
        $schedule->command('odoo:trade-prices')->everyTenMinutes()->withoutOverlapping(30)->runInBackground()->when((bool) config('odoo.enabled'));
        $schedule->command('channels:prune')->dailyAt('03:55');
        $schedule->command('channels:dispatch')->everyFiveMinutes()->withoutOverlapping(30)->runInBackground()->when(config('sales_channels.managed_dispatch_enabled') && config('sales_channels.buyer_data_transfer_enabled'));
        $schedule->command('channels:dispatch-sync')->everyFiveMinutes()->withoutOverlapping(30);
        $schedule->command('channels:purge-buyer-data')->hourlyAt(23)->withoutOverlapping(30);
        $schedule->command('channels:find-shipments')->everyTenMinutes()->withoutOverlapping(30)->runInBackground()->when((bool) config('sales_channels.shipment_discovery.enabled'));
        // Amazon's reports, and the two cadences are what Amazon's own limits allow rather than a preference. `--discover` asks
        // getReports what Amazon holds: it is the ONLY way a settlement report is reached (Amazon schedules those and refuses to
        // let them be requested) and the only way a request whose reply was lost finds its report instead of making a second
        // one -- so it runs daily, after a settlement would have been deposited. The plain run only polls and reads what is
        // ready, which is cheap: getReport is rated at 2 requests a second while createReport allows one a minute.
        $schedule->command('channels:amazon-reports --discover')->dailyAt('04:40')->withoutOverlapping(60)->runInBackground();
        $schedule->command('channels:amazon-reports')->everyThirtyMinutes()->withoutOverlapping(30)->runInBackground();
        // What a person decided: the customer returns they answered and the packages they asked to be cut. Both tables are
        // written by a screen and carried by this run, so without it an approved return is never refunded. Every five minutes
        // because a refused return is somebody waiting, and both pipelines refuse to send twice whatever the pacing.
        $schedule->command('channels:decisions')->everyFiveMinutes()->withoutOverlapping(30)->runInBackground()->when((bool) config('sales_channels.enabled'));

        // Heartbeat: record the last scheduler run in the DB (not cache, which optimize:clear wipes) so
        // the admin dashboard can warn when the server cron `schedule:run` has stopped firing — the
        // failure mode where settlements silently never mature.
        $schedule->call(function () {
            \App\Models\BusinessSetting::updateOrCreate(
                ['type' => 'scheduler_last_run_at'],
                ['value' => now()->toDateTimeString()]
            );
        })->everyFiveMinutes()->name('scheduler-heartbeat')->withoutOverlapping();

        /*
        | Monitoring.
        |
        | The one-minute flush is the collection heartbeat: it drains the request counters that web
        | requests have been incrementing in Redis and takes a reading of every gauge. If it stops,
        | the dashboard reports that monitoring itself has gone blind rather than showing the last
        | numbers it saw as if they were current.
        */
        $schedule->command('monitoring:flush')->everyMinute()->withoutOverlapping()->runInBackground();
        // Health and synthetic checks: probes of the things a request does not touch.
        $schedule->command('monitoring:check')->everyFiveMinutes()->withoutOverlapping();
        // Evaluate alert rules against the series the flush just wrote.
        $schedule->command('monitoring:evaluate')->everyMinute()->withoutOverlapping();
        // Minutes into hours into days, and prune past each resolution's retention.
        $schedule->command('monitoring:rollup')->hourlyAt(3)->withoutOverlapping();
        $schedule->command('monitoring:rollup --prune')->dailyAt('01:45')->withoutOverlapping();

        /*
        | Analytics.
        |
        | Hourly so today's charts are never more than an hour behind, and a nightly pass that
        | rebuilds yesterday (late events, an order paid after midnight) and prunes raw rows past
        | their retention. Rollups are a rebuild of the day, so running them repeatedly is safe.
        */
        $schedule->command('analytics:rollup')->hourlyAt(12)->withoutOverlapping();
        $schedule->command('analytics:rollup --days=2 --prune')->dailyAt('02:15')->withoutOverlapping();

        // Rebuild the per-product engagement summary dynamic collections rank by. After the
        // rollup on purpose: views_30d and carted_30d read analytics_daily, so running first
        // would rank against yesterday twice.
        $schedule->command('commerce:metrics-refresh')->hourlyAt(22)->withoutOverlapping();

        // Campaign lifecycle: the serve path already obeys the window, so this only tidies
        // statuses and flushes caches at the exact transition (§32–33).
        $schedule->command('commerce:campaigns-tick')->everyFiveMinutes()->withoutOverlapping();

        // Compress raw request telemetry into daily rollups for Analytics; the
        // nightly run also prunes raw rows past the retention window.
        $schedule->command('telemetry:rollup')->hourlyAt(7)->withoutOverlapping();
        // Yesterday, once it is over. The hourly run only ever covers the current day, so its last
        // pass at 23:07 left 23:07 to midnight in no daily row at all — fifty-three minutes of
        // every day missing, permanently, once the raw rows aged out.
        $schedule->command('telemetry:rollup --date=yesterday')->dailyAt('00:20')->withoutOverlapping();
        $schedule->command('telemetry:rollup --prune')->dailyAt('01:30')->withoutOverlapping();

        /*
        | Payments whose customer never came back: asked about at their gateway, settled where the money was taken, and
        | the orders of paid payments that have none written. One run for every gateway that can be asked. On as it ships;
        | the shop switches it off in the panel, and the command reads that switch.
        */
        $schedule->command(FollowsUpPayments::COMMAND)->everyTenMinutes()->withoutOverlapping(30);

        // Lays the statements of the gateways beside their payments. It reads and writes nothing while the shop does not keep them.
        $schedule->command('payments:settlements')->hourlyAt(47)->withoutOverlapping(60);

        /*
        | Whether orders, payments, settlements and refunds still agree, every night. Both only read and end with a failure
        | where they find a difference the night before did not have, which is what warns the operators; the page of the books names all that are open.
        | In the foreground, because the exit of a command that runs behind the scheduler is not seen by it.
        */
        $schedule->command(ChecksOfTheMoney::ORDERS)->dailyAt('04:20')->withoutOverlapping(120)->storeOutput();
        $schedule->command(ChecksOfTheMoney::TAX_ROWS)->dailyAt('04:35')->withoutOverlapping(120)->storeOutput();

        /*
        | MyFatoorah: verify payments in flight and settle any that turn out to be paid.
        |
        | On this scheduler rather than a cron entry of its own — the server already runs
        | `schedule:run` every minute, and a second crontab line would be a second thing to install, to
        | remember and to get wrong.
        |
        | Registered only while MYFATOORAH_ENABLED and MYFATOORAH_SCHEDULE_ENABLED are both on, and both
        | ship off: running the migrations must not start a job that calls a payment provider. Ten
        | minutes is the window a customer whose webhook was lost waits for their order, and
        | `withoutOverlapping` matters more here than elsewhere — two sweeps would each verify the same
        | attempts and spend the provider's rate limit twice to reach the same answer.
        */
        if (config('myfatoorah.enabled') && config('myfatoorah.schedule_enabled')) {
            $schedule->command('myfatoorah:reconcile')->everyTenMinutes()->withoutOverlapping(30);
        }

        /*
        | Buy-now-pay-later: ask the provider about payments and operations it never answered, and finish an order
        | release that was interrupted.
        |
        | Registered only while GCC_BNPL_MODE is `prepared`, which ships `off`, for the reason and at the interval of the
        | entry above it.
        */
        if (app(BnplMode::class)->isOn()) {
            $schedule->command('payments:reconcile-bnpl')->everyTenMinutes()->withoutOverlapping(30);
        }

        /*
        | The invoices of what was sold and that nobody has opened, each numbered in the series of the company that sold it.
        |
        | Registered only while GCC_INVOICE_SERIES_ENABLED is on, and it ships off. Five minutes is how long a sale may wait for its
        | number when neither the customer nor an operator opens its invoice.
        */
        if (config('gcc.invoice.series.enabled') === true) {
            $schedule->command('gcc:invoice-numbers:issue')->everyFiveMinutes()->withoutOverlapping(30);
        }

        /*
        | The platform owner's alerts, told to the phones of the operators who may see their market.
        |
        | Registered only while GCC_PLATFORM_ADMIN_ALERT_PUSH is on, and it ships off: which severities are
        | sent and through which push project are the owner's to name. An alert is told once while it stands
        | however often this runs, so a quarter of an hour is how long one may stand before anybody is told,
        | and not how often they are.
        */
        if (config('gcc.platform_admin.alerts.push.enabled') === true) {
            $schedule->command('gcc:platform-admin:alerts:push')->everyFifteenMinutes()->withoutOverlapping(30);
        }

        /*
        | An API surface snapshot, weekly.
        |
        | Four surfaces are wired to render deprecations and a change log — the portal screen, the
        | OpenAPI flag, the Postman annotation and the Monitoring panel — and the snapshot service,
        | diff engine and breaking-change classifier were all built and never run, so all four had
        | nothing to compare against and showed nothing on every install. A snapshot nobody takes is
        | a change log that can never exist.
        */
        $schedule->command('api:snapshot')->weeklyOn(1, '04:10')->withoutOverlapping();

        // Whether a line of the panel's audit trail was changed past the application, and the ties of the lines written since. A night without it is told by the next one.
        $schedule->command('gcc:audit:verify')->dailyAt('03:20')->withoutOverlapping(60);

        // The network address of a visitor without an account goes after the days the owner names; a visitor with nothing goes only once the owner named days for that.
        $schedule->command('gcc:guests:forget')->dailyAt('03:35')->withoutOverlapping(60);

        // A cache kept in files keeps an expired answer until somebody asks for it again, and what a visitor of last week was shown nobody does.
        $schedule->command('cache:forget-expired')->dailyAt('04:10')->withoutOverlapping();

        // The long lists of the panels no worker wrote, and the files whose days are over. Started while the shop has them written behind it.
        $schedule->command('sheets:write')->everyMinute()->withoutOverlapping(60)->runInBackground()->when(static fn (): bool => app(LongSheets::class)->areWrittenLater());

        // The shop's own copy, registered once the owner named a folder for it. It asks every hour whether the hour of the plan went by,
        // so a server that was asleep then, or a copy that failed, is caught up with.
        if (app(BackupPlan::class)->isOn()) {
            $schedule->command('shop:backup --due')->hourlyAt(20)->withoutOverlapping(360)->runInBackground();
        }

        // What the parts of Odoo put on the clock from their own providers.
        foreach (app()->tagged(RunsByTheClock::TAG) as $part) {
            /** @var RunsByTheClock $part */
            $part->putOn($schedule);
        }
    }
}