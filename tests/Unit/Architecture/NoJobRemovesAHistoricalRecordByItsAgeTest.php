<?php

namespace Tests\Unit\Architecture;

use App\Console\Commands\PlatformAdminAuditPruneCommand;
use App\Console\ScheduleDefinition;
use App\Services\PlatformAdmin\PlatformAdminAuditPruner;
use App\Services\Retention\HistoricalRecords;
use App\Services\Shipping\CrossBorderRouteRate;
use App\Services\Staff\StaffCountryScope;
use FilesystemIterator;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Eloquent\Model;
use PHPUnit\Framework\Attributes\DataProvider;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use Tests\Support\PlatformWriteScanner;
use Tests\TestCase;

/**
 * No job removes a row of the audit trail, of a ledger, of the stock movements or of the orders because it is old (I-861, R-105; the owner's decision 7 of
 * 2026-12-24: a period for each country and each kind of record, and no historical row removed by itself).
 *
 * The code is read, all of it, for whatever REMOVES a row of one of those tables ({@see HistoricalRecords::tables()}), through the table, through its model or
 * through its repository. There are a dozen such places and each is written down here with what it removes: a stage of an order taken back, a line of an order that
 * was edited out, a seller's own request that nobody has decided. One of them asks how old a row is, and it is the command an operator runs by hand on the
 * platform's trail, which refuses while a country keeps that trail without end (`AuditPruneCommandTest`). Nothing on the clock leads to it.
 *
 * Reading text is not watching behaviour, so a new place that removes such a row fails this test until somebody writes down why, and a name the reader cannot
 * read counts as such a place.
 */
class NoJobRemovesAHistoricalRecordByItsAgeTest extends TestCase
{
    /** Everything the application runs. The migrations are left out: they are read by the guards of their own. */
    private const ROOTS = ['app', 'Modules', 'routes', 'config', 'bootstrap', 'resources'];

    /** The one place a historical row leaves because it is old. */
    private const BY_ITS_AGE = 'app/Services/PlatformAdmin/PlatformAdminAuditPruner.php';

    /** @var array<string, string> every other place that removes one, and what it removes */
    private const FOR_ANOTHER_REASON = [
        'app/Http/Controllers/RestAPI/v2/seller/SellerController.php' => 'a seller\'s own withdrawal request that nobody has decided, closed by the seller',
        'app/Http/Controllers/RestAPI/v3/seller/SellerController.php' => 'the same, from the seller app',
        'app/Http/Controllers/Vendor/WithdrawController.php' => 'the same, from the seller panel',
        'app/Repositories/DeliveryManTransactionRepository.php' => 'the rows its caller names, and it has no caller',
        'app/Repositories/OrderDetailRepository.php' => 'the rows its caller names, and it has no caller',
        'app/Repositories/OrderExpectedDeliveryHistoryRepository.php' => 'the rows its caller names, and it has no caller',
        'app/Repositories/OrderRepository.php' => 'the rows its caller names, and it has no caller',
        'app/Repositories/OrderStatusHistoryRepository.php' => 'the rows its caller names, and it has no caller',
        'app/Repositories/OrderTransactionRepository.php' => 'the rows its caller names, and it has no caller',
        'app/Repositories/RefundRequestRepository.php' => 'the rows its caller names, and it has no caller',
        'app/Repositories/RefundStatusRepository.php' => 'the rows its caller names, and it has no caller',
        'app/Repositories/RefundTransactionRepository.php' => 'the rows its caller names, and it has no caller',
        'app/Repositories/WithdrawRequestRepository.php' => 'the request the seller panel closes',
        'app/Traits/OrderEditManager.php' => 'the lines an order edit took out, and the order\'s own tax before it is written again',
        'app/Utils/OrderManager.php' => 'the later stages of an order that went back to an earlier one, and a stage told twice',
    ];

