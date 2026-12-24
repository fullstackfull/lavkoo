<?php

namespace Tests\Feature\Migrations;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Process\Process;
use Tests\Support\BuildsFulfillmentSchema;
use Tests\Support\RefusesNonTestDatabases;
use Tests\TestCase;

/**
 * A backup made by `scripts/deploy/backup.sh` puts the database back to the state it was taken in and to nothing else, with the real client
 * on the engine the run is pointed at (axis-M: "the database can be rolled back").
 *
 * `BackupScriptsTest` holds the scripts to what they refuse and what they leave behind, with stand-ins for the client. What it cannot hold is
 * whether a dump that loads is a database that is back: a dump replaces the tables it holds and is silent about every other, so a table a
 * migration made after the backup outlives a plain import, with its rows and without its line in `migrations`. So this file takes a filled
 * database, backs it up, does to it what a release and a day of orders do, follows the backup's OWN `RESTORE.txt` line by line, and compares
 * everything the server can say about the database: each table as it was created -- columns, keys, engine, next id -- and each row.
 *
 * **It has a database of its own beside the run's**, named after it, because the restore replaces a whole database and the classes this one
 * shares a runner with build their own tables in the run's. The name has to say it is a test database, and that is checked before anything
 * is dropped.
 *
 * SQLite has no dump to restore, so the class is skipped there and only there: on a server without `mysqldump` it FAILS, because a job that
 * lost its client would otherwise report a rehearsal that never ran.
 */
class ABackupPutsTheDatabaseBackTest extends TestCase
{
    use BuildsFulfillmentSchema;
    use RefusesNonTestDatabases;

    private const CONNECTION = 'backup_rehearsal';

    /** What the database had been given before the backup, through the migrator, so that `migrations` holds their lines. */
    private const BEFORE_THE_BACKUP = [
        '2026_11_05_100000_create_provider_fulfillment_tables',
        '2026_11_05_100100_add_fulfillment_provider_to_products_table',
    ];

    /** What a release adds after it: two tables of its own -- one of them tied to `admins` by a foreign key -- and two columns of `orders`. */
    private const AFTER_THE_BACKUP = [
        '2026_11_27_100000_create_platform_admin_grants_table',
        '2026_12_20_100200_add_shipping_decision_to_orders_table',
        '2027_02_20_100100_create_platform_stock_reviews_table',
    ];

    private string $runsConnection = '';

