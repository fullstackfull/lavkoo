<?php

namespace Tests\Feature\Security;

use App\Services\Audit\LineNumbers;
use App\Services\Audit\TiesKeptOutside;
use App\Services\Audit\TrailLinks;
use App\Services\AuditLogger;
use Illuminate\Cache\ArrayStore;
use Illuminate\Contracts\Cache\Store;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Support\BuildsAuditLogTable;
use Tests\Support\BuildsFulfillmentSchema;
use Tests\Support\CapturesLogRecords;
use Tests\TestCase;

/** Whoever reaches the database can change the panel's audit trail, and a nightly look says so and where. */
class AnAuditLineChangedInTheDatabaseIsSeenTest extends TestCase
{
    use BuildsAuditLogTable;
    use BuildsFulfillmentSchema;
    use CapturesLogRecords;

    /** A folder of its own, for what is kept outside the database. */
    private string $outside;

    protected function setUp(): void
    {
        parent::setUp();

        $this->outside = sys_get_temp_dir() . '/ties-' . bin2hex(random_bytes(6));
        mkdir($this->outside . '/copies', recursive: true);
        config(['logging.channels.audit_ties.path' => $this->outside . '/audit-ties.log', 'monitoring.backup.directory' => null, 'monitoring.backup.outside' => false]);
        app('log')->forgetChannel('audit_ties');

        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('audit_log_links');
        $this->buildAuditLogTable();
        // A line from before the seals.
        DB::table('audit_logs')->insert(['action' => 'coupon.updated', 'after' => '{"b":1,"a":"é"}', 'created_at' => now()->subDays(9), 'updated_at' => now()->subDays(9)]);
        $this->migration()->up();
        AuditLogger::forget();

        foreach (['payout.approved', 'coupon.deleted', 'admin.updated'] as $day => $action) {
            $this->travelTo(now()->addDays($day), fn () => app(AuditLogger::class)->record(
                action: $action,
                subject: ['type' => 'one', 'id' => 7],
                before: ['z' => 1, 'amount' => 12.50, 'whole' => 5.0, 'words' => ['ب', 'a/b']],
                context: ['deep' => ['y' => null, 'b' => true]],
            ));
        }
        $this->travel(4)->days();
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('audit_log_links');
        Schema::dropIfExists('audit_logs');
        AuditLogger::forget();
        File::deleteDirectory($this->outside);

        parent::tearDown();
    }

    public function test_a_trail_nobody_touched_holds_night_after_night(): void
    {
        $this->assertSame(1, DB::table('audit_logs')->whereNull('seal')->count(), 'only the line from before');
        $this->artisan('gcc:audit:verify')->expectsOutputToContain('4 more tied now')->assertSuccessful();
        app(AuditLogger::class)->record(action: 'coupon.added');
        $this->artisan('gcc:audit:verify')->expectsOutputToContain('0 more tied now')->assertSuccessful();
        $this->travel(2)->hours();
        $this->artisan('gcc:audit:verify')->expectsOutputToContain('1 more tied now')->assertSuccessful();
        $this->artisan('gcc:audit:verify')->expectsOutputToContain('5 line(s) tied and 4 sealed')->assertSuccessful();
    }

