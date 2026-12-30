<?php

namespace Tests\Feature\Migrations;

use App\Models\AuditLog;
use App\Services\Migrations\MomentsStayAsWritten;
use Illuminate\Database\Events\MigrationsEnded;
use Illuminate\Database\Events\NoPendingMigrations;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsAuditLogTable;
use Tests\TestCase;

/**
 * MySQL 5.7, and MariaDB before 10.10, make a `timestamp` that a migration leaves open renew itself at every change of its row. The ones that were left open are told to stay each time
 * somebody migrates, and no later migration may leave another open.
 */
class AMomentStaysAsItWasWrittenTest extends TestCase
{
    use BuildsAuditLogTable;

    /** The migrations of this day and later say what a moment is. */
    private const SINCE = '2027_03_31';

    private const WRITTEN = '2026-01-02 03:04:05';

    protected function tearDown(): void
    {
        $made = [...array_keys(MomentsStayAsWritten::MOMENTS), 'made_by_somebody_else', 'audit_logs'];
        Schema::withoutForeignKeyConstraints(static fn () => array_map(Schema::dropIfExists(...), $made));
        parent::tearDown();
    }

    public function test_every_moment_a_migration_left_open_is_told_to_stay_and_no_later_one_is_left_open(): void
    {
        $open = $this->momentsLeftOpen();

        $this->assertSame(MomentsStayAsWritten::MOMENTS, $open['before'], MomentsStayAsWritten::class . ' lists these moments.');
        $this->assertSame([], $open['after'], 'Say nullable() or useCurrent(), or use dateTime(): an older server makes such a moment renew itself.');
    }

    public function test_a_moment_that_renews_itself_is_told_to_stay_and_nothing_else_about_it_changes(): void
    {
        $this->onlyWhereAMomentCanRenewItself();
        $this->buildAuditLogTable();
        foreach (MomentsStayAsWritten::MOMENTS as $table => [$moment]) {
            $this->makeAsAnOlderServerDoes($table, $moment);
        }
        $this->assertNotSame($this->everyTableSays(self::WRITTEN), $this->momentsAfterAChange());

        foreach (MomentsStayAsWritten::MOMENTS as $table => [$moment]) {
            DB::table($table)->update([$moment => self::WRITTEN]);
        }
        event(new MigrationsEnded('up'));

        $this->assertSame($this->everyTableSays(self::WRITTEN), $this->momentsAfterAChange());
        foreach (MomentsStayAsWritten::MOMENTS as $table => [$moment]) {
            $column = collect(Schema::getColumns($table))->firstWhere('name', $moment);
            $this->assertSame(['timestamp', false, true], [$column['type'], $column['nullable'], Schema::hasIndex($table, [$moment])], "{$table}.{$moment}");
        }
        $line = AuditLog::query()->sole();
        $this->assertSame('migration.moments_told_to_stay', $line->action);
        $this->assertCount(count(MomentsStayAsWritten::MOMENTS), $line->context['moments']);
        $this->assertContains('visit_sessions.started_at', $line->context['moments']);

        DB::enableQueryLog();
        event(new MigrationsEnded('up'));
        $this->assertSame([], array_filter(array_column(DB::getQueryLog(), 'query'), static fn (string $query): bool => stripos(ltrim($query), 'select') !== 0));
    }

    public function test_a_database_that_came_with_its_dump_and_has_nothing_to_migrate_is_looked_at_as_well(): void
    {
        $this->onlyWhereAMomentCanRenewItself();
        $this->makeAsAnOlderServerDoes('visit_sessions', 'started_at');

        event(new NoPendingMigrations('up'));

        $this->assertFalse($this->renewsItself('visit_sessions'));
    }

    public function test_a_way_back_and_a_run_that_only_pretends_change_nothing(): void
    {
        $this->onlyWhereAMomentCanRenewItself();
        $this->makeAsAnOlderServerDoes('visit_sessions', 'started_at');

        event(new MigrationsEnded('down'));
        event(new NoPendingMigrations('down'));
        event(new MigrationsEnded('up', ['pretend' => true]));

        $this->assertTrue($this->renewsItself('visit_sessions'));
    }

