<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;

/**
 * Nothing a closed, unmerged pull request added has silently left the tree -- the owner's first standing requirement, made checkable.
 *
 * 144 pull requests of this repository were closed without being merged: their work was carried into a later branch instead, round by
 * round, and the branches were left where they were. The audit of 2026-12-04 measured 834 of 834 added files present on the integration
 * head and reported the FIGURE. It did not record the list, so nobody could repeat the measurement and nothing could notice a recovered
 * file leaving the tree afterwards -- the same defect this programme's own citation check exists to prevent, one level up.
 *
 * `docs/gcc/closed-pull-request-files.json` is that list -- **1,303 paths over 125 pull requests, every one of them in the tree and not
 * empty, 2026-12-08** -- collected by `docs/gcc/tools/collect_closed_pull_request_files.php` (which needs
 * `gh` and network, so it runs by hand and never in CI). This guard reads it in every job: every recorded path must be in the tree and
 * must not be empty.
 *
 * A path deliberately removed since is not a failure to work around. It is moved into `absent` with the reason, where this guard then
 * requires it to STAY absent -- so a file that comes back is noticed too, and the reason has to be written down either way.
 *
 * What is NOT claimed: that a file's CONTENT is what the closed pull request wrote. A file can be present and rewritten since, which is
 * ordinary development, and this says nothing about it. The claim is the one a guard can keep.
 */
class NoWorkOfAClosedPullRequestHasLeftTheTreeTest extends TestCase
{
    private const RECORD = 'docs/gcc/closed-pull-request-files.json';

    /** Collected 2026-12-08: 1,303 paths over 125 pull requests. Floors, not equalities -- the list grows as branches are closed. */
    private const PATHS_COLLECTED = 1303;

    private const PULL_REQUESTS_COLLECTED = 125;

    public function test_every_file_a_closed_pull_request_added_is_still_in_the_tree_and_not_empty(): void
    {
        $gone = [];
        $emptied = [];

        foreach ($this->record()['files'] as $path => $pulls) {
            $read = $this->repositoryRoot() . '/' . $path;

            if (!file_exists($read)) {
                $gone[] = $path . ' (added by #' . implode(', #', (array) $pulls) . ')';

                continue;
            }

            if (filesize($read) === 0) {
                $emptied[] = $path;
            }
        }

        $this->assertSame(
            [],
            $gone,
            "Work a closed pull request added is no longer in the tree. Either restore it, or record it under `absent` with the reason:\n  "
                . implode("\n  ", $gone),
        );
        $this->assertSame([], $emptied, "These files a closed pull request added are empty:\n  " . implode("\n  ", $emptied));
    }

    /**
     * And the list is still a list. A record emptied of its paths passes the case above by having nothing to check, so the floors are
     * asserted too -- the same reason the citation check asserts its own count. A path moved into `absent` is still recorded, with its
     * reason, so the two halves together hold what was collected.
     */
    public function test_the_record_still_holds_what_was_collected(): void
    {
        $record = $this->record();

        $this->assertGreaterThanOrEqual(
            self::PATHS_COLLECTED,
            count($record['files']) + count((array) ($record['absent'] ?? [])),
            'fewer paths are recorded than the ' . self::PATHS_COLLECTED . ' collected on 2026-12-08: a shorter list checks less',
        );

        $pulls = array_unique(array_merge(...array_values(array_map(static fn ($numbers): array => (array) $numbers, $record['files']))));

        $this->assertGreaterThanOrEqual(
            self::PULL_REQUESTS_COLLECTED,
            count($pulls),
            'the recorded paths name fewer pull requests than the ' . self::PULL_REQUESTS_COLLECTED . ' of 2026-12-08',
        );

        foreach ($record['files'] as $path => $numbers) {
            $this->assertNotEmpty((array) $numbers, $path . ' is recorded without the pull request that added it');

            foreach ((array) $numbers as $number) {
                $this->assertGreaterThan(0, (int) $number, $path . ' names ' . var_export($number, true) . ' as a pull request');
            }
        }
    }

    /**
     * An excused path has to stay excused, and say why. Without this half, `absent` would be a place to put anything inconvenient: a file
     * that returns would sit in both worlds at once, recorded as deliberately gone while being in the tree.
     */
    public function test_a_path_excused_as_deliberately_removed_stays_removed_and_carries_its_reason(): void
    {
        foreach ((array) ($this->record()['absent'] ?? []) as $path => $why) {
            $this->assertFileDoesNotExist(
                $this->repositoryRoot() . '/' . $path,
                $path . ' is recorded as deliberately removed and is in the tree: move it back to `files`',
            );
            $this->assertGreaterThanOrEqual(
                80,
                strlen(is_array($why) ? (string) ($why['why'] ?? '') : (string) $why),
                $path . ' is excused without a reason long enough to be one',
            );
        }

        $this->assertTrue(true, 'an empty `absent` is the healthy state and asserts nothing');
    }

    private function repositoryRoot(): string
    {
        return dirname(__DIR__, 3);
    }

    /** @return array{files: array<string, list<int>>, absent: array<string, mixed>} */
    private function record(): array
    {
        $read = $this->repositoryRoot() . '/' . self::RECORD;

        $this->assertFileExists($read, self::RECORD . ' is the list this guard reads and it is not in the tree');

        $written = json_decode((string) file_get_contents($read), true);

        $this->assertIsArray($written['files'] ?? null, self::RECORD . ' holds no `files`');

        return $written;
    }
}