    /** @return array<string, array{callable, string}> */
    public static function changes(): array
    {
        return [
            'who did it' => [static fn () => DB::table('audit_logs')->where('id', 2)->update(['actor_name' => 'Somebody else']), 'Line 2'],
            'what it was before' => [static fn () => DB::table('audit_logs')->where('id', 3)->update(['before' => '{"amount":1}']), 'Line 3'],
            'a line from before the seals' => [static fn () => DB::table('audit_logs')->where('id', 1)->update(['action' => 'x']), 'Between line 0 and line 4'],
            'a line taken out' => [static fn () => DB::table('audit_logs')->where('id', 2)->delete(), '4 lines were tied then, 3 are there now'],
            'the end cut off' => [static fn () => DB::table('audit_logs')->where('id', '>', 2)->delete(), '4 lines were tied then, 2 are there now'],
            'a seal taken off with the change' => [static fn () => DB::table('audit_logs')->where('id', 2)->update(['actor_name' => 'x', 'seal' => null]), 'Between line 0 and line 4'],
            'a tie taken out' => [static fn () => DB::table('audit_log_links')->delete(), 'Tie number 1 was kept outside the database and is not in it any more'],
            'the whole trail begun anew, as the application would write it' => [static function (): void {
                DB::table('audit_logs')->where('id', 2)->update(['actor_name' => 'x']);
                DB::table('audit_logs')->update(['seal' => null]);
                DB::table('audit_log_links')->delete();
            }, 'Tie number 1 was kept outside'],
            'a time moved by hours, once it is tied' => [static fn () => DB::table('audit_logs')->where('id', 2)->update(['created_at' => now()->subHours(3)->toDateTimeString()]), 'Between line 0 and line 4'],
            'a tie changed' => [static fn () => DB::table('audit_log_links')->update(['up_to_line' => 3]), 'Between line 0 and line 3'],
        ];
    }

    #[DataProvider('changes')]
    public function test_a_change_past_the_application_is_seen(callable $change, string $said): void
    {
        $this->artisan('gcc:audit:verify')->assertSuccessful()->run();
        $change();

        $this->artisan('gcc:audit:verify')->expectsOutputToContain($said)->assertFailed()->run();
        $this->artisan('gcc:audit:verify')->assertFailed();
    }

    /** A line of today, before the first night has tied it: its seal is what speaks for it, and taking the seal off does not silence it. */
    public function test_a_line_without_a_seal_after_the_first_sealed_one_is_told_before_and_after_it_is_tied(): void
    {
        DB::table('audit_logs')->where('id', 3)->update(['actor_name' => 'x', 'seal' => null]);
        $this->artisan('gcc:audit:verify')->expectsOutputToContain('Line 3 (coupon.deleted) has no seal')->assertFailed()->run();
        $this->artisan('gcc:audit:verify')->expectsOutputToContain('Line 3 (coupon.deleted) has no seal')->assertFailed()->run();
    }

    /** What the database would shorten or alter without a word is made to fit before the seal, so that an honest line is never told as changed. */
    public function test_a_line_that_is_too_long_or_no_text_is_no_change(): void
    {
        $long = str_repeat('ب', 400);
        foreach ([str_repeat('a', 254) . 'ب and more', "Browser \xC3\x28 \xE2\x82", $long, str_repeat('😀', 300)] as $browser) {
            request()->headers->set('User-Agent', $browser);
            app(AuditLogger::class)->record(action: 'login.' . $long, subject: ['type' => $long, 'id' => "\xE2\x82" . $long], context: ['who' => $long]);
        }
        $this->assertSame(8, DB::table('audit_logs')->count());
        $this->assertSame([], app(TrailLinks::class)->verify()['broken']);
        $this->assertSame(255, mb_strlen(DB::table('audit_logs')->orderByDesc('id')->value('user_agent')));
    }

    /** The database, or the shop, may tell its times by another clock from one day to the next. */
    public function test_another_time_zone_is_told_as_that_and_not_as_a_change(): void
    {
        $this->artisan('gcc:audit:verify')->assertSuccessful()->run();
        $zone = date_default_timezone_get();
        DB::getDriverName() === 'sqlite' ? date_default_timezone_set($zone === 'Asia/Dubai' ? 'Asia/Riyadh' : 'Asia/Dubai') : DB::statement("set time_zone = '-07:00'");

        try {
            $found = app(TrailLinks::class)->verify();
        } finally {
            date_default_timezone_set($zone);
            DB::getDriverName() === 'sqlite' || DB::statement('set time_zone = @@global.time_zone');
        }

        $this->assertSame([], $found['broken']);
        $this->assertSame(3, $found['other_clock']);
    }

