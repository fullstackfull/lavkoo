<?php

namespace Tests\Feature\Security;

use App\Services\Audit\TrailLinks;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsAuditLogTable;
use Tests\TestCase;

/** Whoever reaches the database can change the panel's audit trail, and a nightly look says so and where. */
class AnAuditLineChangedInTheDatabaseIsSeenTest extends TestCase
{
    use BuildsAuditLogTable;

    protected function setUp(): void
    {
        parent::setUp();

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
            'a tie changed' => [static fn () => DB::table('audit_log_links')->update(['last_line_id' => 3]), 'Between line 0 and line 3'],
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
