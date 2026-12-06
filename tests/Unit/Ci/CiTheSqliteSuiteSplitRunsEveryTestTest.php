<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;

/**
 * The whole suite runs on SQLite in TWO shards, and this proves the two are still the whole suite (M1-16).
 *
 * ## Why the split exists
 *
 * In run 877 (`47671416322`, head `c6bfa487`, the merge head of pull request 219) both whole-suite SQLite jobs reached the
 * `timeout 6600` the step gives them, at **25,016 of 25,263 tests — 99 per cent** — with no failure anywhere in either log.
 * The bound reported, which is what it is for, but the head still got no answer from SQLite: phpunit prints its failure list at
 * the END, so a killed run names nothing and a slow suite is indistinguishable from a broken one. The workflow's own comment on
 * that step names the two answers, and this is the one it names first: split the suite.
 *
 * ## Why complementary filters rather than two lists
 *
 * The shards are one `--filter` of `SHARD_PATTERN` and one `--exclude-filter` of the SAME pattern. That makes the partition a
 * property of the construction and not of anybody's bookkeeping: every test is in exactly one shard, and a test file added
 * tomorrow is in the second one without being listed anywhere. Two independent lists — "storefront here, the rest there" — is the
 * mistake this avoids, and the sales-channel split's own guard records it: a class matching neither list runs nowhere, on no
 * engine, and nothing says so. A test that never runs is worse than a test that fails.
 *
 * So what can still go wrong is narrow, and it is what this file watches: somebody edits ONE shard's pattern, or replaces
 * `--exclude-filter` with a second `--filter`, and the two stop being complements. Either leaves part of the suite unrun.
 *
 * ## What is asserted
 *
 *  - exactly one pattern is declared, in `env`, and both shards are given that same `$SHARD_PATTERN` and nothing else;
 *  - one shard selects with `--filter` and the other with `--exclude-filter`, so they are complements;
 *  - the pattern actually cuts the suite in two: it matches at least one of this repository's test classes and leaves at least
 *    one out, so neither shard is empty and neither is the whole thing (a pattern matching everything would make one shard the
 *    old job again and the other a job that runs nothing and passes);
 *  - the root re-run of `tests/Unit/Deploy` is confined to the shard whose filter actually holds it, so it runs once and not on a
 *    shard its own filter has emptied.
 */
class CiTheSqliteSuiteSplitRunsEveryTestTest extends TestCase
{
    private const WORKFLOW = '.github/workflows/ci.yml';

    /** The job whose matrix the shards live in, spelled as the workflow's own key. */
    private const JOB = 'tests-sqlite';

    public function test_one_pattern_is_declared_and_both_shards_read_that_same_one(): void
    {
        $lines = $this->jobLines();

        $declared = [];
        foreach ($lines as $line) {
            if (preg_match('/^\s*SHARD_PATTERN:\s*(.+?)\s*$/', $line, $match) === 1) {
                $declared[] = trim($match[1], "'\"");
            }
        }

        $this->assertCount(1, $declared, 'the shards must read ONE pattern: two declarations are two patterns to keep in step');
        $this->assertNotSame('', $declared[0], 'the shard pattern is empty, so one shard would run the whole suite and the other none');

        $uses = array_values(array_filter($lines, fn (string $line): bool => str_contains($line, 'vendor/bin/phpunit') && str_contains($line, 'SHARD_PATTERN')));
        $this->assertCount(1, $uses, 'exactly one phpunit command may be sharded, and it is the whole-suite one');
        $this->assertStringContainsString('${{ matrix.select }} "$SHARD_PATTERN"', $uses[0], 'the shard flag and the pattern must both come from the matrix and the env, never be typed again');
    }

    public function test_the_two_shards_are_complements_of_each_other(): void
    {
        $flags = $this->shardFlags();

        $this->assertSame(
            ['--exclude-filter', '--filter'],
            $this->sorted($flags),
            "The two shards must be one --filter and one --exclude-filter of the same pattern. Found: " . implode(', ', $flags)
                . "\n\nTwo --filters leave everything the two patterns miss unrun; two --exclude-filters run most tests twice.",
        );
    }

