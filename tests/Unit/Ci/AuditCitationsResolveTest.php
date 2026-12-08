<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;

/**
 * Every `<repo>:<path>:<line>` citation under `docs/gcc` can be followed (M3-13).
 *
 * The Discovery-01 reports state that an automated citation check was run before publication and found no defect. The script was never
 * committed, so for thirteen days the claim could only be believed. `docs/gcc/tools/check_citations.php` is that check, and this runs it.
 *
 * The citations are pinned to the SHA the reports say each repository was read at (`lavkoo@7f42777`), because checking a line number
 * against today's tree would be wrong in both directions: a file that moved since would read as a bad citation and a line that drifted
 * would read as a good one. A citation of a path under `docs/` is a citation of a document this programme itself wrote, often after that
 * commit, and is resolved against the working tree instead -- without that rule the tool reported 148 faults that were all the same
 * non-fault.
 *
 * A shallow clone has no base commit and cannot do the strong check. This test SKIPS there rather than passing: a citation check that
 * silently degrades to nothing is the failure it exists to prevent, and a skip with a reason is visible in `--display-skipped`, which the
 * SQLite jobs pass.
 *
 * A fifth of the citations name the two Flutter repositories, which a job that has only this one cannot follow. `--repo-root` hands the
 * tool a checkout of one, and the cases below hold both halves of that: with a checkout a fabricated citation of a Flutter file is caught,
 * and WITHOUT one such a citation is counted and reported unfollowed rather than failing -- which is what keeps a one-repository CI job
 * green while the figure stays honest about what was checked.
 */
class AuditCitationsResolveTest extends TestCase
{
    private const TOOL = 'docs/gcc/tools/check_citations.php';

    /** The citations counted on 2026-11-25. A floor, not an equality: documents are added, and a tool that checks far fewer checks nothing. */
    private const CITATIONS_SEEN = 11683;

    public function test_every_citation_under_docs_gcc_resolves_at_the_sha_the_reports_name(): void
    {
        $report = $this->checkerOn('docs/gcc');

        $this->assertStringStartsWith('pinned to ', $report['mode'], 'the base commit is in this clone, so the strong check must have run');
        $this->assertSame([], $report['unresolved'], "These citations cannot be followed:\n  " . implode("\n  ", $report['unresolved']));
        $this->assertGreaterThanOrEqual(
            (int) (self::CITATIONS_SEEN * 0.8),
            $report['citations'],
            'far fewer citations were read than the ' . self::CITATIONS_SEEN . ' of 2026-11-25: the reader has probably stopped matching the form they are written in',
        );
    }

    public function test_the_tool_fails_on_a_citation_that_cannot_be_followed(): void
    {
        $directory = sys_get_temp_dir() . '/citations-' . getmypid();
        @mkdir($directory);
        file_put_contents($directory . '/report.md', "base `lavkoo@7f42777`\n\nA finding · `lavkoo:app/Utils/NoSuchFile.php:12` · VERIFIED\n");

        try {
            $report = $this->checkerOn($directory, expectedExit: 1);

            $this->assertCount(1, $report['unresolved']);
            $this->assertStringContainsString('NoSuchFile.php', $report['unresolved'][0]);
        } finally {
            @unlink($directory . '/report.md');
            @rmdir($directory);
        }
    }

    public function test_the_tool_fails_on_a_line_that_is_past_the_end_of_the_file(): void
    {
        $directory = sys_get_temp_dir() . '/citations-line-' . getmypid();
        @mkdir($directory);
        file_put_contents($directory . '/report.md', "base `lavkoo@7f42777`\n\nA finding · `lavkoo:app/Utils/settings.php:999999` · VERIFIED\n");

        try {
            $report = $this->checkerOn($directory, expectedExit: 1);

            $this->assertCount(1, $report['unresolved']);
            $this->assertStringContainsString('past the end of the file', $report['unresolved'][0]);
        } finally {
            @unlink($directory . '/report.md');
            @rmdir($directory);
        }
    }

    /**
     * The measurement the tool makes beside the check, and the reason this is a test and not a note: it is the figure M3-03's criterion
     * asks about -- how many findings name a file, a line and a tag. It is asserted only as a FLOOR, so the reports can be improved and
     * cannot silently get worse.
     */
    public function test_the_share_of_findings_that_name_a_file_and_a_tag_does_not_fall(): void
    {
        $rows = $this->checkerOn('docs/gcc/audits/2026-11-12-0115-discovery-01')['rows'];

        $this->assertGreaterThanOrEqual(7000, $rows['rows'], 'the row reader found almost no table rows, so its figure means nothing');
        $this->assertGreaterThanOrEqual(2480, $rows['with_a_file_and_a_tag'], 'fewer findings carry a file:line and a tag than on 2026-11-25');
    }

    // ---- the two Flutter repositories, which this one has to be handed ----------------------------------------------------------

