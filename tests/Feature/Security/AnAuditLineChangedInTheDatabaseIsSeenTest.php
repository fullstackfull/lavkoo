<?php

namespace Tests\Feature\Security;

use App\Services\Audit\TrailLinks;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsAuditLogTable;
use Tests\Support\BuildsFulfillmentSchema;
use Tests\TestCase;

/** Whoever reaches the database can change the panel's audit trail, and a nightly look says so and where. */
class AnAuditLineChangedInTheDatabaseIsSeenTest extends TestCase
{
    use BuildsAuditLogTable;
    use BuildsFulfillmentSchema;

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
}
