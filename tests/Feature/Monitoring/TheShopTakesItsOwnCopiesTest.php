<?php

namespace Tests\Feature\Monitoring;

use App\Console\ScheduleDefinition;
use App\Services\Backup\BackupPlan;
use App\Services\Backup\SealedFile;
use App\Services\Backup\ShopBackup;
use App\Services\Monitoring\Checks\BackupCheck;
use App\Services\Monitoring\MonitoringPermissionService;
use App\Services\Monitoring\Support\Clock;
use App\Services\Monitoring\Support\MonitoringSettings;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\Support\RefusesNonTestDatabases;
use Tests\TestCase;

/** The shop copies its own database once the owner names a folder: locked, kept for the days that were chosen, sent outside where that is wanted, and put back only into an empty database. */
class TheShopTakesItsOwnCopiesTest extends TestCase
{
    use RefusesNonTestDatabases;

    private const TABLES = ['monitoring_settings', 'monitoring_backups', 'monitoring_events', 'audit_logs', 'things_of_the_shop', 'business_settings', 'orders', 'jobs'];

    private const SECRET = 'a-telephone-number-nobody-else-may-read';

    private string $work;

    private string $copies;

    protected function setUp(): void
    {
        parent::setUp();
        $this->refuseUnlessDisposableTestDatabase();

        array_map(Schema::dropIfExists(...), self::TABLES);
        Schema::create('monitoring_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->string('type')->default('string');
            $table->timestamps();
        });
        Schema::create('monitoring_backups', function (Blueprint $table): void {
            $table->id();
            $table->string('kind');
            $table->string('status');
            $table->string('destination')->nullable();
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->unsignedInteger('duration_seconds')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamp('restore_tested_at')->nullable();
            $table->string('restore_test_result')->nullable();
            $table->timestamps();
        });
        Schema::create('business_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('type');
            $table->longText('value')->nullable();
            $table->timestamps();
        });
        Schema::create('things_of_the_shop', function (Blueprint $table): void {
            $table->id();
            $table->string('thing');
        });
        Schema::create('orders', function (Blueprint $table): void {
            $table->id();
            $table->text('note')->nullable();
        });
        Schema::create('jobs', function (Blueprint $table): void {
            $table->id();
            $table->longText('payload');
        });
        DB::table('orders')->insert([['note' => null], ['note' => "a (small) one),('it\\'s \\ here;\n(second line)"], ['note' => 'last']]);
        DB::table('things_of_the_shop')->insert([['thing' => self::SECRET], ['thing' => 'قميص أزرق']]);

        $this->work = sys_get_temp_dir() . '/own-copies-' . bin2hex(random_bytes(4));
        $this->copies = $this->work . '/copies';
        File::makeDirectory($this->copies, recursive: true);
        File::makeDirectory($this->work . '/shop/storage/app/public/product', recursive: true);
        file_put_contents($this->work . '/shop/storage/app/public/product/shirt.webp', 'a picture');
        $this->putAShopBesideIt();

        config([
            'monitoring.connection' => null,
            'monitoring.backup' => ['directory' => $this->copies, 'keep_days' => 7, 'hour' => 3, 'outside' => false, 'outside_disk' => 'backup_outside', 'key' => 'base64:' . base64_encode(str_repeat('k', 32))],
        ]);
        app(MonitoringSettings::class)->forget();
    }

    protected function tearDown(): void
    {
        array_map(Schema::dropIfExists(...), self::TABLES);
        (new Process(['rm', '-rf', $this->work]))->run();
        parent::tearDown();
    }

    public function test_without_a_folder_nothing_is_copied_and_the_clock_is_not_told_of_a_failure(): void
    {
        config(['monitoring.backup.directory' => null]);

        $this->artisan('shop:backup --due')->expectsOutputToContain('BACKUP_DIRECTORY')->assertSuccessful();
        $this->assertSame(0, DB::table('monitoring_backups')->count());
        $this->assertSame('not_configured', app(BackupCheck::class)->run()->status);
    }

    public function test_the_clock_knows_the_copy_only_while_a_folder_is_named(): void
    {
        $tasks = function (): array {
            ScheduleDefinition::define($schedule = new Schedule());

            return array_values(array_filter(array_map(static fn ($task): string => $task->expression . strstr((string) $task->command, 'shop:'), $schedule->events()), static fn (string $task): bool => str_contains($task, 'shop:')));
        };

        $this->assertSame(['20 * * * *shop:backup --due'], $tasks());

        config(['monitoring.backup.directory' => null]);
        app(MonitoringSettings::class)->forget();
        $this->assertSame([], $tasks());
    }

    #[DataProvider('unfitFolders')]
    public function test_a_folder_a_browser_could_reach_is_refused(string $folder, string $why): void
    {
        $folder = strtr($folder, ['{shop}' => base_path(), '{work}' => $this->work]);
        str_starts_with($folder, $this->work) && !str_ends_with($folder, 'nowhere') && File::ensureDirectoryExists($folder);

        $this->assertSame($why, app(BackupPlan::class)->save(values: ['directory' => $folder]));
        $this->assertSame(0, DB::table('monitoring_settings')->count());
    }

    public static function unfitFolders(): array
    {
        return [
            'in the shop' => ['{shop}/storage', 'the_folder_for_the_copies_lies_where_a_browser_could_reach_it'],
            'in the shop by a detour' => ['{shop}/../' . basename(dirname(__DIR__, 3)) . '/public', 'the_folder_for_the_copies_lies_where_a_browser_could_reach_it'],
            'beside the shop, in what is served' => ['{work}/public_html/copies', 'the_folder_for_the_copies_lies_where_a_browser_could_reach_it'],
            'where some servers keep the site itself' => ['{work}/web', 'the_folder_for_the_copies_lies_where_a_browser_could_reach_it'],
            'beside the site of a hosting panel, in what it serves' => ['{work}/www/vhosts/shop.example/httpdocs/copies', 'the_folder_for_the_copies_lies_where_a_browser_could_reach_it'],
            'where some servers keep their sites' => ['{work}/www/copies', 'the_folder_for_the_copies_lies_where_a_browser_could_reach_it'],
            'the root of the server' => ['/', 'the_folder_has_to_be_one_of_its_own_and_not_the_root_of_the_server'],
            'no full path' => ['copies', 'the_place_has_to_be_a_full_path_that_begins_with_a_slash'],
            'nowhere' => ['{work}/nowhere', 'the_folder_for_the_copies_does_not_exist'],
        ];
    }

    public function test_the_folder_a_hosting_panel_gives_an_account_beside_its_site_is_taken(): void
    {
        foreach (['/www/vhosts/shop.example/copies', '/web/shop.example/private'] as $folder) {
            File::makeDirectory($this->work . $folder, recursive: true);
            $this->assertNull(app(BackupPlan::class)->refusalOf(directory: $this->work . $folder), $folder);
        }
    }

    public function test_what_the_panel_keeps_wins_over_the_file_and_an_emptied_folder_switches_the_copies_off(): void
    {
        $plan = app(BackupPlan::class);

        $this->assertNull($plan->save(values: ['directory' => $this->copies . '/', 'keep_days' => '30', 'hour' => '5', 'outside' => true]));
        $this->assertSame([$this->copies, 30, 5, true], [$plan->directory(), $plan->keepDays(), $plan->hour(), $plan->goesOutside()]);
        $this->assertSame(['the_access_to_the_outside_storage_is_missing'], $plan->lacks());

        $this->assertNull($plan->save(values: ['directory' => '']));
        $this->assertFalse($plan->isOn());
    }

    public function test_a_plan_without_a_key_takes_nothing_and_stands_in_red(): void
    {
        config(['monitoring.backup.key' => null]);

        $this->artisan('shop:backup --due')->assertFailed();
        $this->assertSame([], File::files($this->copies));
        $this->assertSame('failing', app(BackupCheck::class)->run()->status);
    }

    public function test_a_locked_file_opens_with_its_key_whole_and_with_nothing_else(): void
    {
        $key = random_bytes(32);
        $content = random_bytes(2 * 1048576);
        $path = $this->copies . '/a.sealed';
        SealedFile::write(path: $path, content: str_split($content, 700001), key: $key);
        $read = fn (string $path, string $key): string => implode('', iterator_to_array(SealedFile::read(path: $path, key: $key), false));

        $this->assertSame($content, $read($path, $key));
        $this->assertSame('0600', substr(sprintf('%o', fileperms($path)), -4));

        $bytes = file_get_contents($path);
        foreach ([
            'cut' => substr($bytes, 0, -1), 'cut between two pieces' => substr($bytes, 0, 10 + 24 + 1048576 + 17), 'longer' => $bytes . 'x',
            'changed' => substr_replace($bytes, chr(ord($bytes[5000]) ^ 1), 5000, 1), 'foreign' => 'PK' . $bytes, 'empty' => '',
        ] as $how => $damaged) {
            file_put_contents($path, $damaged);
            $this->assertNotNull($this->refusal(fn () => $read($path, $key)), $how);
        }
        file_put_contents($path, $bytes);
        $this->assertNotNull($this->refusal(fn () => $read($path, random_bytes(32))));
    }

    public function test_a_copy_is_due_once_a_day_and_a_failing_one_is_not_tried_for_ever(): void
    {
        $this->travelTo(now()->setTime(9, 20));
        $row = fn (string $status, string $destination): bool => DB::table('monitoring_backups')->insert(['kind' => 'database', 'status' => $status, 'destination' => $destination, 'started_at' => Clock::stamp()]);
        $isDue = fn (): bool => app(ShopBackup::class)->isDue();

        $this->assertTrue($isDue());
        $row('success', '/somewhere/else/by-another-script.sql');
        $this->assertTrue($isDue());
        $row('failed', $this->nameOfACopy(taken: '20260101_030000'));
        $row('failed', $this->nameOfACopy(taken: '20260101_030001'));
        $this->assertTrue($isDue());
        $row('failed', $this->nameOfACopy(taken: '20260101_030002'));
        $this->assertFalse($isDue());

        $this->travelTo(now()->addDay()->setTime(2, 20));
        $this->assertFalse($isDue());
        $this->travelTo(now()->setTime(3, 20));
        $this->assertTrue($isDue());
        $row('success', $this->copies . '/shop-backup-of-another-shop-20260101_030004.sealed');
        $this->assertTrue($isDue());
        $row('success', $this->nameOfACopy(taken: '20260101_030005'));
        $this->assertFalse($isDue());
    }

    public function test_the_plan_is_saved_from_the_panel_and_only_by_who_may_change_the_settings(): void
    {
        $plan = ['directory' => $this->copies, 'keep_days' => 9, 'hour' => 4];
        $page = route('admin.monitoring.section', ['section' => 'backups']);
        $this->withoutMiddleware();

        $permissions = $this->mock(MonitoringPermissionService::class);
        $permissions->shouldReceive('canEditSettings')->times(3)->andReturn(false, true, true);

        $this->post(route('admin.monitoring.actions.backups.plan'), $plan)->assertRedirect($page);
        $this->assertSame(0, DB::table('monitoring_settings')->count());

        $this->post(route('admin.monitoring.actions.backups.plan'), $plan)->assertRedirect($page);
        app(MonitoringSettings::class)->forget();
        $this->assertSame([$this->copies, 9, 4], [app(BackupPlan::class)->directory(), app(BackupPlan::class)->keepDays(), app(BackupPlan::class)->hour()]);

        $this->post(route('admin.monitoring.actions.backups.plan'), ['directory' => public_path()] + $plan)->assertRedirect($page);
        app(MonitoringSettings::class)->forget();
        $this->assertSame($this->copies, app(BackupPlan::class)->directory());
    }

    public function test_the_page_of_the_copies_says_what_the_plan_is(): void
    {
        config(['monitoring.backup.key' => null]);
        session(['local' => 'en']);
        $plan = app(\App\Services\Monitoring\Panels\BackupsPanel::class)->data('24h', request())['plan'];

        $this->assertSame([true, false, ['The key that locks the copies is missing']], [$plan['on'], $plan['ready'], $plan['lacks']]);
        $this->assertArrayNotHasKey('key', $plan);
    }

    public function test_the_tools_of_the_shop_are_the_tools_of_a_release(): void
    {
        foreach (File::files(resource_path('backup-tools')) as $tool) {
            $this->assertFileEquals(base_path('scripts/deploy/' . $tool->getFilename()), $tool->getPathname(), 'copy scripts/deploy/' . $tool->getFilename() . ' over it');
        }
        $this->assertCount(5, File::files(resource_path('backup-tools')));
    }

    public function test_a_dump_that_fails_is_a_failure_with_its_reason_and_leaves_nothing_behind(): void
    {
        file_put_contents($this->work . '/shop/.env', "DB_CONNECTION=mysql\nDB_HOST=127.0.0.1\nDB_PORT=1\nDB_DATABASE=nothing_here_test\nDB_USERNAME=nobody\nDB_PASSWORD=never-said\n");

        $this->artisan('shop:backup')->doesntExpectOutputToContain('never-said')->assertFailed();

        $row = DB::table('monitoring_backups')->sole();
        $this->assertSame('failed', $row->status);
        $this->assertNotSame('', $row->error);
        $this->assertSame([basename($this->lockFile())], array_values(array_diff(scandir($this->copies), ['.', '..'])));
        $this->assertSame('failing', app(BackupCheck::class)->run()->status);
    }

    public function test_a_copy_is_taken_locked_sent_outside_and_put_back_into_an_empty_database(): void
    {
        $this->needARealDatabase();
        Storage::fake('backup_outside');
        config(['monitoring.backup.outside' => true, 'filesystems.disks.backup_outside.driver' => 'local']);
        foreach (['20200101_030000', '20200102_030000'] as $old) {
            file_put_contents($this->nameOfACopy(taken: $old), 'old');
            Storage::disk('backup_outside')->put(basename($this->nameOfACopy(taken: $old)), 'old');
        }
        // Another shop of the same account uses the same places, and its copies stopped long ago.
        $ofAnother = 'shop-backup-of-another-shop-20200101_030000.sealed';
        file_put_contents("{$this->copies}/{$ofAnother}", 'theirs');
        Storage::disk('backup_outside')->put($ofAnother, 'theirs');
        $theirLock = fopen($this->copies . '/.shop-backup-of-another-shop-lock', 'c');
        flock($theirLock, LOCK_EX);
        file_put_contents($this->copies . '/a-file-of-the-owner.zip', 'not ours');

        $this->assertSame(0, Artisan::call('shop:backup --due'), Artisan::output());

        $row = DB::table('monitoring_backups')->sole();
        $this->assertSame(['success', filesize($row->destination)], [$row->status, (int) $row->size_bytes]);
        $this->assertMatchesRegularExpression('/\d{8}_\d{6}\.sealed$/', $row->destination, 'the page takes a longer row of digits for the number of a card and hides it');
        $left = array_values(array_diff(scandir($this->copies), ['.', '..']));
        $this->assertEqualsCanonicalizing([basename($this->lockFile()), '.shop-backup-of-another-shop-lock', 'a-file-of-the-owner.zip', $ofAnother, basename($row->destination)], $left);
        $this->assertEqualsCanonicalizing([$ofAnother, basename($row->destination)], Storage::disk('backup_outside')->files());
        $this->assertStringNotContainsString('things_of_the_shop', file_get_contents($row->destination));

        $this->artisan('shop:backup --due')->assertSuccessful();
        $this->assertSame(1, DB::table('monitoring_backups')->count());

        $empty = DB::connection()->getDatabaseName() . '_back_test';
        DB::statement("drop database if exists `{$empty}`");
        try {
            $this->artisan('shop:restore-backup', ['copy' => $row->destination, '--database' => $empty])->expectsOutputToContain('there is no database')->assertFailed();
            DB::statement("create database `{$empty}` character set utf8mb4");
            unlink($this->work . '/shop/storage/app/public/product/shirt.webp');

            $restored = app(ShopBackup::class)->restore(from: $row->destination, database: $empty, key: str_repeat('k', 32));

            $this->assertSame([1, 1], [$restored['listed_files'], $restored['missing_files']]);
            $this->assertSame([self::SECRET, 'قميص أزرق'], DB::table("{$empty}.things_of_the_shop")->orderBy('id')->pluck('thing')->all());
            $this->assertNotNull(DB::table('monitoring_backups')->value('restore_tested_at'));

            DB::table("{$empty}.things_of_the_shop")->delete();
            $this->artisan('shop:restore-backup', ['copy' => $row->destination, '--database' => $empty])->expectsOutputToContain('is not empty')->assertFailed();
            $this->artisan('shop:restore-backup', ['copy' => $row->destination, '--database' => DB::connection()->getDatabaseName()])->expectsOutputToContain('is not empty')->assertFailed();
            $this->assertSame([0, 2], [DB::table("{$empty}.things_of_the_shop")->count(), DB::table('things_of_the_shop')->count()]);
        } finally {
            DB::statement("drop database if exists `{$empty}`");
        }
        $this->assertSame([], glob($this->copies . '/.shop-backup-work-*'));
    }

    /** The new server after a loss: `.env` names a database that is there and holds nothing, not even the settings the language is read from. */
    public function test_a_copy_goes_back_into_the_empty_database_the_shop_itself_names(): void
    {
        $this->needARealDatabase();
        $this->artisan('shop:backup')->assertSuccessful();
        $copy = DB::table('monitoring_backups')->value('destination');
        $connection = DB::getDefaultConnection();
        $before = DB::connection()->getDatabaseName();
        $empty = $before . '_new_test';
        DB::statement("drop database if exists `{$empty}`");
        DB::statement("create database `{$empty}` character set utf8mb4");

        try {
            file_put_contents($this->work . '/shop/.env', str_replace("DB_DATABASE={$before}\n", "DB_DATABASE={$empty}\n", file_get_contents($this->work . '/shop/.env')));
            config(["database.connections.{$connection}.database" => $empty]);
            DB::purge($connection);
            app()->forgetInstance(MonitoringSettings::class);
            session()->forget('local');

            $this->assertSame(0, Artisan::call('shop:restore-backup', ['copy' => $copy, '--database' => $empty]), Artisan::output());
            $this->assertSame([self::SECRET, 'قميص أزرق'], DB::table('things_of_the_shop')->orderBy('id')->pluck('thing')->all());
        } finally {
            config(["database.connections.{$connection}.database" => $before]);
            DB::purge($connection);
            DB::statement("drop database if exists `{$empty}`");
        }
    }

    public function test_an_outside_copy_that_does_not_arrive_is_said_and_the_one_here_stays(): void
    {
        $this->needARealDatabase();
        file_put_contents($this->work . '/no-folder', '');
        config(['monitoring.backup.outside' => true, 'filesystems.disks.backup_outside' => ['driver' => 'local', 'root' => $this->work . '/no-folder/x', 'throw' => true]]);

        $this->artisan('shop:backup --due')->expectsOutputToContain('the one outside')->assertFailed();

        $row = DB::table('monitoring_backups')->sole();
        $this->assertSame('success', $row->status);
        $this->assertStringContainsString('the one outside', $row->error);
        $this->assertFileExists($row->destination);
        $this->assertSame('degraded', app(BackupCheck::class)->run()->status);
        session(['local' => 'en']);
        $copies = collect(app(\App\Services\Monitoring\InstallationReading::class)->whole())->firstWhere('key', 'copies_of_the_database');
        $this->assertSame('warning', $copies['state']);
        $this->assertStringContainsString('The outside storage did not take it', $copies['says']);
        $this->assertStringContainsString('outside storage', app(BackupCheck::class)->run()->detail);

        // The next hour asks the outside storage again and takes no second copy.
        $this->artisan('shop:backup --due')->expectsOutputToContain('the one outside')->assertFailed();
        Storage::fake('backup_outside');
        config(['filesystems.disks.backup_outside.driver' => 'local']);
        $this->artisan('shop:backup --due')->assertSuccessful();

        $this->assertNull(DB::table('monitoring_backups')->sole()->error);
        $this->assertSame([basename($row->destination)], Storage::disk('backup_outside')->files());
    }

    /** Rows come in while a shop that is open is copied, so what is counted beside the dump is not always what stands in it. */
    public function test_a_copy_of_an_open_shop_is_back_and_its_moved_counts_are_said_and_no_failure(): void
    {
        $this->needARealDatabase();
        $this->artisan('shop:backup')->assertSuccessful();
        $copy = DB::table('monitoring_backups')->value('destination');
        // Two jobs were counted in the open shop, and the worker had done them all or none of them when the dump was read.
        $this->changeInside(copy: $copy, change: fn (string $open) => $this->writeCount(open: $open, table: 'jobs', rows: 4000));
        $empty = DB::connection()->getDatabaseName() . '_open_test';
        DB::statement("drop database if exists `{$empty}`");
        DB::statement("create database `{$empty}` character set utf8mb4");

        try {
            session(['local' => 'en']);
            $this->assertSame(0, Artisan::call('shop:restore-backup', ['copy' => $copy, '--database' => $empty]), $said = Artisan::output());
            $this->assertStringContainsString('4000 were counted beside it: the shop was open', $said = Artisan::output() ?: $said);
            $this->assertStringContainsString('because the shop was open', $said);
            $this->assertSame(2, DB::table("{$empty}.things_of_the_shop")->count());
            $this->assertNotNull(DB::table('monitoring_backups')->value('restore_tested_at'));
        } finally {
            DB::statement("drop database if exists `{$empty}`");
        }
    }

    /** @return iterable<string, array{0: string, 1: string, 2: bool}> */
    public static function losses(): iterable
    {
        yield 'the rows of the orders are gone from the dump' => ['rows-gone', 'does not hold the rows it was taken with', false];
        yield 'the dump was cut and closed again' => ['cut', 'does not hold the rows it was taken with', false];
        yield 'the dump never had the orders the shop had' => ['emptied-at-once', 'does not hold the rows of the backup: orders', true];
        yield 'rows do not arrive' => ['lost-on-the-way', 'does not hold the rows of the backup: orders', true];
    }

    /** What a trial is for: whatever does not come back is a failure, in the answer and on the page of the copies. */
    #[DataProvider('losses')]
    public function test_a_copy_that_lost_something_is_not_put_back_and_its_trial_failed(string $loss, string $why, bool $wasLoaded): void
    {
        $this->needARealDatabase();
        $this->artisan('shop:backup')->assertSuccessful();
        $copy = DB::table('monitoring_backups')->value('destination');
        $this->changeInside(copy: $copy, change: fn (string $open) => match ($loss) {
            'rows-gone' => $this->dropTheRowsOf(open: $open, table: 'orders'),
            'cut' => file_put_contents($open . '/db.sql.gz', gzencode(strstr(gzdecode(file_get_contents($open . '/db.sql.gz')), 'INSERT INTO `things_of_the_shop`', true) . "\n-- Dump completed\n")),
            'emptied-at-once' => [$this->dropTheRowsOf(open: $open, table: 'orders'), $this->writeCount(open: $open, table: 'orders', rows: 0, in: 'rows-in-dump.txt')],
            'lost-on-the-way' => file_put_contents($open . '/db.sql.gz', gzencode(str_replace("\n-- Dump completed", "\nDELETE FROM `orders` LIMIT 1;\n-- Dump completed", gzdecode(file_get_contents($open . '/db.sql.gz'))))),
        });
        $empty = DB::connection()->getDatabaseName() . '_lost_test';
        DB::statement("drop database if exists `{$empty}`");
        DB::statement("create database `{$empty}` character set utf8mb4");

        try {
            $this->assertSame(1, Artisan::call('shop:restore-backup', ['copy' => $copy, '--database' => $empty]));
            $said = Artisan::output();
            $this->assertStringContainsString($why, $said);
            // The numbers the plan for a bad day promises, and not only the name of the table.
            $this->assertMatchesRegularExpression(['emptied-at-once' => '/EMPTY +orders +3 when/', 'lost-on-the-way' => '/DIFFERS orders +3 in the dump, restored 2/'][$loss] ?? '/^< (orders\t3|things_of_the_shop\t2)$/m', $said);
            $this->assertSame($wasLoaded, count(DB::select("show tables from `{$empty}`")) > 0);
            $this->assertStringStartsWith('FAILED: ', DB::table('monitoring_backups')->value('restore_test_result'));
            $this->assertSame('failing', app(BackupCheck::class)->run()->status);
        } finally {
            DB::statement("drop database if exists `{$empty}`");
        }
    }

    public function test_a_shop_whose_outside_storage_has_no_access_yet_still_copies_itself_here(): void
    {
        $this->needARealDatabase();
        config(['monitoring.backup.outside' => true]);
        session(['local' => 'en']);

        $this->artisan('shop:backup --due')->expectsOutputToContain('BACKUP_S3_KEY')->assertFailed();

        $row = DB::table('monitoring_backups')->sole();
        $this->assertSame('success', $row->status);
        $this->assertFileExists($row->destination);
        $this->artisan('shop:backup --due')->assertFailed();
        $this->assertSame(1, DB::table('monitoring_backups')->count());
    }

    public function test_a_copy_is_taken_while_the_store_of_the_cache_is_away(): void
    {
        $this->needARealDatabase();
        config(['database.connections.away' => ['driver' => 'mysql', 'host' => '127.0.0.1', 'port' => 1, 'database' => 'x', 'username' => 'x', 'password' => 'x'], 'cache.stores.away' => ['driver' => 'database', 'table' => 'cache', 'connection' => 'away'], 'cache.default' => 'away']);

        $this->artisan('shop:backup')->assertSuccessful();

        $this->assertSame('success', DB::table('monitoring_backups')->sole()->status);
    }

    public function test_a_folder_of_uploads_that_is_a_link_is_listed_and_a_link_in_a_circle_is_not_followed_for_ever(): void
    {
        $uploads = $this->work . '/shop/storage/app/public';
        File::makeDirectory($this->work . '/bigger-disk');
        file_put_contents($this->work . '/bigger-disk/hat.webp', 'a picture');
        symlink($this->work . '/bigger-disk', $uploads . '/hats');
        symlink($uploads, $uploads . '/product/round');

        $listed = array_keys(iterator_to_array((new \ReflectionMethod(ShopBackup::class, 'uploads'))->invoke(app(ShopBackup::class))));

        $this->assertContains('public/hats/hat.webp', $listed);
        $this->assertCount(2, array_unique(array_map(basename(...), $listed)));
        $this->assertLessThan(5, count($listed));
    }

    private function nameOfACopy(string $taken): string
    {
        return $this->copies . '/shop-backup-' . $this->database() . "-{$taken}.sealed";
    }

    private function lockFile(): string
    {
        return $this->copies . '/.shop-backup-' . $this->database() . '-lock';
    }

    private function database(): string
    {
        return trim((string) preg_replace('/[^A-Za-z0-9_-]+/', '-', DB::connection()->getDatabaseName()), '-');
    }

    /**
     * Opens the copy, lets something happen to what is in it, and locks it again with checksums that fit.
     *
     * @param callable(string): mixed $change
     */
    private function changeInside(string $copy, callable $change): void
    {
        $key = str_repeat('k', 32);
        $open = $this->work . '/open-' . bin2hex(random_bytes(4));
        File::makeDirectory($open);
        file_put_contents($open . '.tar', implode('', iterator_to_array(SealedFile::read(path: $copy, key: $key), false)));
        (new Process(['tar', '-xf', $open . '.tar', '-C', $open]))->mustRun();
        $change($open);
        (new Process(['bash', '-c', 'cd "$0" && sha256sum db.sql.gz database-contents.txt rows-in-dump.txt row-counts.txt > SHA256SUMS', $open]))->mustRun();
        (new Process(['tar', '-cf', $open . '.tar', '-C', $open, '.']))->mustRun();
        unlink($copy);
        SealedFile::write(path: $copy, content: [file_get_contents($open . '.tar')], key: $key);
    }

    private function writeCount(string $open, string $table, int $rows, string $in = 'row-counts.txt'): void
    {
        file_put_contents("{$open}/{$in}", preg_replace("/^{$table}\t\d+$/m", "{$table}\t{$rows}", file_get_contents("{$open}/{$in}"), 1, $found));
        $this->assertSame(1, $found, $table);
    }

    private function dropTheRowsOf(string $open, string $table): void
    {
        $dump = preg_replace("/^INSERT INTO `{$table}` VALUES.*?;\n/ms", '', gzdecode(file_get_contents($open . '/db.sql.gz')), -1, $found);
        $this->assertSame(1, $found);
        file_put_contents($open . '/db.sql.gz', gzencode($dump));
    }

    private function needARealDatabase(): void
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            $this->markTestSkipped('SQLite has no dump; run this class with phpunit.mysql.xml.');
        }
    }

    private function putAShopBesideIt(): void
    {
        $settings = DB::connection()->getConfig();
        file_put_contents($this->work . '/shop/artisan', "<?php\n");
        file_put_contents($this->work . '/shop/.env', implode("\n", [
            'DB_CONNECTION=mysql', 'DB_HOST=' . ($settings['host'] ?? '127.0.0.1'), 'DB_PORT=' . ($settings['port'] ?? 1), 'DB_DATABASE=' . (($settings['driver'] ?? '') === 'sqlite' ? 'none_test' : $settings['database']),
            'DB_USERNAME=' . ($settings['username'] ?? ''), 'DB_PASSWORD="' . ($settings['password'] ?? '') . '"', '',
        ]));
        $this->app->useEnvironmentPath($this->work . '/shop');
        $this->app->useStoragePath($this->work . '/shop/storage');
    }

    private function refusal(callable $act): ?string
    {
        try {
            $act();
        } catch (\RuntimeException $exception) {
            return $exception->getMessage();
        }

        return null;
    }
}