    public function test_the_newest_tie_goes_into_the_log_of_the_day_and_to_the_backups_where_they_have_a_place(): void
    {
        config(['filesystems.disks.backup_outside' => ['driver' => 'local', 'root' => $this->outside . '/elsewhere']]);
        Storage::fake('backup_outside');
        config(['monitoring.backup.directory' => $this->outside . '/copies/', 'monitoring.backup.outside' => true, 'monitoring.backup.outside_disk' => 'backup_outside']);
        $this->artisan('gcc:audit:verify')->assertSuccessful()->run();

        $tie = DB::table('audit_log_links')->sole();
        $files = [...glob($this->outside . '/audit-ties-*.log'), ...glob($this->outside . '/copies/*')];
        $this->assertCount(2, $files);
        foreach ([...array_map(file_get_contents(...), $files), Storage::disk('backup_outside')->get(Storage::disk('backup_outside')->files()[0])] as $kept) {
            $this->assertStringContainsString("tie {$tie->id} of", $kept);
            $this->assertStringContainsString($tie->seal, $kept);
        }

        // The log alone was taken away with the tie: the folder of the backups still knows.
        File::delete($files[0]);
        DB::table('audit_log_links')->delete();
        $this->artisan('gcc:audit:verify')->expectsOutputToContain('Tie number 1 was kept outside')->assertFailed()->run();
    }

    /** An older copy of the database put back on purpose is one sentence of the owner, and not an alarm for ever. */
    public function test_the_owner_says_that_the_trail_begins_anew(): void
    {
        $this->artisan('gcc:audit:verify')->assertSuccessful()->run();
        DB::table('audit_log_links')->delete();
        $this->artisan('gcc:audit:verify')->assertFailed()->run();

        $this->artisan('gcc:audit:verify --begin-anew')->assertSuccessful()->run();
        $this->artisan('gcc:audit:verify')->assertSuccessful()->run();
    }

    /** Written during the update by a program from before it: once the owner has looked, a warning, and a later one is an alarm again. */
    public function test_lines_without_a_seal_are_accepted_up_to_the_moment_the_owner_says_so(): void
    {
        config(['monitoring.backup.directory' => $this->outside . '/copies']);
        $this->artisan('gcc:audit:verify')->assertSuccessful()->run();
        [$first, $second] = [$this->aLineWithoutASeal('order.updated'), $this->aLineWithoutASeal('order.paid')];
        $this->artisan('gcc:audit:verify')->expectsOutputToContain("Line {$first} (order.updated) has no seal")->assertFailed()->run();

        $this->artisan('gcc:audit:verify --begin-anew')
            ->expectsOutputToContain("Accepted without a seal: line {$first} (order.updated) of " . DB::table('audit_logs')->where('id', $first)->value('created_at'))
            ->expectsOutputToContain("Accepted without a seal: line {$second} (order.paid) of ")
            ->expectsOutputToContain("2 line(s) have no seal and were accepted with --begin-anew, by their numbers: {$first}-{$second}.")
            ->assertSuccessful()->run();

        // The logs of old days are thrown away, and what was accepted is said again with each tie.
        File::move(glob($this->outside . '/audit-ties-*.log')[0], $this->outside . '/audit-ties-2020-01-01.log');
        $this->artisan('gcc:audit:verify')->expectsOutputToContain('2 line(s) have no seal')->assertSuccessful()->run();
        $logs = glob($this->outside . '/audit-ties-*.log');
        $this->assertCount(2, $logs);
        File::delete($logs[0]);
        $this->artisan('gcc:audit:verify')->expectsOutputToContain('2 line(s) have no seal')->assertSuccessful()->run();
        File::delete($logs[1]);
        $this->artisan('gcc:audit:verify')->expectsOutputToContain('2 line(s) have no seal')->assertSuccessful()->run();

        $later = $this->aLineWithoutASeal('payout.approved');
        $this->artisan('gcc:audit:verify')->expectsOutputToContain("Line {$later} (payout.approved) has no seal")->assertFailed()->run();
    }

