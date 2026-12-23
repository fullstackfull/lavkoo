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
 *
 * That honesty had a cost nobody had measured: a checkout is only ever at hand in a session that cloned all three, so the case that
 * follows those 2,457 citations SKIPS in every CI job there has ever been, and for rounds they were followed by a person and by no run.
 * `docs/gcc/app-repository-citations.json` is that reading written down -- the SHA each repository's citations are pinned to, and per
 * cited path the number of lines the file had at it -- and with `--record` a job holding this repository alone follows all 11,720. The
 * cases below hold that too: both of the record's teeth bite, the record agrees with the checkouts wherever they are at hand, and the
 * tool refuses to WRITE a record from any reading weaker than the one it would claim.
 */
class AuditCitationsResolveTest extends TestCase
{
    private const TOOL = 'docs/gcc/tools/check_citations.php';

    /** The reading of the two app repositories written down, which a job holding one repository reads instead of a checkout. */
    private const RECORD = 'docs/gcc/app-repository-citations.json';

    /** The citations counted on 2026-11-25. A floor, not an equality: documents are added, and a tool that checks far fewer checks nothing. */
    private const CITATIONS_SEEN = 11683;

    private const REPORT_04 = 'docs/gcc/audits/2026-11-12-0115-discovery-01/04-preserve-extend-refactor-new-matrix.md';

    private const FINDINGS_OF_REPORT_04 = 280;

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

    /**
     * M3-03's criterion itself, finding by finding: report 04 with the places its register adds. The key of the classes (section 1) and the
     * proposals (section 4) are rows and no findings.
     */
    public function test_every_finding_of_report_04_names_a_file_a_line_and_how_sure_we_are(): void
    {
        $lines = file(dirname(__DIR__, 3) . '/' . self::REPORT_04, FILE_IGNORE_NEW_LINES);
        $places = array_column($this->placesOfReport04()['rows'], null, 'row');
        $register = (string) file_get_contents(dirname(__DIR__, 3) . '/docs/gcc/REUSE_CLASSIFICATION_REGISTER.md');
        $findings = 0;
        $bare = [];
        $section = '';

        foreach ($lines as $at => $line) {
            $section = str_starts_with($line, '## ') ? $line : $section;
            $isATitleOrARule = preg_match('/^\|[-: |]+\|$/', $line) === 1 || preg_match('/^\|[-: |]+\|$/', $lines[$at + 1] ?? '') === 1;
            if (!str_starts_with($line, '|') || $isATitleOrARule || preg_match('/^## [14]\./', $section) === 1) {
                continue;
            }

            $findings++;
            $row = '04:' . ($at + 1);
            $itself = preg_match('/\blavkoo\w*:[\w.\/-]+:\d+/', $line) === 1 && preg_match('/VERIFIED|INFERRED/', $line) === 1;
            $added = isset($places[$row]) && str_contains($register, "| `{$places[$row]['at']}` | {$places[$row]['state']} | {$places[$row]['shows']} |");

            if (!$itself && !$added) {
                $bare[] = $row;
            }
        }

        $this->assertSame(self::FINDINGS_OF_REPORT_04, $findings, 'the report is dated: a finding fewer is a finding somebody deleted, or a reader that lost its way');
        $this->assertSame([], $bare, 'these findings name no file, line and tag, neither themselves nor in the reuse register');

        $unanswered = array_keys(array_filter($places, static fn (array $place): bool => $place['state'] === 'UNKNOWN'));
        $this->assertSame(['04:499'], $unanswered, 'only the state of production is a question no line of code answers');
    }