    public function test_every_shard_of_the_matrix_is_given_a_flag(): void
    {
        $shards = $this->shardNames();
        $this->assertGreaterThan(1, count($shards), 'a split of one shard is not a split');
        $this->assertCount(
            count($shards),
            $this->shardFlags(),
            'a shard with no `select` would run `vendor/bin/phpunit "$SHARD_PATTERN"`, which phpunit reads as a FILE and refuses',
        );
    }

    /**
     * The pattern against this repository's own test classes. It must cut: a pattern that matches none leaves one shard empty and the
     * other the whole suite that timed out, and a pattern that matches all does the same the other way round.
     */
    public function test_the_pattern_cuts_this_repositorys_tests_into_two_non_empty_sides(): void
    {
        $pattern = $this->shardPattern();
        $classes = $this->testClassNames();

        $this->assertNotEmpty($classes, 'no test classes were found, so this guard proved nothing');

        $inside = array_values(array_filter($classes, fn (string $class): bool => preg_match($pattern, $class) === 1));
        $outside = array_values(array_filter($classes, fn (string $class): bool => preg_match($pattern, $class) !== 1));

        $this->assertNotEmpty($inside, 'the pattern ' . $pattern . ' matches no test class, so the first shard would run nothing and pass');
        $this->assertNotEmpty($outside, 'the pattern ' . $pattern . ' matches every test class, so the second shard would run nothing and the first would be the job that timed out');

        // Not a balance assertion -- test counts are not minutes and the wall time is what the ceiling guard holds. This only refuses a
        // cut so lopsided that it is not a split: a shard holding under a twentieth of the classes buys nothing and costs a runner.
        $share = count($inside) / count($classes);
        $this->assertGreaterThan(0.05, $share, 'the first shard holds ' . round($share * 100) . '% of the test classes, which is not a split');
        $this->assertLessThan(0.95, $share, 'the first shard holds ' . round($share * 100) . '% of the test classes, which is not a split');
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

        $flag = $this->shardFlags()[$shard] ?? null;
        $this->assertSame(
            '--exclude-filter',
            $flag,
            'tests/Unit/Deploy is not matched by the shard pattern, so the root re-run belongs to the --exclude-filter shard; it is pinned to ' . $shard,
        );
        $this->assertSame(0, preg_match($this->shardPattern(), 'Tests\\Unit\\Deploy\\AnyTest'), 'the pattern now matches tests/Unit/Deploy, so the assertion above is pinned to the wrong shard');
    }

    // ---- reading the workflow ---------------------------------------------------------------------------------------

    private function shardPattern(): string
    {
        foreach ($this->jobLines() as $line) {
            if (preg_match('/^\s*SHARD_PATTERN:\s*(.+?)\s*$/', $line, $match) === 1) {
                return trim($match[1], "'\"");
            }
        }

        $this->fail('the job declares no SHARD_PATTERN');
    }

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

    /** @return array<string, string> shard name => the flag its `include` entry gives it */
    private function shardFlags(): array
    {
        $flags = [];
        $shard = null;
        foreach ($this->jobLines() as $line) {
            if (preg_match('/^\s*- shard:\s*(.+?)\s*$/', $line, $match) === 1) {
                $shard = trim($match[1], "'\"");
            }
            if ($shard !== null && preg_match('/^\s*select:\s*(.+?)\s*$/', $line, $match) === 1) {
                $flags[$shard] = trim($match[1], "'\"");
                $shard = null;
            }
        }

        return $flags;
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

    /** @param array<string, string> $flags @return list<string> */
    private function sorted(array $flags): array
    {
        $values = array_values($flags);
        sort($values);

        return $values;
    }

    private function repositoryRoot(): string
    {
        return dirname(__DIR__, 3);
    }
}
