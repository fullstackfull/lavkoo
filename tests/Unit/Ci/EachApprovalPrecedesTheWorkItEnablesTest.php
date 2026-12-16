<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;

/**
 * Axis-m:1385's third criterion is "Each owner approval precedes the work it enables", and it is in two halves that need two different
 * kinds of evidence.
 *
 * The RECORDED half -- each approval still carries its date, still says it is APPROVED, still says what it does not approve -- is text, and
 * {@see TheCharterStillSaysWhatItGrantsAndWhatItKeepsTest} asserts it. The ORDER half is git history, and the criterion says in its own
 * words why a test must not assert it: "a CI clone is shallow, so asserting it in a test would either pass vacuously or fail on a
 * legitimate checkout... and belongs to a tool that reads the history, not to a unit test."
 *
 * That is right, so the measurement lives in `docs/gcc/tools/each_approval_precedes_its_work.php` and this guards the tool rather than
 * repeating it. What it holds:
 *
 *  - **The documents still carry what the tool reads.** The tool places an approval by the HEAD it cites and the BRANCH it names; an
 *    approval edited to name neither would stop being placed and the tool would say so quietly for ever. This runs everywhere, shallow
 *    clone or not, because it reads the documents and not the history.
 *  - **The tool finds no approval dated after its own work**, on a clone that can answer. This is the criterion itself.
 *  - **The tool does not claim to place what it cannot.** The charter names no head and no branch of its own, and its verdict must say so.
 *    A guard that cannot tell "nothing was wrong" from "nothing was read" is worse than no guard, which is exactly the trap the criterion
 *    warns about, so the distinction is asserted rather than assumed.
 *
 * Where the history is not here -- a shallow clone, or a checkout without the `gcc/p0-*` refs -- the cases that need it SKIP and say which.
 * They do not pass. This repository's CI checks out with `fetch-depth: 0`, so they run there.
 */
class EachApprovalPrecedesTheWorkItEnablesTest extends TestCase
{
    private const TOOL = 'docs/gcc/tools/each_approval_precedes_its_work.php';

    private const CHARTER = 'docs/gcc/AUTONOMOUS_DEVELOPMENT_CHARTER.md';

    /** The approvals as they stand. A fifth is discovered by the tool, and this list is what a reader can be told is covered today. */
    private const APPROVALS = [
        'docs/gcc/AUTONOMOUS_DEVELOPMENT_CHARTER.md',
        'docs/gcc/PHASE0-B-SAUDI-REGRESSION-CI-AUTHORIZATION.md',
        'docs/gcc/PHASE0-COUPON-GTE-SELLER-VERSION-OWNER-APPROVAL.md',
        'docs/gcc/PHASE0-D01B-LIMITED-AUTHORIZATION.md',
    ];

    /** How many of them must name both a head and a branch, so the tool has something to place. Two do; the charter and D-01B do not. */
    private const PLACEABLE = 2;

    private function repositoryRoot(): string
    {
        return dirname(__DIR__, 3);
    }

    private function readTool(string ...$arguments): array
    {
        $command = sprintf(
            '%s %s %s 2>&1',
            escapeshellarg(PHP_BINARY),
            escapeshellarg($this->repositoryRoot() . '/' . self::TOOL),
            implode(' ', array_map('escapeshellarg', $arguments)),
        );

        exec($command, $output, $status);

        return ['status' => $status, 'output' => implode("\n", $output)];
    }

    private function measurement(): array
    {
        $result = $this->readTool('--json');

        $this->assertSame(0, $result['status'], "the tool did not run:\n" . $result['output']);

        $measurement = json_decode($result['output'], true);

        $this->assertIsArray($measurement, "the tool's JSON did not parse:\n" . $result['output']);

        return $measurement;
    }

    public function test_the_tool_that_reads_the_history_is_in_the_tree(): void
    {
        $this->assertFileExists(
            $this->repositoryRoot() . '/' . self::TOOL,
            'axis-m:1385 says the precedence measurement belongs to a tool that reads the history. ' . self::TOOL . ' IS that tool, and '
            . 'without it the criterion has no evidence at all.',
        );
    }