    /** What was accepted is tied like any other line. */
    public function test_an_accepted_line_that_is_changed_afterwards_is_seen(): void
    {
        $line = DB::table('audit_logs')->insertGetId(['action' => 'order.updated', 'created_at' => now()->subHours(2), 'updated_at' => now()]);
        $this->artisan('gcc:audit:verify --begin-anew')->assertSuccessful()->run();
        DB::table('audit_logs')->where('id', $line)->update(['action' => 'order.paid']);

        $this->artisan('gcc:audit:verify')->expectsOutputToContain("Between line 0 and line {$line} the trail is not what it was")->assertFailed()->run();
    }

    /** What was accepted are the lines that were looked at, and not every line up to then. */
    public function test_a_sealed_line_emptied_after_the_owner_has_looked_is_an_alarm(): void
    {
        $this->artisan('gcc:audit:verify')->assertSuccessful()->run();
        app(AuditLogger::class)->record(action: 'payout.approved');
        $sealed = (int) DB::table('audit_logs')->max('id');
        $accepted = $this->aLineWithoutASeal('order.updated');
        $this->artisan('gcc:audit:verify --begin-anew')->assertSuccessful()->run();

        DB::table('audit_logs')->where('id', $sealed)->update(['action' => 'x', 'seal' => null]);

        $this->artisan('gcc:audit:verify')->expectsOutputToContain("Line {$sealed} (x) has no seal")->doesntExpectOutputToContain("Line {$accepted} ")->assertFailed()->run();
        $this->travel(2)->hours();
        $this->artisan('gcc:audit:verify')->assertFailed()->run();
        $this->artisan('gcc:audit:verify')->expectsOutputToContain("Line {$sealed} (x) has no seal")->assertFailed()->run();
    }

    /** @return array<string, array{callable}> */
    public static function tiesThatNoLongerSpeakForALine(): array
    {
        return [
            'its tie does not hold' => [static fn () => null],
            'its tie was taken out' => [static fn () => DB::table('audit_log_links')->delete()],
            'its tie was made to look like one of another key' => [static fn () => DB::table('audit_log_links')->update(['seal' => 'another:' . str_repeat('0', 64)])],
        ];
    }

    /** The tie was made over the seal, so a line that is without one since was changed: this is not accepted with the others. */
    #[DataProvider('tiesThatNoLongerSpeakForALine')]
    public function test_a_tied_line_that_lost_its_seal_is_not_accepted(callable $andTheTie): void
    {
        $this->artisan('gcc:audit:verify')->assertSuccessful()->run();
        DB::table('audit_logs')->where('id', 3)->update(['action' => 'x', 'seal' => null]);
        $andTheTie();
        $this->aLineWithoutASeal('order.updated');

        $this->artisan('gcc:audit:verify --begin-anew')
            ->expectsOutputToContain('Accepted without a seal: line 5 (order.updated)')
            ->expectsOutputToContain('1 line(s) without a seal were not accepted')
            ->expectsOutputToContain('Line 3 (x) has no seal')
            ->doesntExpectOutputToContain('Accepted without a seal: line 3')
            ->assertFailed()->run();
        $this->artisan('gcc:audit:verify')->expectsOutputToContain('Line 3 (x) has no seal')->assertFailed()->run();
    }

    /** It had no seal when it was tied, and the tie says so. */
    public function test_a_line_that_was_tied_without_a_seal_is_accepted(): void
    {
        $line = $this->aLineWithoutASeal('order.updated');
        $this->travel(2)->hours();
        $this->artisan('gcc:audit:verify')->assertFailed()->run();
        $this->assertSame($line, (int) DB::table('audit_log_links')->value('up_to_line'));

        $this->artisan('gcc:audit:verify --begin-anew')->expectsOutputToContain("Accepted without a seal: line {$line} ")->assertSuccessful()->run();
    }

