<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;

/**
 * The whole suite runs on SQLite in shards, and this proves the shards are still the whole suite (M1-16).
 *
 * In run 877 (`47671416322`) both whole-suite jobs reached the `timeout 6600` of their step at 99 per cent with no failure in either log. phpunit
 * prints its failures at the END, so a killed run names nothing. The suite was cut in two, and in three on 2026-12-23, when the second half reached
 * the same bound (job 158548940819).
 *
 * What a cut can get wrong is a class that no shard runs, on no engine, with nothing to say so. So every test class of this repository is put
 * through the shards as the workflow writes them, and each must fall in exactly one.
 */
class CiTheSqliteSuiteSplitRunsEveryTestTest extends TestCase
{
    private const WORKFLOW = '.github/workflows/ci.yml';

    /** The job whose matrix the shards live in, spelled as the workflow's own key. */
    private const JOB = 'tests-sqlite';

    public function test_the_whole_suite_command_takes_its_flag_and_its_pattern_from_the_matrix(): void
    {
        $lines = $this->jobLines();

        $this->assertCount(1, preg_grep('/^\s*SHARD_PATTERN:\s*\$\{\{ matrix\.pattern \}\}\s*$/', $lines), 'the pattern of a shard is the one of its own matrix entry');

        $uses = array_values(array_filter($lines, fn (string $line): bool => str_contains($line, 'vendor/bin/phpunit') && str_contains($line, 'SHARD_PATTERN')));
        $this->assertCount(1, $uses, 'exactly one phpunit command may be sharded, and it is the whole-suite one');
        $this->assertStringContainsString('${{ matrix.select }} "$SHARD_PATTERN"', $uses[0], 'the shard flag and the pattern must both come from the matrix, never be typed again');
    }

    public function test_every_shard_of_the_matrix_is_given_a_flag_and_a_pattern(): void
    {
        $this->assertGreaterThan(1, count($this->shardNames()), 'a split of one shard is not a split');
        $this->assertSame($this->shardNames(), array_keys($this->shards()), 'a shard with no flag or no pattern would run another suite than its name says, or none');
    }

    public function test_every_test_class_of_the_repository_is_in_exactly_one_shard(): void
    {
        $classes = $this->testClassNames();
        $this->assertNotEmpty($classes, 'no test classes were found, so this guard proved nothing');

        $held = array_fill_keys(array_keys($this->shards()), 0);
        $misplaced = [];

        foreach ($classes as $class) {
            $in = $this->shardsThatRun(class: $class);
            count($in) === 1 ? $held[$in[0]]++ : $misplaced[] = $class . ': ' . (implode(', ', $in) ?: 'none');
        }

        $this->assertSame([], $misplaced, 'these classes run in no shard, or in more than one');

        // Not a balance assertion: test counts are not minutes, and the wall time is what the ceiling guard holds. A shard holding under a
        // twentieth of the classes buys nothing and costs a runner.
        foreach ($held as $shard => $count) {
            $this->assertGreaterThan(0.05, $count / count($classes), "the shard {$shard} holds {$count} of " . count($classes) . ' classes, which is not a split');
        }
    }

    /** A directory that nobody has made yet has its shard as well. */
    public function test_a_directory_added_tomorrow_is_in_exactly_one_shard(): void
    {
        foreach ([...range('A', 'Z'), 'Storefronts', 'Sales', 'Secure'] as $name) {
            $this->assertCount(1, $this->shardsThatRun(class: "Tests\\Feature\\{$name}\\AnyTest"), "tests/Feature/{$name}");
            $this->assertCount(1, $this->shardsThatRun(class: "Tests\\Unit\\{$name}\\AnyTest"), "tests/Unit/{$name}");
        }
    }