    public function test_every_approval_is_read_by_the_tool(): void
    {
        $measurement = $this->measurement();

        foreach (self::APPROVALS as $approval) {
            $this->assertArrayHasKey(
                $approval,
                $measurement['approvals'],
                "{$approval} is an owner approval and the tool did not read it. Either it was renamed, or its name no longer says it is an "
                . 'approval -- the tool finds them by name (AUTHORIZATION, APPROVAL or CHARTER).',
            );
        }
    }

    public function test_the_approvals_still_name_the_head_and_the_branch_the_tool_places_them_by(): void
    {
        $measurement = $this->measurement();

        $placeable = 0;

        foreach ($measurement['approvals'] as $path => $record) {
            $namesAHead = $record['cited_heads']['resolved'] !== [] || $record['cited_heads']['absent'] !== [];
            $namesABranch = $record['branches']['resolved'] !== [] || $record['branches']['absent'] !== [];

            if ($namesAHead && $namesABranch) {
                $placeable++;
            }

            $this->assertSame(
                [],
                $record['branches']['unclassified'],
                sprintf(
                    "%s names a branch on a line this reading can place neither as work nor as context, so the branch is counted as "
                    . "neither:\n%s\nEither the line should say which it is, or the tool's two phrase lists need the words it uses. "
                    . "Dropping it silently is how an approval could stop covering the work it names.",
                    $path,
                    implode("\n", array_map(
                        static fn (string $line, string $branch): string => "  {$branch}: {$line}",
                        $record['branches']['unclassified'],
                        array_keys($record['branches']['unclassified']),
                    )),
                ),
            );
        }

        $this->assertGreaterThanOrEqual(
            self::PLACEABLE,
            $placeable,
            sprintf(
                'only %d of the %d approvals still name BOTH a commit id and a branch, and the tool can place no approval without both. '
                . 'At least %d did when this was written (the Saudi-regression and the coupon authorizations). An approval that stops '
                . 'naming them stops being placed, and the tool would report that quietly for ever.',
                $placeable,
                count($measurement['approvals']),
                self::PLACEABLE,
            ),
        );
    }

    public function test_no_approval_is_dated_after_the_work_it_enables(): void
    {
        $measurement = $this->measurement();

        if ($measurement['shallow']) {
            $this->markTestSkipped('the clone is shallow, so no commit can be placed. This is the case axis-m:1385 names.');
        }

        $placed = array_filter(
            $measurement['approvals'],
            static fn (array $record): bool => str_starts_with((string) $record['verdict'], 'precedes'),
        );

        if ($placed === []) {
            $this->markTestSkipped(
                'this checkout holds none of the branches the approvals name, so no approval could be placed against its work. '
                . 'CI checks out with fetch-depth 0 and places them there.',
            );
        }

        foreach ($measurement['approvals'] as $path => $record) {
            $this->assertSame(
                [],
                $record['violations'],
                sprintf(
                    "%s is dated AFTER work it enables, which is what axis-m:1385 exists to catch:\n%s",
                    $path,
                    implode("\n", array_map(
                        static fn (array $v): string => sprintf('  %s %s %s', substr($v['sha'], 0, 8), $v['branch'], $v['subject']),
                        $record['violations'],
                    )),
                ),
            );
        }

        $this->assertSame(0, $this->readTool('--check')['status'], 'the tool reports a violation that this test did not read.');
    }

    public function test_the_tool_says_which_approvals_it_could_not_place_rather_than_passing_them(): void
    {
        $measurement = $this->measurement();

        if ($measurement['shallow']) {
            $this->markTestSkipped('the clone is shallow, so every verdict is the shallow one and there is nothing to tell apart.');
        }

        $charter = $measurement['approvals'][self::CHARTER];

        $this->assertSame(
            [],
            $charter['branches']['resolved'],
            'the charter has started naming a branch of its own. That is not wrong, but the tool now places it, and this case -- which '
            . 'exists to show that an approval it CANNOT place is reported as such rather than passed -- needs a different example.',
        );

        $this->assertStringStartsWith(
            'not placeable',
            (string) $charter['verdict'],
            'the charter names no head and no branch of its own, so the tool must say it could not place it. Reporting it as a pass would '
            . 'make "nothing was read" look like "nothing was wrong", which is the trap axis-m:1385 warns about.',
        );
    }
}