    /** An older copy put back has other lines under the numbers that were accepted before. */
    public function test_the_last_word_of_the_owner_counts_and_nothing_is_added_up(): void
    {
        $outside = app(TiesKeptOutside::class);
        $outside->beginAnew(accepted: LineNumbers::of(numbers: [3, 7, 8, 9, 11]));
        $this->assertSame('3, 7-9, 11', (string) $outside->accepted());
        $this->assertSame([false, true, true, false, true], array_map($outside->accepted()->has(...), [2, 3, 8, 10, 11]));

        app(TrailLinks::class)->beginAnew();
        $this->assertSame('none', (string) $outside->accepted());
        $this->assertFalse($outside->accepted()->has(3));
    }

    /** @return array<string, array{callable}> */
    public static function storesWithoutAWorkingLock(): array
    {
        return [
            'the table of the locks is not there' => [static fn () => config(['cache.stores.no-locks' => ['driver' => 'database', 'table' => 'cache', 'lock_table' => 'a_table_nobody_made']])],
            'the store has no locks' => [function (): void {
                Cache::extend('no-locks', fn () => Cache::repository(new class(new ArrayStore()) implements Store {
                    public function __construct(private readonly ArrayStore $store) {}
                    public function get($key) { return $this->store->get($key); }
                    public function many(array $keys) { return $this->store->many($keys); }
                    public function put($key, $value, $seconds) { return $this->store->put($key, $value, $seconds); }
                    public function putMany(array $values, $seconds) { return $this->store->putMany($values, $seconds); }
                    public function increment($key, $value = 1) { return $this->store->increment($key, $value); }
                    public function decrement($key, $value = 1) { return $this->store->decrement($key, $value); }
                    public function forever($key, $value) { return $this->store->forever($key, $value); }
                    public function forget($key) { return $this->store->forget($key); }
                    public function flush() { return $this->store->flush(); }
                    public function getPrefix() { return ''; }
                }));
                config(['cache.stores.no-locks' => ['driver' => 'no-locks']]);
            }],
        ];
    }

    #[DataProvider('storesWithoutAWorkingLock')]
    public function test_without_a_working_lock_the_lines_are_tied_and_it_is_told(callable $theStore): void
    {
        $theStore();
        config(['cache.default' => 'no-locks']);
        $log = $this->captureLog();

        $this->assertSame(4, app(TrailLinks::class)->link());

        $this->assertSame(1, DB::table('audit_log_links')->count());
        $this->assertTrue($log->hasWarningThatContains('audit_trail.tied_without_taking_turns'));
    }

    /** What goes wrong while the lines are tied is neither hidden nor tried twice, with turns or without. */
    #[TestWith([true])]
    #[TestWith([false])]
    public function test_an_error_of_the_tying_itself_is_told_as_that(bool $withTurns): void
    {
        $withTurns || Cache::shouldReceive('lock')->once()->andThrow(new \BadMethodCallException('no locks'));
        $asked = 0;
        DB::connection()->beforeExecuting(static function (string $query) use (&$asked): void {
            if (str_starts_with(strtolower($query), 'insert into') && str_contains($query, 'audit_log_links')) {
                $asked++;
                throw new \PDOException('SQLSTATE[HY000]: General error: 1021 Disk full');
            }
        });

        try {
            app(TrailLinks::class)->link();
            $this->fail('The error was hidden.');
        } catch (\PDOException $error) {
            $this->assertStringContainsString('Disk full', $error->getMessage());
        }
        $this->assertSame(1, $asked);
    }

