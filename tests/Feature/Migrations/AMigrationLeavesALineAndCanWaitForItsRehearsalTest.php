<?php

namespace Tests\Feature\Migrations;

use App\Exceptions\MigrationNotRehearsedException;
use App\Http\Controllers\Admin\Settings\EnvironmentSettingsController;
use App\Http\Controllers\Admin\Settings\SoftwareUpdateController;
use App\Models\Admin;
use App\Services\AddonService;
use App\Services\Migrations\RehearsalRecord;
use Illuminate\Database\Events\MigrationStarted;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use ReflectionClass;
use Tests\Support\BuildsAuditLogTable;
use Tests\TestCase;

/**
 * Whoever starts a migration, the shell or a button of the panel, it is written down; and with the switch on it waits until a rehearsal on
 * a copy is recorded (`m:998`).
 */
class AMigrationLeavesALineAndCanWaitForItsRehearsalTest extends TestCase
{
    use BuildsAuditLogTable;

    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildAuditLogTable();
        $this->directory = sys_get_temp_dir() . '/watched-migrations-' . bin2hex(random_bytes(4));
        mkdir($this->directory);
        Schema::dropIfExists('migrations');
        Schema::dropIfExists('watched');
        file_put_contents($this->directory . '/2027_12_01_100000_make_watched.php', <<<'PHP'
            <?php
            use Illuminate\Database\Migrations\Migration;
            use Illuminate\Support\Facades\Schema;
            return new class extends Migration {
                public function up(): void { Schema::create('watched', fn ($table) => $table->id()); }
                public function down(): void { Schema::drop('watched'); }
            };
            PHP);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->directory);
        Schema::dropIfExists('migrations');
        Schema::dropIfExists('watched');
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('business_settings');

        parent::tearDown();
    }

    public function test_a_migration_from_the_shell_names_itself_and_its_database(): void
    {
        $this->migrate();
        $this->migrate('migrate:rollback');

        $lines = DB::table('audit_logs')->orderBy('id')->get();
        $this->assertSame(['migration.started', 'migration.taken_back'], $lines->pluck('action')->all());
        $this->assertSame('2027_12_01_100000_make_watched', $lines[0]->subject_id);
        $this->assertEquals(['database' => DB::connection()->getDatabaseName(), 'asked_from' => 'console'], json_decode($lines[0]->context, true));
        $this->assertNotNull($lines[0]->created_at);
    }

    public function test_the_administrator_whose_click_ran_it_is_on_the_line(): void
    {
        $administrator = (new Admin())->forceFill(['id' => 31, 'name' => 'Sara', 'admin_role_id' => 1]);
        $administrator->exists = true;
        $this->actingAs($administrator, 'admin');

        $this->migrate();

        $line = DB::table('audit_logs')->first();
        $this->assertSame(['admin', 31], [$line->actor_type, (int) $line->actor_id]);
    }

    public function test_a_trail_that_is_not_there_never_stops_a_migration(): void
    {
        Schema::drop('audit_logs');

        $this->assertSame(0, $this->migrate());
        $this->assertTrue(Schema::hasTable('watched'));
    }

    public function test_with_the_switch_on_an_unrecorded_migration_is_stopped_before_its_first_statement(): void
    {
        config(['gcc.migrations.only_rehearsed' => true]);

        try {
            $this->migrate();
            $this->fail('it ran');
        } catch (MigrationNotRehearsedException $refusal) {
            $this->assertStringContainsString('2027_12_01_100000_make_watched', $refusal->getMessage());
        }

        $this->assertFalse(Schema::hasTable('watched'));
        $this->assertSame(0, DB::table('migrations')->count());
        $this->assertSame(0, DB::table('audit_logs')->count(), 'what did not start is not written down as started');
    }

    public function test_going_back_is_never_refused(): void
    {
        $this->migrate();
        config(['gcc.migrations.only_rehearsed' => true]);

        $this->assertSame(0, $this->migrate('migrate:rollback'));
        $this->assertFalse(Schema::hasTable('watched'));
    }

    public function test_only_a_rehearsal_that_passed_counts(): void
    {
        $database = $this->directory . '/database';
        File::ensureDirectoryExists(dirname($database . '/' . RehearsalRecord::FILE));
        file_put_contents($database . '/' . RehearsalRecord::FILE, json_encode(['rehearsals' => [
            ['migration' => 'one_that_passed', 'result' => RehearsalRecord::PASSED],
            ['migration' => 'one_that_failed', 'result' => 'failed'],
            ['migration' => 'one_without_a_result'],
        ]]));
        $this->app->useDatabasePath($database);
        $record = new RehearsalRecord();

        $this->assertTrue($record->names('one_that_passed'));
        $this->assertFalse($record->names('one_that_failed'));
        $this->assertFalse($record->names('one_without_a_result'));
        $this->assertFalse($record->names('2027_12_01_100000_make_watched'));
    }

    public function test_the_screens_answer_with_words_and_not_with_an_error_page(): void
    {
        $this->buildBusinessSettings();
        $refusal = new MigrationNotRehearsedException(['2027_12_01_100000_make_watched']);
        $asked = Request::create('/admin', 'POST');
        $asked->headers->set('Accept', 'application/json');

        $this->assertSame(409, $refusal->render($asked)->getStatusCode());
        $this->assertStringContainsString('2027_12_01_100000_make_watched', $refusal->render($asked)->getData(true)['message']);
        $this->assertSame(302, $refusal->render(Request::create('/admin', 'POST'))->getStatusCode());
    }

    /** The update screen unpacks new code over the old before it migrates, so there the question has to come before the unpacking. */
    public function test_the_update_screen_asks_before_it_unpacks(): void
    {
        $source = (string) file_get_contents((new ReflectionClass(SoftwareUpdateController::class))->getFileName());

        $asks = strpos($source, 'refuseTheUnrehearsed(');
        $this->assertNotFalse($asks);
        $this->assertLessThan(strpos($source, '->extractTo('), $asks);
    }

    /** Every place of the application that runs migrations goes through the framework's command, which is what the watch listens to. */
    public function test_no_code_of_the_application_runs_a_migration_past_the_watch(): void
    {
        $callers = [];

        foreach (File::allFiles(app_path()) as $file) {
            if ($file->getExtension() === 'php' && preg_match("/Artisan::call\(\s*'migrate/", (string) file_get_contents($file->getPathname())) === 1) {
                $callers[] = $file->getPathname();
            }
        }

        $this->assertContains((new ReflectionClass(EnvironmentSettingsController::class))->getFileName(), $callers);
        $this->assertContains((new ReflectionClass(AddonService::class))->getFileName(), $callers);
        $this->assertTrue($this->app['events']->hasListeners(MigrationStarted::class));
        $this->assertSame([], array_filter($callers, static fn (string $path): bool => str_contains((string) file_get_contents($path), 'withoutEvents')));
    }

    /** The words of a screen are chosen by the settings table. */
    private function buildBusinessSettings(): void
    {
        Schema::dropIfExists('business_settings');
        Schema::create('business_settings', static function (Blueprint $table): void {
            $table->id();
            $table->string('type');
            $table->longText('value');
            $table->timestamps();
        });
    }

    private function migrate(string $command = 'migrate'): int
    {
        return Artisan::call($command, ['--path' => $this->directory, '--realpath' => true, '--force' => true]);
    }
}
