<?php

namespace Tests\Feature\Monitoring;

use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * A host whose settings or whose migrations were not laid with the code: no `config/monitoring.php`, no connection it names, none of the `monitoring_*` tables.
 * The schedule runs four commands of monitoring all the same, two of them every minute: each used to end in an exception, and the log grew by several errors
 * a minute.
 */
final class AHostWithoutAMonitoringStoreIsToldOnceTest extends TestCase
{
    private const COMMANDS = ['monitoring:check', 'monitoring:flush', 'monitoring:evaluate', 'monitoring:rollup'];

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        config(['monitoring' => null, 'database.connections.monitoring' => null]);
    }

    public function test_without_the_connection_every_command_ends_well_and_the_log_hears_of_it_once(): void
    {
        Log::shouldReceive('warning')->once()->withArgs(static fn (string $said): bool => str_contains($said, 'the database connection [monitoring]'));

        foreach ([...self::COMMANDS, ...self::COMMANDS] as $command) {
            $this->artisan($command)->expectsOutputToContain('Monitoring keeps nothing on this host')->assertSuccessful();
        }
    }

    /** «Noted on the timeline» was said where no note was kept, and the others ended in an exception. */
    public function test_what_a_person_types_is_not_said_to_be_kept_where_nothing_is(): void
    {
        foreach ([['monitoring:annotate', ['title' => 'A note']], ['monitoring:backup-recorded', []], ['monitoring:restore-tested', []], ['monitoring:deploy-recorded', []],
            ['monitoring:synthetic', ['action' => 'add', 'name' => 'Home page', 'url' => 'https://shop.test/']]] as [$command, $typed]) {
            $this->artisan($command, $typed)->expectsOutputToContain('Monitoring keeps nothing on this host')->doesntExpectOutputToContain('Noted')->assertFailed();
        }
    }

    public function test_a_connection_without_the_tables_is_said_by_the_name_of_the_table(): void
    {
        config(['monitoring.connection' => config('database.default')]);

        $this->artisan('monitoring:evaluate')->expectsOutputToContain('`monitoring_alert_rules`')->assertSuccessful();
        $this->artisan('monitoring:rollup')->expectsOutputToContain('`monitoring_request_buckets`')->assertSuccessful();
    }

    public function test_with_its_table_the_command_does_its_work_and_a_store_lost_later_is_said_again(): void
    {
        config(['monitoring.connection' => config('database.default')]);
        $this->artisan('monitoring:rollup');
        Schema::create('monitoring_request_buckets', static function (Blueprint $table): void {
            $table->id();
            $table->string('resolution');
            $table->timestamp('bucket_at');
        });

        $said = null;
        try {
            $this->withoutMockingConsoleOutput()->artisan('monitoring:rollup');
        } catch (QueryException $reached) {
            $said = $reached->getMessage();
        }
        $this->assertStringContainsString('monitoring_series', (string) $said, 'it went to work, and met the next table that is not there');
        Schema::drop('monitoring_request_buckets');
        Log::shouldReceive('warning')->once();
        $this->withoutMockingConsoleOutput()->artisan('monitoring:rollup');
    }
}