    /**
     * Every citation of a Flutter repository resolves too, when a checkout of it is at hand.
     *
     * This is the half a job with one repository cannot run, so it skips there rather than passing. Where the checkouts ARE present -- a
     * session that holds all three -- it is the strongest statement this tool makes: every citation under `docs/gcc`, of all three
     * repositories, names a file and a line that can be opened.
     */
    public function test_every_citation_of_the_flutter_repositories_resolves_when_their_checkouts_are_given(): void
    {
        $report = $this->checkerOn('docs/gcc', given: $this->theFlutterCheckouts());

        $this->assertSame([], $report['unresolved'], "These citations cannot be followed:\n  " . implode("\n  ", $report['unresolved']));
        $this->assertSame(0, $report['not_resolved'], 'a checkout was given for each repository, so nothing is left unfollowed');
        $this->assertStringStartsWith('pinned to ', $report['resolved_against']['lavkooapp']);
        $this->assertStringStartsWith('pinned to ', $report['resolved_against']['lavkooappseller']);
    }

    public function test_a_fabricated_citation_of_a_flutter_file_is_caught_when_its_checkout_is_given(): void
    {
        $this->withAReportThatCites(
            'base `lavkooapp@0df8b09`' . "\n\nA finding · `lavkooapp:lib/NoSuchThing.dart:12` · VERIFIED\n",
            function (string $directory): void {
                $report = $this->checkerOn($directory, expectedExit: 1, given: $this->theFlutterCheckouts());

                $this->assertCount(1, $report['unresolved']);
                $this->assertStringContainsString('NoSuchThing.dart', $report['unresolved'][0]);
            },
        );
    }

    /**
     * And the same fabricated citation passes when no checkout is given, counted as unfollowed.
     *
     * Not a weakness but the point: a CI job that holds this repository alone must not go red for the two it has not got, and a figure that
     * says how many citations were followed is the honest way to say so.
     */
    public function test_a_citation_of_a_repository_with_no_checkout_is_counted_and_not_followed(): void
    {
        $this->withAReportThatCites(
            'base `lavkooapp@0df8b09`' . "\n\nA finding · `lavkooapp:lib/NoSuchThing.dart:12` · VERIFIED\n",
            function (string $directory): void {
                $report = $this->checkerOn($directory);

                $this->assertSame([], $report['unresolved']);
                $this->assertSame(1, $report['not_resolved']);
                $this->assertArrayNotHasKey('lavkooapp', $report['resolved_against']);
            },
        );
    }

    public function test_the_tool_refuses_a_repo_root_that_names_no_repository_of_this_programme(): void
    {
        $root = dirname(__DIR__, 3);
        exec(
            'php ' . escapeshellarg($root . '/' . self::TOOL) . ' --json --repo-root=' . escapeshellarg('not-a-repo=' . $root) . ' 2>&1',
            $output,
            $status,
        );

        $this->assertSame(2, $status, implode("\n", $output));
        $this->assertStringContainsString('expected <repository>=<directory>', implode("\n", $output));
    }

    // ---- helpers ---------------------------------------------------------------------------------------------------------------

    /**
     * The checkouts of the two Flutter repositories beside this one, or a skip saying there are none.
     *
     * @return list<string>
     */
    private function theFlutterCheckouts(): array
    {
        $beside = dirname(dirname(__DIR__, 3));
        $given = [];

        foreach (['lavkooapp', 'lavkooappseller'] as $repository) {
            if (!is_dir($beside . '/' . $repository . '/.git')) {
                $this->markTestSkipped('this machine holds no checkout of ' . $repository . ', so its citations cannot be followed from here');
            }

            $given[] = '--repo-root=' . $repository . '=' . $beside . '/' . $repository;
        }

        return $given;
    }

    private function withAReportThatCites(string $markdown, callable $check): void
    {
        $directory = sys_get_temp_dir() . '/citations-flutter-' . getmypid() . '-' . substr(md5($markdown), 0, 8);
        @mkdir($directory);
        file_put_contents($directory . '/report.md', $markdown);

        try {
            $check($directory);
        } finally {
            @unlink($directory . '/report.md');
            @rmdir($directory);
        }
    }

    /**
     * @param list<string> $given extra arguments, such as the `--repo-root` of a repository beside this one
     * @return array<string, mixed>
     */
    private function checkerOn(string $directory, int $expectedExit = 0, array $given = []): array
    {
        $root = dirname(__DIR__, 3);

        if (!$this->baseCommitIsHere($root)) {
            $this->markTestSkipped('this clone does not hold the SHA the reports were read at, so the citations cannot be pinned to it (a shallow checkout)');
        }

        $command = 'php ' . escapeshellarg($root . '/' . self::TOOL) . ' --json --dir=' . escapeshellarg($directory)
            . ($given === [] ? '' : ' ' . implode(' ', array_map('escapeshellarg', $given))) . ' 2>&1';
        exec($command, $output, $status);

        $report = json_decode(implode("\n", $output), true);

        $this->assertIsArray($report, 'the tool printed no JSON: ' . implode("\n", $output));
        $this->assertSame($expectedExit, $status, 'the tool exited ' . $status . ' and ' . $expectedExit . ' was expected');

        return $report;
    }

    private function baseCommitIsHere(string $root): bool
    {
        exec('git -C ' . escapeshellarg($root) . ' cat-file -e 7f42777^{commit} 2>/dev/null', $ignored, $status);

        return $status === 0;
    }
}