    public function test_a_shell_that_only_pretends_changes_nothing_when_nothing_is_left_to_migrate(): void
    {
        $this->onlyWhereAMomentCanRenewItself();
        $this->makeAsAnOlderServerDoes('visit_sessions', 'started_at');
        $typed = $_SERVER['argv'] ?? [];

        try {
            $_SERVER['argv'] = ['artisan', 'migrate', '--force', '--pretend'];
            event(new NoPendingMigrations('up'));
        } finally {
            $_SERVER['argv'] = $typed;
        }

        $this->assertTrue($this->renewsItself('visit_sessions'));
    }

    public function test_a_moment_that_is_meant_to_renew_itself_is_left_alone(): void
    {
        $this->onlyWhereAMomentCanRenewItself();
        $this->makeAsAnOlderServerDoes('made_by_somebody_else', 'seen_at');

        event(new MigrationsEnded('up'));

        $this->assertTrue($this->renewsItself('made_by_somebody_else'));
    }

    private function onlyWhereAMomentCanRenewItself(): void
    {
        if (!in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->markTestSkipped('Only MySQL and MariaDB let a moment renew itself.');
        }
    }

    private function makeAsAnOlderServerDoes(string $table, string $moment): void
    {
        Schema::withoutForeignKeyConstraints(static fn () => Schema::dropIfExists($table));
        Schema::create($table, static function (Blueprint $blueprint) use ($moment): void {
            $blueprint->id();
            $blueprint->timestamp($moment)->useCurrent()->useCurrentOnUpdate()->index();
            $blueprint->unsignedInteger('counted')->default(0);
        });
        DB::table($table)->insert([$moment => self::WRITTEN]);
    }

    private function renewsItself(string $table): bool
    {
        return stripos(((array) DB::selectOne("SHOW CREATE TABLE `{$table}`"))['Create Table'], 'ON UPDATE') !== false;
    }

    /** @return array<string, string> table => its moment, after something else in the row was changed */
    private function momentsAfterAChange(): array
    {
        $now = [];
        foreach (MomentsStayAsWritten::MOMENTS as $table => [$moment]) {
            DB::table($table)->update(['counted' => DB::raw('counted + 1')]);
            $now[$table] = DB::table($table)->value($moment);
        }

        return $now;
    }

    /** @return array<string, string> */
    private function everyTableSays(string $moment): array
    {
        return array_map(static fn (): string => $moment, MomentsStayAsWritten::MOMENTS);
    }

    /** @return array{before: array<string, list<string>>, after: array<string, list<string>>} table => the moments whose migration says neither that they may be empty nor what they are otherwise */
    private function momentsLeftOpen(): array
    {
        $open = ['before' => [], 'after' => []];
        foreach (['database/migrations', 'database/installation-tables', 'Modules/*/database/migrations', 'Modules/*/Database/Migrations'] as $folder) {
            foreach (glob(base_path("{$folder}/*.php")) as $file) {
                $code = file_get_contents($file);
                $itsOwn = preg_match("/const TABLE = '(\w+)'/", $code, $found) === 1 ? $found[1] : '';
                $table = '';
                preg_match_all("/(?:create|table)\(\s*(?:'(\w+)'|self::TABLE)|->timestamp(?:Tz)?\((?:'(\w+)')?[^;]*;/", $code, $steps, PREG_SET_ORDER);
                foreach ($steps as $step) {
                    if (!str_starts_with($step[0], '->')) {
                        $table = ($step[1] ?? '') ?: $itsOwn;
                    } elseif (preg_match('/nullable\(\)|useCurrent\(\)|default\(/', $step[0]) !== 1) {
                        $open[strcmp(basename($file), self::SINCE) < 0 ? 'before' : 'after'][$table][] = $step[2] ?? $step[0];
                    }
                }
            }
        }
        ksort($open['before']);

        return $open;
    }
}