    /** @var array<string, list<string>> the places that remove rows of a table they name at run time, which this reader cannot read, and the tables they can name */
    private const OF_A_TABLE_NAMED_AT_RUN_TIME = [
        'app/Console/Commands/AnalyticsRollup.php' => ['analytics_events', 'analytics_sessions', 'analytics_daily', 'analytics_visitors'],
        // Whatever an administrator ticks of the tables the screen offers, and it offers none of these: EachCountryKeepsItsRecordsForItsOwnPeriodTest empties what it is given.
        'app/Http/Controllers/Admin/Settings/DatabaseSettingController.php' => [],
        'app/Services/Catalog/ProductCodeIndex.php' => ['products'],
        // The account of one customer, closed at their word: what goes is said table by table in RecordsOfACustomer, where the books of a sale stay. The lines of an
        // order are named there to be handed out, and go only with an order, which never goes.
        'app/Services/Privacy/ForgetsACustomer.php' => [
            'shipping_addresses', 'carts', 'cart_shippings', 'wishlists', 'product_compares', 'restock_product_customers', 'shop_followers', 'profile_followers', 'recent_searches', 'notification_seens',
            'abandoned_cart_reminders', 'customer_messages', 'customer_registration_claims', 'chattings', 'support_tickets', 'support_ticket_convs', 'subscriptions',
            'phone_or_email_verifications', 'password_resets', 'contacts',
        ],
        'app/Services/Shipping/CrossBorderRouteRateBook.php' => [CrossBorderRouteRate::TABLE],
        'app/Services/Staff/StaffCountryAssignments.php' => [StaffCountryScope::TABLE],
        // Undo in Theme Studio takes back the sections and blocks a draft did not hold before.
        'app/Services/Theme/Studio/ThemeDraftHistory.php' => ['theme_sections', 'theme_blocks'],
    ];

    /** A way of asking when a row was written, or of reckoning a moment to compare it with. */
    private const ASKS_WHEN = '/created_at|updated_at|_at\b|\bnow\(|Carbon|cutoff|->sub(?:Day|Week|Month|Year|Hour)s?\(|strtotime/i';

    /** @var array<string, string>|null every file of the roots, its code without comments, by path */
    private static ?array $code = null;

    public function test_every_place_that_removes_a_historical_row_is_written_down_with_what_it_removes(): void
    {
        $removes = [];
        $cannotBeRead = [];
        foreach (self::code() as $path => $code) {
            $removed = $this->reader()->rowsRemovedIn($code);
            if (array_intersect($removed, $this->everyNameOfAHistoricalRecord()) !== []) {
                $removes[] = $path;
            }
            if (in_array(PlatformWriteScanner::UNKNOWN_TABLE, $removed, true)) {
                $cannotBeRead[] = $path;
            }
        }
        $written = [self::BY_ITS_AGE, ...array_keys(self::FOR_ANOTHER_REASON)];
        sort($removes);
        sort($written);
        sort($cannotBeRead);

        $this->assertSame($written, $removes, 'a place that removes a row of a record that is kept for a period is written down here with what it removes, or it is not there');
        $this->assertSame(array_keys(self::OF_A_TABLE_NAMED_AT_RUN_TIME), $cannotBeRead, 'and so is one that removes rows of a table it names at run time, with the tables it can name');
        foreach (self::OF_A_TABLE_NAMED_AT_RUN_TIME as $path => $tables) {
            $this->assertSame([], array_values(array_intersect($tables, HistoricalRecords::tables())), "{$path} can name a historical table");
        }
    }

    public function test_only_the_command_an_operator_runs_asks_how_old_a_historical_row_is(): void
    {
        foreach (array_keys(self::FOR_ANOTHER_REASON) as $path) {
            $removals = $this->statementsThatRemove(self::code()[$path]);

            $this->assertNotSame([], $removals, "{$path} removes nothing any more, so it leaves the list");
            foreach ($removals as $statement) {
                $this->assertDoesNotMatchRegularExpression(self::ASKS_WHEN, $statement, "{$path} removes rows of a historical record by their age");
            }
        }

        $whoAsksThePruner = array_keys(array_filter(self::code(), static fn (string $code): bool => str_contains($code, 'PlatformAdminAuditPruner')));
        $this->assertEqualsCanonicalizing([self::BY_ITS_AGE, 'app/Console/Commands/PlatformAdminAuditPruneCommand.php'], $whoAsksThePruner);
        $this->assertStringContainsString('subDays', self::code()[self::BY_ITS_AGE], 'the reader is looking at the file that removes by age');
        $this->assertTrue(class_exists(PlatformAdminAuditPruner::class));
    }

    /** With every switch that puts an entry on the clock on, so that one shipping off is read as well. */
    public function test_nothing_on_the_clock_runs_that_command(): void
    {
        config([
            'operational_costs.enabled' => true, 'gcc.platform_admin.push.enabled' => true, 'gcc.payments.bnpl.mode' => 'prepared', 'gcc.invoice.series.enabled' => true,
        ]);
        $schedule = new Schedule();
        ScheduleDefinition::define($schedule);
        $commands = array_map(static fn ($event): string => (string) $event->command, $schedule->events());

        $this->assertGreaterThan(40, count($commands));
        $this->assertSame([], array_values(array_filter($commands, static fn (string $command): bool => str_contains($command, 'audit:prune'))));
        $this->assertNotSame([], array_filter($commands, static fn (string $command): bool => str_contains($command, 'fulfillment:prune')), 'the reader reads the commands of the clock');
        $this->assertStringContainsString('Never scheduled', app(PlatformAdminAuditPruneCommand::class)->getDescription());
    }

