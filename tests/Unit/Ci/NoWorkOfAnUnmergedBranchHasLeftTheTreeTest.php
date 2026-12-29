<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;

/**
 * Every file a branch still ahead of `main` added is in the tree -- the half of "no work is lost" that no pull request covers.
 *
 * `NoWorkOfAClosedPullRequestHasLeftTheTreeTest` holds the same promise for the files a CLOSED pull request added. That population is not
 * this one: of the 1,023 paths recorded here, **680 are in no closed pull request's record**. Most of these branches never had a pull
 * request -- they are the lanes that fed a round's integration branch, and the integration branch is what was merged -- so a reader who
 * checked only the pull requests had checked a third of the question and would have called it the whole of it.
 *
 * Commit identity cannot answer this. A squash merge gives a lane's work a new commit id, so `git branch --contains` says "not merged"
 * about work that is in `main` twice over, and `rev-list --count` says 1,266 commits ahead of a branch whose every change landed. What
 * says something is FILE PRESENCE: a file added on a lane and absent from the tree is work that was thrown away, whatever the counts say.
 *
 * The record is collected by `docs/gcc/tools/collect_unmerged_branch_files.php`, which needs the remote refs of 82 branches. A CI checkout
 * is shallow and has none of them, so the measurement is recorded there and this guard reads the record and the working tree. Refresh it
 * with that tool after a merge or a round; the figures below are then updated in the same commit, which is the point of their being
 * asserted at all.
 *
 * The second half of the record is the 33 paths these branches still HOLD that the tree does not. None is a loss: each names the
 * non-merge commit that removed it and what that commit said -- the unreachable-controller census, the unreachable-middleware census, the
 * unrouted Paystack duplicate, the nine addresses nothing served, the courier-cash service collapsed into the locked writer, the number of an
 * invoice that is printed by the one invoice of the redesign. They are
 * held ABSENT here, so a silent re-introduction of a controller this programme deliberately deleted is a red test rather than a surprise.
 */
class NoWorkOfAnUnmergedBranchHasLeftTheTreeTest extends TestCase
{
    private const RECORD = 'docs/gcc/unmerged-branch-files.json';

    /** What the collector measured, so a record that quietly shrinks is a failure and not a smaller true answer. */
    private const BRANCHES_COLLECTED = 82;

    private const PATHS_COLLECTED = 1022;

    private const REMOVED_DELIBERATELY = 33;

    private function repositoryRoot(): string
    {
        return dirname(__DIR__, 3);
    }

    /** @return array<string, mixed> */
    private function record(): array
    {
        $path = $this->repositoryRoot() . '/' . self::RECORD;

        $this->assertFileExists($path, self::RECORD . ' is the measurement this guard reads');

        $record = json_decode((string) file_get_contents($path), true);

        $this->assertIsArray($record, self::RECORD . ' does not parse as JSON');

        return $record;
    }

    public function test_every_file_an_unmerged_branch_added_is_still_in_the_tree_and_not_empty(): void
    {
        $record = $this->record();

        $this->assertSame(
            [],
            $record['paths_added_and_absent_from_the_tree'],
            'the collector itself found added files missing from the tree, which is work thrown away: ' . implode(
                ', ',
                (array) $record['paths_added_and_absent_from_the_tree'],
            ),
        );

        foreach ((array) $record['files'] as $path => $branches) {
            $onDisk = $this->repositoryRoot() . '/' . $path;
            $by = (string) $branches;

            $this->assertFileExists($onDisk, "{$path} was added by branch(es) {$by} of this programme and is not in the tree");
            $this->assertGreaterThan(0, (int) filesize($onDisk), "{$path} is in the tree and empty, which is the file without its work");
        }
    }

    public function test_the_record_still_holds_what_was_collected(): void
    {
        $record = $this->record();

        $this->assertSame(self::BRANCHES_COLLECTED, $record['branches_ahead'], 'the branches ahead of the base moved; re-collect the record');
        $this->assertCount(self::BRANCHES_COLLECTED, (array) $record['branches'], 'the branch list does not hold what the count says');
        $this->assertSame(self::PATHS_COLLECTED, $record['paths_added'], 'the recorded path count moved; re-collect the record');
        $this->assertCount(self::PATHS_COLLECTED, (array) $record['files'], 'the file map does not hold what the count says');
        $this->assertMatchesRegularExpression(
            '/^[0-9a-f]{40} \(origin\/main\)$/',
            (string) $record['measured_against'],
            'the record has to name the exact base it was measured against',
        );

        foreach ((array) $record['branches'] as $index => $branch) {
            $this->assertMatchesRegularExpression('/^[0-9a-f]{40}$/', (string) $branch['head'], "branch {$index} has no head sha");
            $this->assertMatchesRegularExpression('/^[0-9a-f]{40}$/', (string) $branch['merge_base'], "branch {$index} has no merge base");
            $this->assertGreaterThan(0, (int) $branch['commits_ahead'], "branch {$index} is in the record and is not ahead of the base");
        }

        foreach ((array) $record['files'] as $path => $branches) {
            foreach (explode(',', (string) $branches) as $index) {
                $this->assertArrayHasKey(
                    (int) $index,
                    (array) $record['branches'],
                    "{$path} names branch index {$index}, which the record's branch list does not have",
                );
            }
        }
    }

    public function test_a_path_removed_deliberately_stays_removed_and_names_the_commit_that_removed_it(): void
    {
        $record = $this->record();

        $this->assertCount(
            self::REMOVED_DELIBERATELY,
            (array) $record['removed_deliberately'],
            'the set of paths these branches hold and the tree does not moved; re-collect the record',
        );

        foreach ((array) $record['removed_deliberately'] as $path => $removal) {
            $this->assertFileDoesNotExist(
                $this->repositoryRoot() . '/' . $path,
                "{$path} was deliberately removed by {$removal['commit']} and is back in the tree; if that is meant, re-collect the record",
            );
            $this->assertMatchesRegularExpression(
                '/^[0-9a-f]{7,40}$/',
                (string) $removal['commit'],
                "{$path} is absent and the record names no commit that removed it, which is indistinguishable from lost work",
            );
            $this->assertGreaterThan(
                20,
                strlen((string) $removal['said']),
                "{$path} names a commit whose own words are not recorded, so a reader cannot tell a census from an accident",
            );
            $this->assertGreaterThan(
                0,
                (int) $removal['branches_that_still_hold_it'],
                "{$path} is recorded as removed and no branch ahead of the base holds it, so it does not belong in this section",
            );
        }
    }
}
