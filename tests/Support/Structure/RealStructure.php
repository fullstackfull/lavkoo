<?php

namespace Tests\Support\Structure;

use Illuminate\Container\Container;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Runs a test over the tables of a real database instead of the ones it would build itself, when `TEST_OVER_STRUCTURE_FILE` names its structure.
 *
 * Without the variable nothing here happens. With it, `Tests\TestCase` calls `lay()` at the one place that empties the throwaway database, so
 * every refusal that guards that step guards this one. The tests still build their world, and what they would create, drop or alter of a table
 * the structure HAS is left undone ({@see BlueprintOverARealStructure}): they add rows and never change a real table. A migration still does
 * its work, since that is what is being proved of it.
 */
final class RealStructure
{
    public const VARIABLE = 'TEST_OVER_STRUCTURE_FILE';

    /** @var list<string>|null the tables of the structure this test runs over; null when it runs over none */
    private static ?array $tables = null;

    /** @var array<string, true> tables a test made because the structure has none of that name */
    private static array $builtByATest = [];

    public static function isAsked(): bool
    {
        return self::path() !== '';
    }

    public static function lay(): void
    {
        self::$tables = null;
        if (!self::isAsked()) {
            return;
        }

        $structure = self::file();
        $structure->buildIn(DB::connection());
        self::$tables = $structure->names();
        Container::getInstance()->bind(
            Blueprint::class,
            static fn (Container $container, array $with): Blueprint => new BlueprintOverARealStructure($with['connection'], $with['table'], $with['callback'] ?? null),
        );
    }

    public static function refuseWithoutARealEngine(): never
    {
        throw new RuntimeException(self::VARIABLE . ' names a structure, and this run has no MySQL or MariaDB to lay it in. Use phpunit.mysql.xml with a throwaway database.');
    }

    public static function has(string $table): bool
    {
        return self::$tables !== null && in_array($table, self::$tables, true);
    }

    /** A test whose subject is a table in ANOTHER shape than the real one: from here on it makes, changes and drops that table itself. */
    public static function leaveToTheTest(string $table): void
    {
        if (self::$tables !== null) {
            self::$tables = array_values(array_diff(self::$tables, [$table]));
        }
    }

    public static function isInForce(): bool
    {
        return self::$tables !== null;
    }

    /** A table the tests rely on and the real structure does not have is a finding of its own; it is named once at the end of the run. */
    public static function wasBuiltByATest(string $table): void
    {
        if (self::$builtByATest === []) {
            register_shutdown_function(static function (): void {
                fwrite(STDERR, "\nTables a test built because the structure has none of that name: " . implode(', ', array_keys(self::$builtByATest)) . "\n");
            });
        }
        self::$builtByATest[$table] = true;
    }

    private static function path(): string
    {
        return (string) getenv(self::VARIABLE);
    }

    private static function file(): StructureFile
    {
        static $read = [];

        return $read[self::path()] ??= StructureFile::read(self::path());
    }
}
