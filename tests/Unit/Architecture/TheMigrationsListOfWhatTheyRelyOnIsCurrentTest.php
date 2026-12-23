<?php

namespace Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/**
 * `database/data/migrations/what-they-rely-on.json` is what its tool makes of the migrations of today (`m:860`).
 *
 * `gcc:migrations:rehearse` compares a copy of the real database with this list before it writes. A migration that is not on it would be
 * applied to tables nobody had compared.
 */
class TheMigrationsListOfWhatTheyRelyOnIsCurrentTest extends TestCase
{
    public function test_the_list_is_what_its_tool_makes_of_the_migrations(): void
    {
        $check = new Process([PHP_BINARY, 'docs/gcc/tools/build_migration_reliance.php', '--check'], dirname(__DIR__, 3));

        $this->assertSame(0, $check->run(), 'Run php docs/gcc/tools/build_migration_reliance.php and commit the list. ' . $check->getOutput() . $check->getErrorOutput());
    }
}