    private string $work = '';

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() === 'sqlite') {
            $this->markTestSkipped('SQLite has no dump and no client to restore one with; the MySQL 8 and MariaDB migration jobs run this class.');
        }

        foreach (['mysql', 'mysqldump', 'bash'] as $program) {
            $found = (new Process(['bash', '-c', 'command -v ' . $program]))->run();
            $this->assertSame(0, $found, "'{$program}' is not on this machine, so no backup can be rehearsed on it");
        }

        $this->work = sys_get_temp_dir() . '/backup-rehearsal-' . bin2hex(random_bytes(4));
        $this->startFromADatabaseOfItsOwn();
        $this->putAnApplicationBesideIt();
        $this->fillTheDatabase();
    }

    protected function tearDown(): void
    {
        if ($this->runsConnection !== '') {
            $this->refuseUnlessDisposableTestDatabase();
            $database = DB::connection()->getDatabaseName();
            DB::purge(self::CONNECTION);
            DB::setDefaultConnection($this->runsConnection);
            DB::statement("DROP DATABASE IF EXISTS `{$database}`");
        }
        if ($this->work !== '') {
            (new Process(['rm', '-rf', $this->work]))->run();
        }

        parent::tearDown();
    }

    public function test_following_the_backups_own_instructions_gives_back_the_database_it_was_taken_from_and_nothing_else(): void
    {
        $atTheBackup = $this->stateOfTheDatabase();
        $backup = $this->backUp();

        $this->aReleaseAndADayOfOrders();
        $justBefore = $this->stateOfTheDatabase();
        $this->assertNotSame([], $this->differences($atTheBackup, $justBefore));

        [$keepWhatIsThere, $putItBack] = $this->commandsOf($backup . '/RESTORE.txt');

        // The backup's directory is named by the second, and the instructions put a second one beside it.
        while (gmdate('Ymd-His') === basename($backup)) {
            usleep(100_000);
        }
        $this->assertSuccessful($this->shell($keepWhatIsThere));

        $asked = $this->shell($putItBack);

        $this->assertSame(1, $asked->getExitCode(), $asked->getOutput() . $asked->getErrorOutput());
        foreach ([
            'table +platform_admin_grants  \(1 rows\)', 'table +platform_stock_reviews  \(1 rows\)', 'view +orders_since', 'procedure +nothing_much',
        ] as $line) {
            $this->assertMatchesRegularExpression('/^  ' . $line . '$/m', $asked->getOutput(), 'what would be dropped is listed before it is');
        }
        $this->assertStringNotContainsString('provider_fulfillments', $asked->getOutput(), 'a table the backup holds is not one it drops');
        $this->assertSame([], $this->differences($justBefore, $this->stateOfTheDatabase()), 'a restore that stops to ask has changed nothing');

        $restored = $this->shell($putItBack . ' --drop-created-since');

        $this->assertSuccessful($restored);
        $this->assertStringContainsString("is in the state of the backup.", $restored->getOutput());
        $this->assertSame([], $this->differences($atTheBackup, $this->stateOfTheDatabase()));

        // The release can go forward again, which a table left standing without its line in `migrations` would not let it do.
        $this->migrate(self::AFTER_THE_BACKUP);
        $this->assertSame(0, DB::table('platform_stock_reviews')->count());

        // And the copy taken a moment before the restore undoes the restore.
        $kept = collect(glob($this->work . '/backups/*', GLOB_ONLYDIR) ?: [])
            ->reject(static fn (string $directory): bool => $directory === $backup);
        $this->assertCount(1, $kept);
        $this->assertSuccessful($this->shell(str_replace($backup, $kept->first(), $putItBack)));
        $this->assertSame([], $this->differences($justBefore, $this->stateOfTheDatabase()));
    }

    /**
     * The comparison above is worth what it notices, so each kind of thing a restore could get wrong is put into a restored database, and each
     * of them has to be named by its table.
     */
    public function test_the_comparison_notices_one_changed_row_one_dropped_column_and_one_table_too_many(): void
    {
        $atTheBackup = $this->stateOfTheDatabase();
        [, $putItBack] = $this->commandsOf($this->backUp() . '/RESTORE.txt');
        $this->assertSuccessful($this->shell($putItBack));
        $this->assertSame([], $this->differences($atTheBackup, $this->stateOfTheDatabase()));

        DB::table('orders')->where('id', 100002)->update(['order_note' => 'x']);
        Schema::table('products', static fn ($table) => $table->dropColumn('barcode'));
        Schema::create('left_behind', static fn ($table) => $table->id());
        Schema::table('carts', static fn ($table) => $table->index('product_id'));
        DB::table('migrations')->where('migration', self::BEFORE_THE_BACKUP[1])->delete();
        Schema::drop('reviews');

        $noticed = $this->differences($atTheBackup, $this->stateOfTheDatabase());

        ksort($noticed);
        $this->assertSame(['carts', 'left_behind', 'migrations', 'orders', 'products', 'reviews'], array_keys($noticed));
        $this->assertSame('its rows: 2 expected, 2 found', $noticed['orders']);
        $this->assertStringContainsString('`barcode`', $noticed['products']);
        $this->assertSame('one too many', $noticed['left_behind']);
        $this->assertSame('missing', $noticed['reviews']);
    }

    public function test_the_restore_test_rehearses_the_restore_and_leaves_the_live_database_and_the_server_as_they_were(): void
    {
        $backup = $this->backUp();
        $this->aReleaseAndADayOfOrders();
        $live = $this->stateOfTheDatabase();

        $verified = $this->restoreTest($backup);

        $this->assertSuccessful($verified);
        $this->assertStringContainsString('The backup restores, and its row counts match.', $verified->getOutput());
        $this->assertStringContainsString('table      platform_stock_reviews', $verified->getOutput(), 'it was there to be dropped');
        $this->assertStringContainsString('holds 2 table(s) created since this backup', $verified->getOutput());
        $this->assertSame([], $this->differences($live, $this->stateOfTheDatabase()), 'the live database is only read');
        $this->assertSame([], $this->scratchDatabases($verified), 'the scratch database is gone');
    }

    /** The checksums are made anew, so that what is refused here is the state the restore ended in and not a damaged file. */
    public function test_the_restore_test_does_not_pass_a_dump_that_ends_in_another_state(): void
    {
        $backup = $this->backUp();

        foreach ([
            // What the database holds, judged first: a table that is gone, one too many, and a migration without its line.
            'DROP TABLE order_details; CREATE TABLE one_too_many (id INT); DELETE FROM migrations WHERE batch > 1;' => [
                "< table\torder_details", "> table\tone_too_many", "< migration\t" . self::BEFORE_THE_BACKUP[1],
            ],
            // And then its rows.
            'DELETE FROM orders WHERE id = 100001;' => ['DIFFERS orders '],
        ] as $statements => $named) {
            $damaged = $this->work . '/damaged-' . bin2hex(random_bytes(4));
            $this->assertSuccessful($this->shell(sprintf(
                'cp -r %1$s %2$s && cd %2$s && gunzip -c db.sql.gz > whole.sql && { sed \'$d\' whole.sql; echo %3$s; tail -n 1 whole.sql; }'
                . ' | gzip > db.sql.gz && rm whole.sql && sha256sum db.sql.gz > SHA256SUMS',
                escapeshellarg($backup),
                escapeshellarg($damaged),
                escapeshellarg($statements),
            )));

            $verified = $this->restoreTest($damaged);

            $this->assertSame(1, $verified->getExitCode(), $statements . "\n" . $verified->getOutput());
            foreach ($named as $difference) {
                $this->assertStringContainsString($difference, $verified->getOutput() . $verified->getErrorOutput());
            }
            $this->assertStringContainsString('did not restore to the state it was taken in', $verified->getErrorOutput());
            $this->assertSame([], $this->scratchDatabases($verified), 'the scratch database is gone after a refusal too');
        }
    }

    private function startFromADatabaseOfItsOwn(): void
    {
        $runs = DB::getDefaultConnection();
        $database = DB::connection()->getDatabaseName() . '_restore';
        config(['database.connections.' . self::CONNECTION => ['database' => $database] + config("database.connections.{$runs}")]);

        DB::setDefaultConnection(self::CONNECTION);
        $this->runsConnection = $runs;
        $this->refuseUnlessDisposableTestDatabase();

        DB::connection($runs)->statement("DROP DATABASE IF EXISTS `{$database}`");
        DB::connection($runs)->statement("CREATE DATABASE `{$database}` CHARACTER SET utf8mb4");
    }

    /** What the scripts need of an application: that it looks like one, and the `.env` that says where its database is. */
    private function putAnApplicationBesideIt(): void
    {
        mkdir($this->work . '/site/app', 0755, true);
        file_put_contents($this->work . '/site/app/artisan', "<?php\n");

        $connection = config('database.connections.' . self::CONNECTION);
        $lines = ['DB_CONNECTION=mysql'];
        foreach ([
            'DB_HOST' => 'host', 'DB_PORT' => 'port', 'DB_SOCKET' => 'unix_socket',
            'DB_DATABASE' => 'database', 'DB_USERNAME' => 'username', 'DB_PASSWORD' => 'password',
        ] as $name => $key) {
            $lines[] = $name . '="' . addcslashes((string) ($connection[$key] ?? ''), '"\\') . '"';
        }
        file_put_contents($this->work . '/site/app/.env', implode("\n", $lines) . "\n");
    }

    private function fillTheDatabase(): void
    {
        $this->buildCoreSchema();
        $this->migrate(self::BEFORE_THE_BACKUP);

        // One of each kind of value a dump has to carry over unchanged.
        Schema::create('kept_exactly', static function ($table): void {
            $table->id();
            $table->unsignedBigInteger('admin_id')->nullable();
            $table->foreign('admin_id')->references('id')->on('admins')->nullOnDelete();
            $table->string('word', 60)->nullable()->unique();
            $table->longText('text')->nullable();
            $table->decimal('dinars', 14, 3)->default(0);
            $table->double('ratio')->nullable();
            $table->json('facts')->nullable();
            $table->binary('bytes')->nullable();
            $table->timestamp('seen_at')->nullable();
            $table->date('due')->nullable();
        });

        DB::table('business_settings')->insert([
            ['type' => 'company_name', 'value' => 'صيدلية الاختبار'],
            ['type' => 'empty_on_purpose', 'value' => null],
        ]);
        DB::table('products')->insert([
            [
                'id' => 11, 'name' => 'كريم مرطّب 50 مل', 'slug' => 'cream', 'barcode' => '6281000000011', 'unit_price' => '45.50',
                'details' => "سطر أول\nline two \\ 'quoted' \"twice\"",
            ],
            ['id' => 12, 'name' => 'Serum 🧴', 'slug' => 'serum', 'barcode' => null, 'unit_price' => '3.125', 'details' => ''],
        ]);
        DB::table('orders')->insert([
            ['id' => 100001, 'customer_id' => 7, 'order_amount' => '45.50', 'order_note' => 'الباب الخلفي', 'order_status' => 'delivered'],
            ['id' => 100002, 'customer_id' => 8, 'order_amount' => '3.125', 'order_note' => null, 'order_status' => 'pending'],
        ]);
        DB::table('order_details')->insert([
            ['order_id' => 100001, 'product_id' => 11, 'price' => '45.50'],
            ['order_id' => 100002, 'product_id' => 12, 'price' => '3.125'],
        ]);
        DB::table('reviews')->insert([
            ['id' => 1, 'product_id' => 11, 'customer_id' => 7],
            ['id' => 2, 'product_id' => 12, 'customer_id' => 8],
        ]);
        DB::table('kept_exactly')->insert([
            [
                'admin_id' => 1, 'word' => 'نعم', 'text' => str_repeat('طويل ', 5000), 'dinars' => '12.345', 'ratio' => 0.1,
                'facts' => '{"b": 1, "a": [true, null]}', 'bytes' => "\x00\xff'\"\\\n\x1a", 'seen_at' => '2026-12-22 23:59:59', 'due' => '2028-02-29',
            ],
            [
                'admin_id' => null, 'word' => null, 'text' => '', 'dinars' => '-0.001', 'ratio' => null,
                'facts' => null, 'bytes' => null, 'seen_at' => null, 'due' => null,
            ],
        ]);

        DB::unprepared('CREATE VIEW paid_orders AS SELECT id, order_amount FROM orders WHERE order_status = \'delivered\'');
        DB::unprepared('CREATE TRIGGER orders_note BEFORE INSERT ON orders FOR EACH ROW SET NEW.order_note = COALESCE(NEW.order_note, \'none\')');
    }

    /** Everything a restore has to undo: rows changed, added and deleted, a column and a trigger gone, and new tables, columns and routines. */
    private function aReleaseAndADayOfOrders(): void
    {
        $this->migrate(self::AFTER_THE_BACKUP);

        DB::table('orders')->insert(['id' => 100003, 'customer_id' => 7, 'order_amount' => '9.00', 'shipping_kind' => 'local']);
        DB::table('order_details')->insert(['order_id' => 100003, 'product_id' => 11, 'price' => '9.00']);
        DB::table('orders')->where('id', 100002)->update(['order_status' => 'canceled']);
        DB::table('reviews')->where('id', 2)->delete();
        DB::table('admins')->insert(['id' => 4]);
        DB::table('platform_admin_grants')->insert(['admin_id' => 4, 'admin_fingerprint' => str_repeat('a', 64)]);
        DB::table('platform_stock_reviews')->insert([
            'product_id' => 12, 'seller_id' => 1, 'storefront_country' => 'SA', 'requested_by' => 4, 'requested_at' => now(),
        ]);

        Schema::table('products', static fn ($table) => $table->dropColumn('barcode'));
        DB::unprepared('DROP TRIGGER orders_note');
        DB::unprepared('CREATE VIEW orders_since AS SELECT id FROM orders WHERE id > 100002');
        DB::unprepared('CREATE PROCEDURE nothing_much() SELECT 1');
    }

    /** @param list<string> $migrations */
    private function migrate(array $migrations): void
    {
        foreach ($migrations as $migration) {
            $this->artisan('migrate', ['--path' => "database/migrations/{$migration}.php", '--force' => true])->assertSuccessful();
        }
    }

    private function backUp(): string
    {
        $made = $this->shell(sprintf(
            'bash %s --app=%s --to=%s --db-only',
            escapeshellarg(base_path('scripts/deploy/backup.sh')),
            escapeshellarg($this->work . '/site/app'),
            escapeshellarg($this->work . '/backups'),
        ));
        $this->assertSuccessful($made);
        $directories = glob($this->work . '/backups/*', GLOB_ONLYDIR) ?: [];
        $this->assertCount(1, $directories);

        return $directories[0];
    }

    /** @return list<string> the commands of the database half of a RESTORE.txt, as they are written there */
    private function commandsOf(string $instructions): array
    {
        $database = strstr((string) file_get_contents($instructions), "\nFILES (", true);
        preg_match_all('/^\s+(bash ".*)$/m', (string) $database, $found);
        $this->assertCount(2, $found[1], 'one line that keeps the database as it is, and one that puts the backup back');

        return $found[1];
    }

    private function restoreTest(string $backup): Process
    {
        // The dump is a few kilobytes, and the machine a test runs on may hold the server's data directory on a disk nobody can read.
        return $this->shell(sprintf(
            'bash %s --backup=%s --app=%s --restore-test --force-low-disk',
            escapeshellarg($backup . '/tools/verify-backup.sh'),
            escapeshellarg($backup),
            escapeshellarg($this->work . '/site/app'),
        ));
    }

    /** @return list<string> the scratch database this run of the restore test named, if the server still has it */
    private function scratchDatabases(Process $verified): array
    {
        $found = preg_match('/into the scratch database (pharmacy_restore_test_[0-9a-f]{8})/', $verified->getOutput(), $named);
        $this->assertSame(1, $found, $verified->getOutput() . $verified->getErrorOutput());

        return DB::table('information_schema.schemata')->where('schema_name', $named[1])->pluck('schema_name')->all();
    }

    private function shell(string $line): Process
    {
        $process = Process::fromShellCommandline($line);
        $process->setTimeout(120)->run();

        return $process;
    }

    private function assertSuccessful(Process $process): void
    {
        $this->assertSame(0, $process->getExitCode(), $process->getCommandLine() . "\n" . $process->getOutput() . $process->getErrorOutput());
    }

    /**
     * Every object of this database by name: the statement that creates it, as the server writes it, and every row of a table, in an order
     * that is not the server's.
     *
     * @return array<string, list<string>>
     */
    private function stateOfTheDatabase(): array
    {
        $state = [];

        foreach (DB::select('SHOW FULL TABLES') as $object) {
            [$name, $kind] = array_values((array) $object);
            $created = array_values((array) DB::selectOne(($kind === 'VIEW' ? 'SHOW CREATE VIEW ' : 'SHOW CREATE TABLE ') . "`{$name}`"))[1];
            // MySQL 8 remembers whether a column's character set was typed or inherited, and prints it only when it was typed, which every one
            // is in a dump. The collation is printed either way and names the character set, so nothing is lost by reading that alone.
            $created = preg_replace('/ CHARACTER SET (\w+) COLLATE \1_/', ' COLLATE $1_', $created);
            $rows = $kind === 'VIEW' ? [] : DB::select("SELECT * FROM `{$name}`");
            $rows = array_map(static fn (object $row): string => serialize((array) $row), $rows);
            sort($rows);
            $state[$name] = [$created, ...$rows];
        }

        foreach (DB::select('SHOW TRIGGERS') as $trigger) {
            $state['trigger ' . $trigger->Trigger] = [$trigger->Table, $trigger->Timing, $trigger->Event, $trigger->Statement];
        }
        $routines = 'SELECT routine_name AS name, routine_definition AS body FROM information_schema.routines WHERE routine_schema = DATABASE()';
        foreach (DB::select($routines) as $routine) {
            $state['routine ' . $routine->name] = [$routine->body];
        }

        ksort($state);

        return $state;
    }

    /**
     * @param array<string, list<string>> $expected
     * @param array<string, list<string>> $actual
     * @return array<string, string> by the name of each object that is not the same in the two, in what way it is not
     */
    private function differences(array $expected, array $actual): array
    {
        $differences = [];

        foreach (array_keys($expected + $actual) as $name) {
            if (!isset($expected[$name]) || !isset($actual[$name])) {
                $differences[$name] = isset($actual[$name]) ? 'one too many' : 'missing';
            } elseif ($expected[$name] !== $actual[$name]) {
                $differences[$name] = $expected[$name][0] === $actual[$name][0]
                    ? 'its rows: ' . count($expected[$name]) - 1 . ' expected, ' . count($actual[$name]) - 1 . ' found'
                    : "expected:\n{$expected[$name][0]}\nfound:\n{$actual[$name][0]}";
            }
        }

        return $differences;
    }
}
