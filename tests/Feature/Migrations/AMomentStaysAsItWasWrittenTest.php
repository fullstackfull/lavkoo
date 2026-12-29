<?php

namespace Tests\Feature\Migrations;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use ReflectionClass;
use Tests\TestCase;

/**
 * MySQL 5.7, and MariaDB before 10.10, make a `timestamp` that a migration leaves open renew itself at every change of its row. The ones that were left open are told to stay by one
 * migration, and no later one may leave another open.
 */
class AMomentStaysAsItWasWrittenTest extends TestCase
{
    private const MIGRATION = '2027_03_31_100000_let_a_moment_stay_as_it_was_written.php';

    private const WRITTEN = '2026-01-02 03:04:05';

    protected function tearDown(): void
    {
        Schema::withoutForeignKeyConstraints(fn () => array_map(Schema::dropIfExists(...), [...array_keys($this->listed()), 'made_by_somebody_else']));
        parent::tearDown();
    }

    public function test_every_moment_a_migration_left_open_is_told_to_stay_and_no_later_one_is_left_open(): void
    {
        $open = $this->momentsLeftOpen();

        $this->assertSame($this->listed(), $open['before'], 'The migration ' . self::MIGRATION . ' lists these moments.');
        $this->assertSame([], $open['after'], 'Say nullable() or useCurrent(), or use dateTime(): an older server makes such a moment renew itself.');
    }

    public function test_a_moment_that_renews_itself_is_told_to_stay_and_nothing_else_about_it_changes(): void
    {
        $this->onlyWhereAMomentCanRenewItself();
        foreach ($this->listed() as $table => $moments) {
            $this->makeAsAnOlderServerDoes($table, $moments[0]);
        }
        $this->assertNotSame($this->listedAs(self::WRITTEN), $this->momentsAfterAChange());

        foreach ($this->listed() as $table => [$moment]) {
            DB::table($table)->update([$moment => self::WRITTEN]);
        }
        $this->runTheMigration();

        $this->assertSame($this->listedAs(self::WRITTEN), $this->momentsAfterAChange());
        foreach ($this->listed() as $table => [$moment]) {
            $column = collect(Schema::getColumns($table))->firstWhere('name', $moment);
            $this->assertSame(['timestamp', false, true], [$column['type'], $column['nullable'], Schema::hasIndex($table, [$moment])], "{$table}.{$moment}");
        }

        DB::enableQueryLog();
        $this->runTheMigration();
        $this->assertSame([], array_filter(array_column(DB::getQueryLog(), 'query'), static fn (string $query): bool => stripos(ltrim($query), 'select') !== 0));
    }

    public function test_a_moment_that_is_meant_to_renew_itself_is_left_alone(): void
    {
        $this->onlyWhereAMomentCanRenewItself();
        $this->makeAsAnOlderServerDoes('made_by_somebody_else', 'seen_at');

        $this->runTheMigration();
        DB::table('made_by_somebody_else')->update(['counted' => 1]);

        $this->assertNotSame(self::WRITTEN, DB::table('made_by_somebody_else')->value('seen_at'));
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

    /** @return array<string, string> table => its moment, after something else in the row was changed */
    private function momentsAfterAChange(): array
    {
        $now = [];
        foreach ($this->listed() as $table => [$moment]) {
            DB::table($table)->update(['counted' => DB::raw('counted + 1')]);
            $now[$table] = DB::table($table)->value($moment);
        }

        return $now;
    }

    /** @return array<string, string> */
    private function listedAs(string $moment): array
    {
        return array_map(static fn (): string => $moment, $this->listed());
    }

    /** @return array<string, list<string>> table => its moments, as the migration names them */
    private function listed(): array
    {
        return (new ReflectionClass($this->migration()))->getConstant('MOMENTS');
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
                        $open[strcmp(basename($file), self::MIGRATION) < 0 ? 'before' : 'after'][$table][] = $step[2] ?? $step[0];
                    }
                }
            }
        }
        ksort($open['before']);

        return $open;
    }

    private function runTheMigration(): void
    {
        $this->migration()->up();
    }

    private function migration(): object
    {
        return require database_path('migrations/' . self::MIGRATION);
    }
}
