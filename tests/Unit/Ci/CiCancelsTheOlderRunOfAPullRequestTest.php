<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;

/**
 * A newer push to a pull request cancels the older run of it, and a push to a branch is never cancelled (M1-16).
 *
 * Two separate things, and the workflow gets them right in one line, so one line is all it takes to get them wrong.
 *
 * **Cancelling the old run of a pull request.** Four of the engine groups take between fifty minutes and the whole 110-minute
 * ceiling, on two engines each. A push that supersedes a run leaves that run spending a runner on a tree nobody will merge, and on
 * a repository that pays for its minutes that is the difference between a gate and a tax.
 *
 * **NOT cancelling a push.** `leak-guard` scans the lines a change ADDS, and on a push it reads from `github.event.before` -- that
 * push's own previous tip. Cancel such a run and those commits are never scanned by anything: the next push reads from ITS before,
 * which is the tip the cancelled run was meant to cover. So the saving that is right for a pull request would leave a hole in the
 * secret scan for a branch, and the condition on `cancel-in-progress` is what keeps the two apart.
 *
 * This guard reads the workflow and asserts the shape of both halves, in both directions: a bare `cancel-in-progress: true` fails
 * here (it would cancel branch pushes), and taking the key off fails here too (it would stop superseding pull-request runs).
 */
class CiCancelsTheOlderRunOfAPullRequestTest extends TestCase
{
    private const WORKFLOW = '.github/workflows/ci.yml';

    private function workflow(): string
    {
        return (string) file_get_contents(dirname(__DIR__, 3) . '/' . self::WORKFLOW);
    }

    /** @return array<string, string> the keys of the top-level `concurrency:` block, by name */
    private function concurrencyBlock(): array
    {
        $lines = preg_split('/\R/', $this->workflow()) ?: [];
        $keys = [];
        $inBlock = false;

        foreach ($lines as $line) {
            if (preg_match('/^concurrency:\s*$/', $line) === 1) {
                $inBlock = true;

                continue;
            }

            if (!$inBlock) {
                continue;
            }

            if (preg_match('/^\S/', $line) === 1) {
                break;
            }

            if (preg_match('/^\s{2}([A-Za-z0-9_-]+):\s*(.*)$/', $line, $found) === 1) {
                $keys[$found[1]] = trim($found[2]);
            }
        }

        return $keys;
    }

    public function test_runs_of_one_ref_share_a_concurrency_group(): void
    {
        $block = $this->concurrencyBlock();

        $this->assertArrayHasKey('group', $block, 'without a concurrency group nothing supersedes anything: ' . self::WORKFLOW);
        $this->assertStringContainsString(
            'github.ref',
            $block['group'],
            'the group has to be keyed on the ref, or runs of unrelated branches would cancel each other',
        );
    }

    public function test_a_newer_push_to_a_pull_request_cancels_the_older_run_and_a_push_to_a_branch_does_not(): void
    {
        $block = $this->concurrencyBlock();

        $this->assertArrayHasKey(
            'cancel-in-progress',
            $block,
            'with no cancel-in-progress key every superseded pull-request run keeps its runner to the end',
        );

        $this->assertSame(
            "\${{ github.event_name == 'pull_request' }}",
            $block['cancel-in-progress'],
            'this is the one line that cancels superseded pull-request runs and spares pushes, whose commits leak-guard reads from '
            . 'github.event.before: a bare `true` would leave those commits unscanned, and `false` would pay for runs nobody will read',
        );
    }

    /** The condition is only worth having if the workflow really runs on both events. */
    public function test_the_workflow_runs_on_pull_requests_and_on_pushes_to_main(): void
    {
        $workflow = $this->workflow();

        $this->assertMatchesRegularExpression('/^\s{2}pull_request:\s*$/m', $workflow);
        $this->assertMatchesRegularExpression('/^\s{2}push:\s*$/m', $workflow);
        $this->assertMatchesRegularExpression('/^\s{4}branches: \[main\]\s*$/m', $workflow);
    }

    /** And the reason the push half exists: the secret scan of a push reads from that push's own previous tip. */
    public function test_the_secret_scan_of_a_push_reads_from_the_tip_that_push_replaced(): void
    {
        $this->assertStringContainsString(
            "--base=\"\${{ github.event.pull_request.base.sha || github.event.before || 'origin/main' }}\"",
            $this->workflow(),
            'leak-guard reads a push from github.event.before, which is why a cancelled push would leave its commits unscanned',
        );
    }
}