    public function test_the_root_re_run_is_confined_to_the_shard_whose_filter_holds_it(): void
    {
        $lines = $this->jobLines();

        $conditions = [];
        foreach ($lines as $index => $line) {
            if (!str_contains($line, 'tests/Unit/Deploy') || !str_contains($line, 'sudo')) {
                continue;
            }
            for ($back = $index; $back > 0 && $back > $index - 12; $back--) {
                if (preg_match('/^\s*if:\s*(.+?)\s*$/', $lines[$back], $match) === 1) {
                    $conditions[] = $match[1];
                    break;
                }
            }
        }

        $this->assertCount(1, $conditions, 'the root re-run of tests/Unit/Deploy must be one step with one `if:`');
        $this->assertStringContainsString('matrix.shard', $conditions[0], 'without a shard condition the root re-run happens on every shard, including one whose filter runs none of it');

        $shard = $this->shardTheRootReRunBelongsTo(condition: $conditions[0]);
        $this->assertNotNull($shard, 'the `if:` names no shard of the matrix: ' . $conditions[0]);

        $this->assertSame([$shard], $this->shardsThatRun(class: 'Tests\\Unit\\Deploy\\AnyTest'), 'the root re-run belongs to the shard that runs tests/Unit/Deploy');
    }

    // ---- reading the workflow ---------------------------------------------------------------------------------------

    /** @return list<string> the shard names of the matrix, in the order the workflow lists them */
    private function shardNames(): array
    {
        foreach ($this->jobLines() as $line) {
            if (preg_match('/^\s*shard:\s*\[(.+)\]\s*$/', $line, $match) === 1) {
                return array_map(fn (string $name): string => trim(trim($name), "'\""), explode(',', $match[1]));
            }
        }

        $this->fail('the job declares no shard axis');
    }

    /** @return array<string, array{select: string, pattern: string}> what the `include` entry of each shard gives it */
    private function shards(): array
    {
        $given = [];
        $shard = null;

        foreach ($this->jobLines() as $line) {
            if (preg_match('/^\s*- shard:\s*(.+?)\s*$/', $line, $match) === 1) {
                $shard = trim($match[1], "'\"");
            } elseif ($shard !== null && preg_match('/^\s*(select|pattern):\s*(.+?)\s*$/', $line, $match) === 1) {
                $given[$shard][$match[1]] = trim($match[2], "'\"");
            }
        }

        return array_filter($given, fn (array $entry): bool => isset($entry['select'], $entry['pattern']));
    }

    /** @return list<string> */
    private function shardsThatRun(string $class): array
    {
        return array_keys(array_filter($this->shards(), static function (array $shard) use ($class): bool {
            self::assertContains($shard['select'], ['--filter', '--exclude-filter']);

            return (preg_match($shard['pattern'], $class) === 1) === ($shard['select'] === '--filter');
        }));
    }

    private function shardTheRootReRunBelongsTo(string $condition): ?string
    {
        foreach ($this->shardNames() as $name) {
            if (str_contains($condition, $name)) {
                return $name;
            }
        }

        return null;
    }

    /** @return list<string> */
    private function jobLines(): array
    {
        $lines = file($this->repositoryRoot() . '/' . self::WORKFLOW, FILE_IGNORE_NEW_LINES);
        $this->assertIsArray($lines, 'the CI workflow could not be read');

        $inside = false;
        $block = [];
        foreach ($lines as $line) {
            if (preg_match('/^  ([a-z0-9-]+):\s*$/', $line, $match) === 1) {
                $inside = $match[1] === self::JOB;
                continue;
            }
            if ($inside) {
                $block[] = $line;
            }
        }

        $this->assertNotEmpty($block, 'the workflow has no ' . self::JOB . ' job');

        return $block;
    }

    /** @return list<string> every concrete test class under tests/, by its fully qualified name */
    private function testClassNames(): array
    {
        $classes = [];
        $directory = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->repositoryRoot() . '/tests'));

        foreach ($directory as $file) {
            if (!$file->isFile() || !str_ends_with((string) $file->getFilename(), 'Test.php')) {
                continue;
            }
            $source = (string) file_get_contents((string) $file->getPathname());
            if (preg_match('/^\s*(?:final\s+)?class\s+(\w+)/m', $source, $name) !== 1
                || preg_match('/^namespace\s+([^;]+);/m', $source, $namespace) !== 1) {
                continue;
            }
            $classes[] = trim($namespace[1]) . '\\' . $name[1];
        }

        return $classes;
    }

    private function repositoryRoot(): string
    {
        return dirname(__DIR__, 3);
    }
}