    /** A place is worth its words: each is on the line, at the commit the report was read at. */
    public function test_the_words_a_place_of_report_04_was_read_by_are_on_its_line(): void
    {
        if (!$this->baseCommitIsHere(dirname(__DIR__, 3))) {
            $this->markTestSkipped('this clone does not hold the SHA the reports were read at, so no line of it can be opened (a shallow checkout)');
        }

        ['read_at' => $commits, 'rows' => $places] = $this->placesOfReport04();
        $opened = 0;
        $wrong = [];

        foreach ($places as $place) {
            [$repository, $path, $line] = explode(':', $place['at']);
            $checkout = $repository === 'lavkoo' ? dirname(__DIR__, 3) : dirname(__DIR__, 4) . '/' . $repository;
            exec('git -C ' . escapeshellarg($checkout) . ' cat-file blob ' . escapeshellarg($commits[$repository] . ':' . $path) . ' 2>/dev/null', $file, $status);

            if ($status === 0) {
                $opened++;
                if (!str_contains($file[(int) $line - 1] ?? '', $place['words'])) {
                    $wrong[] = $place['row'] . ' ' . $place['at'];
                }
            } elseif ($repository === 'lavkoo') {
                $wrong[] = $place['row'] . ' ' . $place['at'] . ' cannot be opened';
            }
            $file = [];
        }

        $this->assertSame([], $wrong, 'the words these places were read by are not on their lines');
        $this->assertGreaterThan(80, $opened, 'almost no place was opened, so this case checked nothing');
    }

    // ---- a document that was read at a commit of its own ----------------------------------------------------------------------------

    /** A commit later than the reports' own, in which a file is present that they could not have read. */
    private const LATER_COMMIT = '510baca68bb6ce66d318a80e101211756b5cc47b';

    private const LATER_FILE = 'app/Services/Storefront/CheckoutLegalAcceptance.php';

    public function test_a_document_that_names_its_own_commit_is_judged_there(): void
    {
        $own = 'Citations of this document are read at: `lavkoo@' . self::LATER_COMMIT . '`' . "\n\n";

        $this->withAReportThatCites($own . 'Read here: `lavkoo:' . self::LATER_FILE . ':1` VERIFIED' . "\n", function (string $directory): void {
            $report = $this->checkerOn($directory);

            $this->assertSame([], $report['unresolved']);
            $this->assertSame('pinned to ' . self::LATER_COMMIT, $report['resolved_against']['lavkoo@' . self::LATER_COMMIT]);
        });

        foreach ([self::LATER_FILE . ':999999' => 'past the end of the file at ' . self::LATER_COMMIT, 'app/Utils/NoSuchFile.php:1' => 'is not in the tree of ' . self::LATER_COMMIT] as $wrong => $fault) {
            $this->withAReportThatCites($own . "Read here: `lavkoo:{$wrong}` VERIFIED\n", function (string $directory) use ($fault): void {
                $report = $this->checkerOn($directory, expectedExit: 1);

                $this->assertCount(1, $report['unresolved']);
                $this->assertStringContainsString($fault, $report['unresolved'][0]);
            });
        }
    }

    public function test_the_commit_of_one_document_is_lent_to_no_other(): void
    {
        $directory = sys_get_temp_dir() . '/citations-own-' . getmypid();
        @mkdir($directory);
        $cites = 'Read here: `lavkoo:' . self::LATER_FILE . ':1` VERIFIED' . "\n";
        file_put_contents($directory . '/1-own.md', 'Citations of this document are read at: `lavkoo@' . self::LATER_COMMIT . '`' . "\n\n" . $cites);
        file_put_contents($directory . '/2-report.md', "base `lavkoo@7f42777`\n\n" . $cites);

        try {
            $report = $this->checkerOn($directory, expectedExit: 1);

            $this->assertSame('pinned to 7f42777', $report['mode']);
            $this->assertCount(1, $report['unresolved']);
            $this->assertStringStartsWith('2-report.md: ', $report['unresolved'][0]);
        } finally {
            array_map('unlink', glob($directory . '/*.md') ?: []);
            @rmdir($directory);
        }
    }