    /** @return array<string, array{0: string, 1: list<string>}> a piece of code, and the historical records it removes rows of */
    public static function piecesOfCode(): array
    {
        return [
            'through the table' => ['DB::table(\'orders\')->where(\'created_at\', \'<\', $old)->delete();', ['orders']],
            'through a query kept until later' => ['$old = DB::table(\'stock_movements\')->where(\'id\', 1); $old->delete();', ['stock_movements']],
            'through the model' => ['Order::query()->where(\'id\', 1)->delete();', ['model Order']],
            'through a model fetched before' => ['$order = Order::find(1); $order->forceDelete();', ['model Order']],
            'through a relation of it' => ['$order = Order::find(1); $order->details()->delete();', ['model Order']],
            'through its repository' => ['function handle(OrderRepositoryInterface $orders) { $orders->delete(params: [\'id\' => 1]); }', ['model OrderRepositoryInterface']],
            'through a statement of SQL' => ['DB::statement(\'delete from audit_logs where id < 5\');', ['audit_logs']],
            'all of it at once' => ['DB::table(\'wallet_transactions\')->truncate();', ['wallet_transactions']],
            'a table named at run time' => ['DB::table($table)->delete();', [PlatformWriteScanner::UNKNOWN_TABLE]],
            'a row that is changed and stays' => ['DB::table(\'orders\')->where(\'id\', 1)->update([\'order_status\' => \'x\']); DB::statement(\'update orders set note = null\');', []],
            'a model that is changed and stays' => ['$order = Order::find(1); $order->order_status = \'x\'; $order->save(); $order->details()->update([]);', []],
            'a row that is only read' => ['$order = Order::find(1); return [$order->id => $order->order_status];', []],
        ];
    }

    /** The reader that finds them, proved on code that removes and on code that changes a row and leaves it there. */
    #[DataProvider('piecesOfCode')]
    public function test_the_reader_tells_a_row_that_is_removed_from_one_that_is_changed(string $code, array $removed): void
    {
        $this->assertSame($removed, $this->reader()->rowsRemovedIn($code));
    }

    private function reader(): PlatformWriteScanner
    {
        return new PlatformWriteScanner([...array_keys($this->modelsOfHistoricalRecords()), ...$this->repositoriesOfHistoricalRecords()]);
    }

    /** @return list<string> as the reader names them: the tables, and the models and the repositories that stand for one */
    private function everyNameOfAHistoricalRecord(): array
    {
        $classes = [...array_keys($this->modelsOfHistoricalRecords()), ...$this->repositoriesOfHistoricalRecords()];

        return [...HistoricalRecords::tables(), ...array_map(static fn (string $class): string => 'model ' . $class, $classes)];
    }

    /** @return array<string, string> the table of each model whose rows are historical records, by the name of the model */
    private function modelsOfHistoricalRecords(): array
    {
        static $models = null;
        if ($models !== null) {
            return $models;
        }

        $files = [...glob(base_path('app/Models/*.php')), ...glob(base_path('Modules/*/app/Models/*.php'))];
        $tables = [];
        foreach ($files as $file) {
            $class = str_replace('/', '\\', ucfirst(substr($file, strlen(base_path()) + 1, -4)));
            if (is_subclass_of($class, Model::class) && !(new ReflectionClass($class))->isAbstract()) {
                $tables[class_basename($class)] = (new $class())->getTable();
            }
        }

        return $models = array_intersect($tables, HistoricalRecords::tables());
    }

    /** @return list<string> */
    private function repositoriesOfHistoricalRecords(): array
    {
        $names = array_map(static fn (string $model): string => $model . 'RepositoryInterface', array_keys($this->modelsOfHistoricalRecords()));

        return array_values(array_filter($names, static fn (string $name): bool => interface_exists('App\\Contracts\\Repositories\\' . $name)));
    }

    /** @return list<string> */
    private function statementsThatRemove(string $code): array
    {
        return array_values(preg_grep('/->\s*(?:delete|forceDelete|truncate|destroy)\s*\(/', explode(';', $code)));
    }

    /** @return array<string, string> */
    private static function code(): array
    {
        if (self::$code !== null) {
            return self::$code;
        }

        self::$code = [];
        foreach (self::ROOTS as $root) {
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path($root), FilesystemIterator::SKIP_DOTS)) as $file) {
                if ($file->getExtension() === 'php') {
                    self::$code[substr($file->getPathname(), strlen(base_path()) + 1)] = PlatformWriteScanner::codeOf((string) file_get_contents($file->getPathname()));
                }
            }
        }

        return self::$code;
    }
}