    /** The database ends one of two checks that stand in each other's way, and asks for it to be tried once more. */
    public function test_a_check_the_database_ended_for_another_one_ties_the_lines_at_the_next_try(): void
    {
        $ended = 0;
        DB::connection()->beforeExecuting(static function (string $query) use (&$ended): void {
            if ($ended < 2 && str_starts_with(strtolower($query), 'insert into') && str_contains($query, 'audit_log_links')) {
                $ended++;
                throw new \PDOException('SQLSTATE[40001]: Serialization failure: 1213 Deadlock found when trying to get lock; try restarting transaction');
            }
        });

        $this->assertSame(4, app(TrailLinks::class)->link());

        $this->assertSame(2, $ended);
        $this->assertSame(1, DB::table('audit_log_links')->count());
        $this->assertSame([], app(TrailLinks::class)->verify()['broken']);
    }

    /** One by hand during the one of the night: they take turns, and the one that waited too long leaves the lines to the other. */
    public function test_two_checks_at_once_take_turns(): void
    {
        Sleep::fake(syncWithCarbon: true);
        $another = Cache::lock('audit_log_links', 600);
        $another->get();
        $this->assertSame(0, app(TrailLinks::class)->link());
        $this->assertSame(0, DB::table('audit_log_links')->count());

        $another->release();
        $this->assertSame(4, app(TrailLinks::class)->link());
    }

    public function test_nights_without_a_tie_are_told(): void
    {
        $this->artisan('gcc:audit:verify')->expectsOutputToContain('were not tied')->assertSuccessful()->run();
        $this->artisan('gcc:audit:verify')->doesntExpectOutputToContain('were not tied')->assertSuccessful()->run();
    }

    public function test_the_panel_says_what_the_seals_prove_and_what_they_do_not(): void
    {
        // The settings the words are read by. On a real engine this begins with an empty database.
        $this->buildCoreSchema();
        $this->buildAuditLogTable();
        $this->migration()->up();
        AuditLogger::forget();
        app(AuditLogger::class)->record(action: 'coupon.added');
        $this->travel(2)->hours();
        $this->artisan('gcc:audit:verify')->assertSuccessful()->run();

        $page = view('admin-views.marketplace.partials._what-the-seals-prove', ['tie' => app(TrailLinks::class)->newest()])->render();
        $this->assertStringContainsString(e(translate('what_the_seals_of_this_trail_prove')), $page);
        $this->assertStringContainsString(e(translate('what_the_seals_of_this_trail_do_not_prove')), $page);
        $this->assertStringContainsString(DB::table('audit_log_links')->value('seal'), $page);
    }

    public function test_a_new_app_key_is_not_taken_for_a_change(): void
    {
        $this->artisan('gcc:audit:verify')->assertSuccessful()->run();
        $old = config('app.key');
        config(['app.key' => 'base64:' . base64_encode(random_bytes(32))]);

        $this->artisan('gcc:audit:verify')->expectsOutputToContain('another APP_KEY')->assertSuccessful()->run();
        config(['app.previous_keys' => [$old]]);
        $this->assertSame(0, app(TrailLinks::class)->verify()['unknown_key']);
    }

    /** Until the migration has run, and after it was rolled back, lines are written as before. */
    public function test_without_the_column_a_line_is_written_as_before(): void
    {
        $this->migration()->down();
        $this->migration()->down();
        AuditLogger::forget();

        $this->assertNotNull(app(AuditLogger::class)->record(action: 'coupon.added'));
        $this->assertSame(5, DB::table('audit_logs')->count());
        $this->artisan('gcc:audit:verify')->assertFailed();
    }

    private function migration(): object
    {
        return require database_path('migrations/2027_03_31_100000_seal_the_lines_of_the_audit_trail.php');
    }

    /** As a program from before the seals writes it. */
    private function aLineWithoutASeal(string $action): int
    {
        return DB::table('audit_logs')->insertGetId(['action' => $action, 'created_at' => now(), 'updated_at' => now()]);
    }
}
