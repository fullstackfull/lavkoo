<?php

namespace Tests\Feature\Queue;

use App\Console\ScheduleDefinition;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use ReflectionClass;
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
 * that claims no market must not have a market service in the command's own source. The two conditional families
 * (operational costs, MyFatoorah) are enumerated with their switches ON as well as off, so a command behind a
 * switch cannot escape the census by shipping dormant.
 *
 * **What this does not prove**, and the queue's census says the same of itself: that the market a command's work
 * ends up in is the RIGHT one. That is `QueuedWorkRunsInTheMarketOfItsRecordTest`'s and the per-family suites'.
 * Nor does it prove that a PAUSED market's scheduled work waits -- no scheduled command consults the pause today,
 * which `APausedMarketsJobsWaitRatherThanVanishTest` proves for the queue and nothing proves for the clock. That
 * gap is recorded on the rows this file is evidence for rather than hidden by it.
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
            'market' => self::NOT_READ_YET,
            'reason' => 'It asks a provider about shipments nobody has heard of. A provider CONNECTION carries a country -- `ProviderConnectionManager` names "the row that belongs to no country in particular" -- but whether the poll must ask per connection or may ask once for the platform is axis H\'s question and nobody has read it for this purpose.',
        ],
        'fulfillment:sync' => [
            'market' => self::NOT_READ_YET,
            'reason' => 'As the poll: products, inventory and cities are synced per provider connection, and whether a second market\'s connection must be synced separately is the same unread question.',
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
            'market' => self::NOT_READ_YET,
            'reason' => 'Operational costs. Scheduled only while two switches are on, both off as shipped. Whether a cost entry and its FIFO consumption belong to one market is the operational-costs axis\'s question and nobody has read it for this purpose.',
        ],
        'costs:accrue-storage' => [
            'market' => self::NOT_READ_YET,
            'reason' => 'As the refresh: a storage charge is money, and whose money it is depends on an answer this census has not read.',
        ],
        'myfatoorah:reconcile' => [
            'market' => self::NOT_READ_YET,
            'reason' => 'It verifies payments in flight and settles the ones that turn out to be paid. A payment belongs to one market and the settling writes money -- but which account the verification asks, and whether a market\'s attempts may be verified by another market\'s credentials, is the payments axis\'s question and is not read here.',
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
            ['costs:accrue-storage', 'costs:refresh', 'myfatoorah:reconcile'],
            $onlyWithASwitch,
            'the commands that only exist with a switch on are the three on record; a fourth is a command that would escape a census taken as shipped',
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
            [self::EVERY_MARKET_AT_ONCE, self::NO_MARKET_OF_ITS_OWN, self::NOT_READ_YET, self::THE_JOB_IT_QUEUES, self::THE_RECORD_IT_SWEEPS],
            $classes,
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
     * The number this census cannot answer, pinned so it can only go DOWN deliberately. FIVE commands across three
     * axes, each of which has to be read before a market can be declared: the two fulfilment sweeps (axis H's
     * provider connections, which do carry a country), the two cost commands (operational costs) and MyFatoorah's
     * reconciliation (payments). Lowering this number means reading that axis and writing the reason, which is the
     * work; raising it means a new command nobody classified.
     */
    public function test_the_commands_whose_market_question_is_unread_are_the_five_on_record(): void
    {
        $unread = [];
        foreach (self::WHERE_ITS_MARKET_COMES_FROM as $command => $entry) {
            if ($entry['market'] === self::NOT_READ_YET) {
                $unread[] = $command;
            }
        }
        sort($unread);

        $this->assertSame(
            ['costs:accrue-storage', 'costs:refresh', 'fulfillment:poll', 'fulfillment:sync', 'myfatoorah:reconcile'],
            $unread,
        );
    }

    /**
     * The gap this census makes visible and does not close: no scheduled command asks whether a market is PAUSED.
     * `StorefrontLifecycle::apiPause()` holds a market's storefront traffic and `StorefrontQueues` holds its queued
     * work (`APausedMarketsJobsWaitRatherThanVanishTest`), and the clock consults neither -- so pausing Kuwait
     * stops its shoppers and its jobs and does not stop its abandoned-cart mail. Asserted as the current state
     * rather than described, so the day a command does consult the pause this test says so and the rows that cite
     * it are re-read.
     */
    public function test_no_scheduled_command_asks_whether_its_market_is_paused(): void
    {
        $consultThePause = [];
        foreach (array_keys(self::WHERE_ITS_MARKET_COMES_FROM) as $command) {
            $source = $this->sourceOf($command);
            if ($source !== null && (str_contains($source, 'StorefrontLifecycle') || str_contains($source, 'StorefrontQueues'))) {
                $consultThePause[] = $command;
            }
        }

        $this->assertSame(
            [],
            $consultThePause,
            'a scheduled command now consults the market pause, which is a change this census records: re-read M2-V7 and M-504 with it',
        );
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
