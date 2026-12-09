<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * `scripts/ci/gate-chunks.txt` names every test directory exactly once, so the chunked gate cannot run and prove less than it claims.
 *
 * `scripts/ci/gate-in-chunks.sh` is the only runner in this repository able to finish the whole suite: one process could not, and was
 * killed by its own timeout at about 78% twice, with one `F` seen and never named. It therefore refuses to start unless that list covers
 * every immediate child of `tests/Unit` and `tests/Feature` exactly once -- the script's own header says a gate that silently skips a
 * directory is the failure mode the exercise exists to end.
 *
 * The guard worked and the list did not. Five directories were added after the list was written -- `CustomerApi`, `Migrations`, `Money`,
 * `SellerV3`, `Theme` -- and the runner refused for a whole round, exit 2, at the moment it was wanted: a whole-suite run in one process
 * had reached 4.1 GB of memory at 33% of 26,694 tests and was on course to exhaust the machine.
 *
 * A refusal nobody meets is not a guard, so the same question is asked here, where every CI run asks it. This is the drift the script
 * could only catch when somebody ran it, and the drift is of the kind that happens by adding a directory and nothing else -- so the test
 * that catches it has to be the one that runs on its own.
 *
 * This says nothing about the GitHub workflow, which does not use this file: its SQLite job splits the suite with `--filter` on
 * `/^Tests.Feature.(Storefront|Security|SalesChannels)/` and `--exclude-filter` on the same pattern, two halves that cover everything by
 * construction, and its MySQL jobs name their paths. See {@see CiNoJobIsCancelledByItsOwnCeilingTest} for what is asserted about those.
 */
class TheChunkedGateCoversEveryTestDirectoryTest extends TestCase
{
    private const CHUNK_FILE = 'scripts/ci/gate-chunks.txt';

    private const RUNNER = 'scripts/ci/gate-in-chunks.sh';

    /** The two trees the runner checks coverage of, and nothing else: `tests/Support` holds no tests and is not a chunk's business. */
    public static function theTreesTheGateMustCover(): array
    {
        return ['tests/Unit' => ['tests/Unit'], 'tests/Feature' => ['tests/Feature']];
    }

    #[DataProvider('theTreesTheGateMustCover')]
    public function test_every_immediate_child_directory_is_in_exactly_one_chunk(string $tree): void
    {
        $covered = $this->pathsTheChunksName();

        foreach ($this->childrenPhpunitWouldCollectIn($tree) as $child) {
            $this->assertSame(
                1,
                $this->timesCovered($child, $covered),
                $child . ' is covered by ' . $this->timesCovered($child, $covered) . ' paths of ' . self::CHUNK_FILE
                . ', not one. The runner refuses to start until every one is exactly one, so the whole-suite gate cannot be run at all',
            );
        }
    }

    /** A chunk naming a path that is not there would be a green chunk that ran nothing; the runner treats it as a failure, so neither. */
    public function test_every_path_the_chunks_name_exists(): void
    {
        foreach ($this->pathsTheChunksName() as $path) {
            $this->assertFileExists(base_path($path), $path . ' is named by a chunk and is not in the tree');
        }
    }

    public function test_every_chunk_has_a_name_and_at_least_one_path(): void
    {
        foreach ($this->chunkLines() as $line) {
            $parts = preg_split('/\t+/', $line);

            $this->assertGreaterThanOrEqual(2, count($parts), 'a chunk line needs a name and paths separated by a tab: ' . $line);
            $this->assertNotSame('', trim($parts[0]), 'a chunk with no name cannot be selected with --only: ' . $line);
            $this->assertNotSame('', trim(implode(' ', array_slice($parts, 1))), 'the chunk "' . $parts[0] . '" names no path');
        }
    }

    /** The runner is what makes this file mean anything, and it is the file the chunk list's header points a reader at. */
    public function test_the_runner_this_list_is_read_by_is_in_the_tree_and_executable(): void
    {
        $this->assertFileExists(base_path(self::RUNNER));
        $this->assertTrue(is_executable(base_path(self::RUNNER)), self::RUNNER . ' is not executable, so the gate cannot be run');
        $this->assertStringContainsString(
            self::CHUNK_FILE,
            (string) file_get_contents(base_path(self::RUNNER)),
            'the runner does not read ' . self::CHUNK_FILE . ', so this test is asserting about a file nothing uses',
        );
    }

    /**
     * How many chunk paths cover this child, counted exactly as `coverage_report()` in the runner counts it: the path IS the child, the
     * child is UNDER the path (so the single `unit` chunk covers every directory of `tests/Unit`), or the path is INSIDE the child (so a
     * chunk naming one file of a directory counts as covering that directory, and naming both the directory and one of its files is a
     * double, which the runner refuses as firmly as a gap).
     *
     * @param list<string> $covered
     */
    private function timesCovered(string $child, array $covered): int
    {
        return count(array_filter($covered, static fn (string $path): bool => $path === $child
            || str_starts_with($child, $path . '/')
            || str_starts_with($path, $child . '/')));
    }

    /** @return list<string> */
    private function pathsTheChunksName(): array
    {
        $paths = [];
        foreach ($this->chunkLines() as $line) {
            $parts = preg_split('/\t+/', $line);
            foreach (preg_split('/\s+/', trim(implode(' ', array_slice($parts, 1)))) as $path) {
                if ($path !== '') {
                    $paths[] = $path;
                }
            }
        }

        return $paths;
    }

    /** @return list<string> */
    private function chunkLines(): array
    {
        $lines = file(base_path(self::CHUNK_FILE), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

        $this->assertNotFalse($lines, self::CHUNK_FILE . ' cannot be read');

        return array_values(array_filter(
            array_map('rtrim', $lines),
            static fn (string $line): bool => $line !== '' && !str_starts_with(ltrim($line), '#'),
        ));
    }

    /**
     * The immediate children of a tree that phpunit would actually collect: every directory, and a file only when it is named `*Test.php`.
     * A helper base class sitting beside the tests (`tests/Feature/OrderPipelineTestCase.php`) is not a test, and owning it would prove
     * nothing -- the runner skips those for the same reason.
     *
     * @return list<string>
     */
    private function childrenPhpunitWouldCollectIn(string $tree): array
    {
        $children = [];
        foreach ((array) scandir(base_path($tree)) as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $child = $tree . '/' . $entry;
            if (is_dir(base_path($child)) || str_ends_with($entry, 'Test.php')) {
                $children[] = $child;
            }
        }

        $this->assertNotEmpty($children, $tree . ' has no children phpunit would collect, so this test is asserting nothing');

        return $children;
    }
}
