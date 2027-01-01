<?php

namespace Tests\Feature\PaymentEngine;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\Payments\BuildsPaymentEngineWorld;
use Tests\TestCase;

/** A migration of the payments stops after each of its statements in turn. Run again, it must leave the same tables, columns and keys as one that never stopped. */
class AMigrationThatStoppedHalfWayRunsAgainTest extends TestCase
{
    use BuildsPaymentEngineWorld;

    /** How many more statements that change the database may pass. Null while nothing is watched. */
    private ?int $left = null;

    private int $passed = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildThePaymentEngineWorld();
        DB::connection()->beforeExecuting(function (string $query): void {
            if ($this->left === null || !preg_match('/^\s*(create|alter|drop|rename|insert|update|delete)\b/i', $query)) {
                return;
            }
            if ($this->left-- === 0) {
                throw new RuntimeException('The server went away.');
            }
            $this->passed++;
        });
    }

    protected function tearDown(): void
    {
        $this->left = null;
        array_map(Schema::dropIfExists(...), array_merge(...array_map(self::tablesOf(...), self::files())));
        $this->dropThePaymentEngineWorld();

        parent::tearDown();
    }

    #[DataProvider('migrationsThatMakeTables')]
    public function test_it_leaves_what_one_that_never_stopped_leaves(string $migration): void
    {
        $tables = self::tablesOf($migration);
        $file = database_path('migrations/' . $migration);

        $this->runFromNothing(file: $file, tables: $tables, statements: PHP_INT_MAX);
        $whole = $this->shapeOf($tables);
        $statements = $this->passed;
        self::assertGreaterThan(0, $statements);

        for ($stop = 1; $stop < $statements; $stop++) {
            $this->runFromNothing(file: $file, tables: $tables, statements: $stop);
            (require $file)->up();

            self::assertSame($whole, $this->shapeOf($tables), "{$migration} stopped after {$stop} of {$statements} statements");
        }
    }

    #[DataProvider('migrationsThatAddToTables')]
    public function test_so_does_one_that_adds_to_tables_that_are_there(string $migration): void
    {
        foreach (self::files() as $file) {
            (require database_path('migrations/' . $file))->up();
        }
        $tables = array_values(array_filter([
            ...array_merge(...array_map(self::tablesOf(...), self::files())),
            'payment_gateway_accounts', 'payment_routing_rules', 'gateway_confirmations', 'checkout_holds', 'payment_requests',
        ], Schema::hasTable(...)));
        $file = database_path('migrations/' . $migration);
        $whole = $this->shapeOf($tables);

        $stop = 0;
        do {
            (require $file)->down();
            $this->runUntil(file: $file, statements: ++$stop);
            $wasStopped = $this->passed === $stop;
            (require $file)->up();

            self::assertEqualsCanonicalizing($this->inNoOrder($whole), $this->inNoOrder($this->shapeOf($tables)), "{$migration} stopped after {$stop} statements");
        } while ($wasStopped);
        self::assertGreaterThan(1, $stop);
    }

    public function test_a_table_that_is_not_finished_and_holds_rows_is_said_and_left(): void
    {
        Schema::table('payment_gateway_stops', static fn ($table) => $table->dropIndex('pgs_gateway_lifted'));
        DB::table('payment_gateway_stops')->insert(['gateway' => 'a_gateway', 'reason' => 'a reason', 'created_at' => now(), 'updated_at' => now()]);

        try {
            (require database_path('migrations/2027_08_01_100200_create_the_settings_of_payment_gateways.php'))->up();
            self::fail('The migration went on over an unfinished table.');
        } catch (RuntimeException $said) {
            self::assertStringContainsString('payment_gateway_stops', $said->getMessage());
        }

        self::assertSame(1, DB::table('payment_gateway_stops')->count());
    }

    /** @return array<string, array{string}> */
    public static function migrationsThatMakeTables(): array
    {
        $making = array_filter(self::files(), static fn (string $migration): bool => self::tablesOf($migration) !== []);

        return array_combine($making, array_map(static fn (string $migration): array => [$migration], $making));
    }

    /** @return array<string, array{string}> */
    public static function migrationsThatAddToTables(): array
    {
        $adding = array_filter(self::files(), static fn (string $migration): bool => self::tablesOf($migration) === []);

        return array_combine($adding, array_map(static fn (string $migration): array => [$migration], $adding));
    }

    /** @param list<string> $tables */
    private function runFromNothing(string $file, array $tables, int $statements): void
    {
        array_map(Schema::dropIfExists(...), $tables);
        $this->runUntil(file: $file, statements: $statements);
    }

    /** A column that was taken away and added again stands at another place in its table. @param list<array> $shape @return list<string> */
    private function inNoOrder(array $shape): array
    {
        return array_merge(...array_map(static fn (array $table): array => array_map(
            static fn (array $part): string => $table[0] . ' ' . json_encode($part),
            [...$table[1], ...$table[2]],
        ), $shape));
    }

    private function runUntil(string $file, int $statements): void
    {
        [$this->left, $this->passed] = [$statements, 0];
        try {
            (require $file)->up();
        } catch (RuntimeException $stopped) {
            self::assertStringContainsString('The server went away.', $stopped->getMessage());
        } finally {
            $this->left = null;
        }
    }

    /** @param list<string> $tables @return array<string, mixed> */
    private function shapeOf(array $tables): array
    {
        return array_map(static fn (string $table): array => [
            $table, Schema::getColumns($table), collect(Schema::getIndexes($table))->sortBy('name')->values()->all(),
        ], $tables);
    }

    /** @return list<string> */
    private static function files(): array
    {
        return array_map(basename(...), glob(dirname(__DIR__, 3) . '/database/migrations/2027_08_*.php'));
    }

    /** @return list<string> */
    private static function tablesOf(string $migration): array
    {
        $source = file_get_contents(dirname(__DIR__, 3) . '/database/migrations/' . $migration);
        preg_match_all("/Schema::create\((?:self::(\w+)|'(\w+)')/", $source, $made, PREG_SET_ORDER);

        return array_map(static function (array $name) use ($source): string {
            if ($name[1] === '') {
                return $name[2];
            }
            preg_match("/const (?:string )?{$name[1]} = '(\w+)'/", $source, $value);

            return $value[1];
        }, $made);
    }
}