    public function test_the_record_answers_for_no_commit_it_does_not_hold(): void
    {
        $path = array_key_first($this->record()['lavkooapp']['files']);
        $commit = str_repeat('0', 40);

        $this->withAReportThatCites("Citations of this document are read at: `lavkooapp@{$commit}`\n\nRead here: `lavkooapp:{$path}:1` VERIFIED\n", function (string $directory) use ($commit): void {
            $report = $this->checkerOn($directory, expectedExit: 1, given: ['--record=' . self::RECORD]);

            $this->assertCount(1, $report['unresolved']);
            $this->assertStringContainsString("is not in the record of {$commit}", $report['unresolved'][0]);
        });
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

    // ---- and the record, which a job holding this repository alone reads instead of a checkout ------------------------------------

    /**
     * Every citation, all three repositories, followed in a job that holds one of them. This is the case that does NOT skip in CI.
     */
    public function test_a_job_with_one_repository_follows_every_citation_through_the_record(): void
    {
        $report = $this->checkerOn('docs/gcc', given: ['--record=' . self::RECORD]);

        $this->assertSame([], $report['unresolved'], "These citations cannot be followed:\n  " . implode("\n  ", $report['unresolved']));
        $this->assertSame(0, $report['not_resolved'], 'the record stands in for the two checkouts, so nothing is left unfollowed');
        $this->assertStringStartsWith('recorded at ', $report['resolved_against']['lavkooapp']);
        $this->assertStringStartsWith('recorded at ', $report['resolved_against']['lavkooappseller']);

        foreach ($this->record() as $repository => $recorded) {
            $this->assertGreaterThanOrEqual(
                120,
                count($recorded['files']),
                $repository . ' records far fewer paths than the 157 and 170 of 2026-12-08: a record that holds almost nothing follows almost nothing',
            );
        }
    }

    public function test_the_record_refuses_a_citation_of_an_app_file_it_does_not_hold(): void
    {
        $this->withAReportThatCites(
            'base `lavkooapp@0df8b09`' . "\n\nA finding · `lavkooapp:lib/NoSuchThing.dart:12` · VERIFIED\n",
            function (string $directory): void {
                $report = $this->checkerOn($directory, expectedExit: 1, given: ['--record=' . self::RECORD]);

                $this->assertCount(1, $report['unresolved']);
                $this->assertStringContainsString('NoSuchThing.dart is not in the record', $report['unresolved'][0]);
            },
        );
    }

    public function test_the_record_refuses_a_line_past_the_end_of_a_file_it_records(): void
    {
        $recorded = $this->record()['lavkooapp']['files'];
        $path = array_key_first($recorded);

        $this->withAReportThatCites(
            'base `lavkooapp@0df8b09`' . "\n\nA finding · `lavkooapp:{$path}:" . ($recorded[$path] + 1) . "` · VERIFIED\n",
            function (string $directory) use ($path): void {
                $report = $this->checkerOn($directory, expectedExit: 1, given: ['--record=' . self::RECORD]);

                $this->assertCount(1, $report['unresolved']);
                $this->assertStringContainsString($path, $report['unresolved'][0]);
                $this->assertStringContainsString('past the end of the file recorded at', $report['unresolved'][0]);
            },
        );
    }

    /**
     * The record cannot confirm itself, so wherever the checkouts ARE at hand this reads them and compares. It is the case that keeps the
     * record from drifting into a comfortable fiction, and it is why a checkout beats the record rather than the other way round.
     */
    public function test_the_record_agrees_with_the_checkouts_it_was_written_from(): void
    {
        $checkouts = $this->checkoutsBeside();

        foreach ($this->record() as $repository => $recorded) {
            foreach ([$recorded['sha'] => $recorded] + ($recorded['at'] ?? []) as $commit => $reading) {
                foreach ($reading['files'] as $path => $lines) {
                    $this->assertSame(
                        $lines,
                        $this->linesAt($checkouts[$repository], (string) $commit, $path),
                        $repository . ':' . $path . ' is recorded as ' . $lines . ' lines and the checkout says otherwise',
                    );
                }

                foreach ($reading['documents'] as $path) {
                    $this->assertFileExists($checkouts[$repository] . '/' . $path, 'the record names a document that is not in the checkout');
                }
            }
        }

        $report = $this->checkerOn('docs/gcc', given: array_merge($this->theFlutterCheckouts(), ['--record=' . self::RECORD]));

        $this->assertStringStartsWith('pinned to ', $report['resolved_against']['lavkooapp'], 'a checkout at hand must beat the record');
    }

    /**
     * And it may only be WRITTEN from a reading that followed what it is about to record: from a run with faults, and from a run with no
     * checkout to read, it refuses and writes nothing. A record written from a weaker reading would say a citation was followed when it
     * was only counted -- which is the whole defect this instrument exists to prevent, one level up.
     */
    public function test_the_record_is_only_written_from_a_reading_that_followed_what_it_records(): void
    {
        $this->checkoutsBeside();

        $this->withAReportThatCites(
            'base `lavkooapp@0df8b09`' . "\n\nA finding · `lavkooapp:lib/NoSuchThing.dart:12` · VERIFIED\n",
            function (string $directory): void {
                $written = $directory . '/written.json';

                $this->assertStringContainsString(
                    'no passing reading to record',
                    $this->toolSaid($directory, array_merge($this->theFlutterCheckouts(), ['--write-record=' . $written])),
                );
                $this->assertFileDoesNotExist($written, 'a record was written from a run that could not follow its own citations');

                $this->assertStringContainsString(
                    'was not followed from a checkout',
                    $this->toolSaid($directory, ['--write-record=' . $written]),
                );
                $this->assertFileDoesNotExist($written, 'a record was written from a run that held no checkout to read');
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

    /**
     * The checkouts of the two Flutter repositories beside this one, by repository, or a skip.
     *
     * @return array<string, string>
     */
    private function checkoutsBeside(): array
    {
        $beside = dirname(dirname(__DIR__, 3));
        $checkouts = [];

        foreach (['lavkooapp', 'lavkooappseller'] as $repository) {
            if (!is_dir($beside . '/' . $repository . '/.git')) {
                $this->markTestSkipped('this machine holds no checkout of ' . $repository . ', so its citations cannot be followed from here');
            }

            $checkouts[$repository] = $beside . '/' . $repository;
        }

        return $checkouts;
    }

    /** @return array<string, array{sha: string, documents: list<string>, files: array<string, int>, at?: array<string, array{documents: list<string>, files: array<string, int>}>}> */
    private function record(): array
    {
        $read = dirname(__DIR__, 3) . '/' . self::RECORD;

        $this->assertFileExists($read, 'the record a one-repository job reads instead of a checkout is not in the tree');

        $written = json_decode((string) file_get_contents($read), true);

        $this->assertIsArray($written['repositories'] ?? null, 'the record holds no `repositories`');

        return $written['repositories'];
    }

    /**
     * The checkout's own count, by the tool's rule: newlines PLUS ONE, so a last line with no newline of its own still counts. The rule is
     * the tool's and this repeats it deliberately -- a comparison against a different rule would report an off-by-one as a drifted record.
     */
    private function linesAt(string $checkout, string $sha, string $path): int
    {
        exec(
            'git -C ' . escapeshellarg($checkout) . ' cat-file blob ' . escapeshellarg($sha . ':' . $path) . ' | wc -l',
            $output,
        );

        return (int) trim(implode('', $output)) + 1;
    }

    /** What the tool printed, however it exited: the refusals print to stderr and write nothing. */
    private function toolSaid(string $directory, array $given): string
    {
        $root = dirname(__DIR__, 3);
        exec(
            'php ' . escapeshellarg($root . '/' . self::TOOL) . ' --dir=' . escapeshellarg($directory) . ' '
                . implode(' ', array_map('escapeshellarg', $given)) . ' 2>&1',
            $output,
        );

        return implode("\n", $output);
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

    /** @return array{read_at: array<string, string>, rows: list<array<string, string>>} */
    private function placesOfReport04(): array
    {
        return json_decode(
            (string) file_get_contents(dirname(__DIR__, 3) . '/docs/gcc/tools/data/where-the-findings-of-report-04-were-read.json'),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
    }

    private function baseCommitIsHere(string $root): bool
    {
        exec('git -C ' . escapeshellarg($root) . ' cat-file -e 7f42777^{commit} 2>/dev/null', $ignored, $status);

        return $status === 0;
    }
}
