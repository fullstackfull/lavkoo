<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/**
 * "The lost verifiers finished and the checker is in the repository" (`axis-m`: 1303).
 *
 * A container restart on 2026-11-17 took two verifier passes over that day's batch: the one that was to read its CI again, and the
 * completeness critic. The programme said for a month that neither could be run again. Both can, and the owner's delegation settled that both
 * are finished and nothing is written off:
 *
 *  - the CI of the batch is read again, head by head, from GitHub, which still answers for every one. `docs/gcc/tools/build_ci_per_head.php
 *    --heads=` writes the record and {@see TheCiOfEachHeadIsReadFromItsOwnRepositoryTest} holds what a record may say; here it is held to
 *    the heads the handoff itself names;
 *  - the completeness pass is one reading, at one commit, of every row that was not MET there, by readers who did not write them. Its answers
 *    are a file, and this asks it for one verdict and one outcome per row. The rows come from the tracker at the commit the pass names, never
 *    from a list somebody typed, so a row the readers missed is found.
 *
 * Until that file is in the tree the second half is awaited, and what is held is that every document that tells of it says so and that
 * the criterion is not called MET. The checker of citations is the third thing the criterion asks for; it runs where the whole history is.
 *
 * The file: `{"commit": "<40 hex>", "readers": "who read, and that none wrote what they read", "what_was_not_read": "...", "rows": [{"row":
 * "m:1303", "verdict": "...", "outcome": "what became of it"}]}`, where a row is its axis and its line at that commit.
 */
class TheTwoLostVerifierPassesAreFinishedTest extends TestCase
{
    private const HANDOFF = 'docs/gcc/handoffs/2026-11-17-2320-release-readiness-claude-exciting-shannon.md';

    private const RECORD_OF_THE_BATCH = 'docs/gcc/CI_OF_THE_BATCH_OF_2026-11-17.md';

    private const COMPLETENESS_PASS = 'docs/gcc/tools/data/completeness-pass.json';

    private const REGISTER = 'docs/gcc/OWNER_DECISION_REGISTER.md';

    /** The other documents that tell a reader what became of the two passes. */
    private const SAY_WHAT_BECAME_OF_THEM = ['docs/gcc/CODE_COMPLETION_HANDOFF.md', 'docs/gcc/audits/2026-12-18-every-open-row-read-in-its-own-words.md'];

    private const TRACKER = 'docs/gcc/tracker';

    private const CRITERION = 'The lost verifiers finished and the checker is in the repository';

    public function test_every_head_the_handoff_names_has_its_ci_read_again(): void
    {
        $heads = $this->headsTheHandoffNames();
        $record = $this->read(self::RECORD_OF_THE_BATCH);

        $this->assertCount(26, $heads, 'the handoff names 22 heads of this repository and four of the two apps');
        $this->assertSame(1, preg_match('/^## 1\. Per head$.*?(?=^## )/ms', $record, $perHead), self::RECORD_OF_THE_BATCH . ' reads no head');

        foreach ($heads as $name => $head) {
            $this->assertSame(
                1,
                preg_match('/^\| ' . preg_quote($name, '/') . ' \| \[`' . $head . '`\].*$/m', $perHead[0], $row),
                "{$name} at {$head}, which the handoff names, is not in " . self::RECORD_OF_THE_BATCH . '. Its tool writes it again.',
            );
            $this->assertStringNotContainsString('NOT READ', $row[0], "{$name} at {$head} was not read");
        }
    }

    public function test_the_completeness_pass_gives_every_row_that_was_not_met_one_verdict_and_one_outcome(): void
    {
        if (!is_file($this->root() . '/' . self::COMPLETENESS_PASS)) {
            $this->assertThePassIsAwaitedInWords();

            return;
        }

        $pass = json_decode($this->read(self::COMPLETENESS_PASS), true, flags: JSON_THROW_ON_ERROR);
        $rows = $this->rowsNotMetAt((string) $pass['commit']);

        $this->assertGreaterThan(100, count($rows), 'the tracker at that commit was not read');
        $this->assertSame([], $this->whatIsWrongWith($pass, $rows), 'the completeness pass is not finished');
    }

    /** @param array<string, mixed> $change what the pass says instead */
    #[DataProvider('unfinishedPasses')]
    public function test_a_pass_that_leaves_a_row_without_an_answer_is_not_finished(array $change, string $fault): void
    {
        $finished = [
            'readers' => 'two who wrote none of these rows',
            'what_was_not_read' => 'the production database',
            'rows' => [
                ['row' => 'a:1', 'verdict' => 'right as it stands', 'outcome' => 'nothing to do'],
                ['row' => 'b:2', 'verdict' => 'the evidence is stale', 'outcome' => 'corrected on its line'],
            ],
        ];

        $this->assertSame([], $this->whatIsWrongWith($finished, ['a:1', 'b:2']));
        $this->assertSame([$fault], $this->whatIsWrongWith([...$finished, ...$change], ['a:1', 'b:2']));
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function unfinishedPasses(): array
    {
        $first = ['row' => 'a:1', 'verdict' => 'right as it stands', 'outcome' => 'nothing to do'];
        $second = ['row' => 'b:2', 'verdict' => 'the evidence is stale', 'outcome' => 'corrected on its line'];

        return [
            'a row nobody read' => [['rows' => [$first]], 'b:2 has 0 answers'],
            'a row with two answers' => [['rows' => [$first, $second, $second]], 'b:2 has 2 answers'],
            'a row that is not one of those not MET' => [
                ['rows' => [$first, $second, [...$first, 'row' => 'c:3']]],
                'c:3 is no row that was not MET at that commit',
            ],
            'a row with no verdict' => [['rows' => [$first, [...$second, 'verdict' => ' ']]], 'b:2 has no verdict'],
            'a row with no outcome' => [['rows' => [$first, ['row' => 'b:2', 'verdict' => 'the evidence is stale']]], 'b:2 has no outcome'],
            'readers nobody names' => [['readers' => ''], 'the pass does not say: readers'],
            'silence about what was not read' => [['what_was_not_read' => null], 'the pass does not say: what_was_not_read'],
        ];
    }

    public function test_the_rows_a_pass_answers_for_are_those_the_tracker_marks_coded_or_missing(): void
    {
        $this->assertSame(
            ['m:3', 'm:6'],
            $this->rowsNotMetIn('axis-m-security-tests-and-deployment.md', implode("\n", [
                '#### M1-01. a card',
                '- [MET] a row that is done',
                '- [CODED] a row that waits for a run',
                '- a line of prose that says [MISSING]',
                '',
                '  - [MISSING] a row with nothing yet',
            ])),
        );
    }

    public function test_the_checker_of_citations_is_in_the_tree_and_runs_where_the_whole_history_is(): void
    {
        $this->assertFileExists($this->root() . '/docs/gcc/tools/check_citations.php');
        $this->assertStringContainsString(
            'tests/Unit/Ci/AuditCitationsResolveTest.php',
            $this->read('.github/workflows/ci.yml'),
            'a citation is pinned to a commit, so every job with a clone of one commit skips the test that runs the checker',
        );
    }

    private function assertThePassIsAwaitedInWords(): void
    {
        $tracker = implode("\n", array_map(file_get_contents(...), glob($this->root() . '/' . self::TRACKER . '/axis-m-*.md') ?: []));

        $this->assertSame(
            1,
            preg_match('/^\|.*' . preg_quote(basename(self::COMPLETENESS_PASS), '/') . '.*\bawaited\b.*`m:1303`.*\|$/m', $this->read(self::REGISTER)),
            self::COMPLETENESS_PASS . ' is not in the tree, and the row of ' . self::REGISTER . ' for m:1303 does not say that it is awaited',
        );
        foreach (self::SAY_WHAT_BECAME_OF_THEM as $document) {
            $this->assertMatchesRegularExpression(
                '/verifier passes.*completeness pass[^.]*\bits answers are awaited\b/s',
                (string) preg_replace('/\s+/', ' ', $this->read($document)),
                "{$document} speaks of the two passes and does not say that the completeness pass has no answers yet",
            );
        }

        $this->assertSame(
            1,
            preg_match('/^\s*- \[(?!MET)\w+\] ' . preg_quote(self::CRITERION, '/') . '/m', $tracker),
            'the criterion is called MET and one of the two passes has no answers in the tree',
        );
    }

    /**
     * @param array<string, mixed> $pass
     * @param list<string> $rows the rows that were not MET at the commit it names
     *
     * @return list<string>
     */
    private function whatIsWrongWith(array $pass, array $rows): array
    {
        $wrong = [];
        $answers = array_count_values(array_column($pass['rows'], 'row'));

        foreach (['readers', 'what_was_not_read'] as $field) {
            if (trim((string) ($pass[$field] ?? '')) === '') {
                $wrong[] = "the pass does not say: {$field}";
            }
        }

        foreach ($rows as $row) {
            if (($answers[$row] ?? 0) !== 1) {
                $wrong[] = "{$row} has " . ($answers[$row] ?? 0) . ' answers';
            }
        }

        foreach (array_diff(array_keys($answers), $rows) as $row) {
            $wrong[] = "{$row} is no row that was not MET at that commit";
        }

        foreach ($pass['rows'] as $answer) {
            foreach (['verdict', 'outcome'] as $field) {
                if (!is_string($answer[$field] ?? null) || trim($answer[$field]) === '') {
                    $wrong[] = "{$answer['row']} has no {$field}";
                }
            }
        }

        return $wrong;
    }

    /** @return list<string> */
    private function rowsNotMetAt(string $commit): array
    {
        if ($this->git('cat-file', '-e', $commit . '^{commit}') === null) {
            if (trim((string) $this->git('rev-parse', '--is-shallow-repository')) === 'true') {
                $this->markTestSkipped('the clone is shallow, so the tracker cannot be read at the commit the completeness pass names');
            }

            $this->fail("the completeness pass names a commit that is not in the history: {$commit}");
        }

        $tree = (string) $this->git('ls-tree', '--name-only', $commit, self::TRACKER . '/');
        $files = preg_grep('#/axis-[a-z]-[^/]+\.md$#', explode("\n", $tree)) ?: [];

        return array_merge(...array_map(
            fn (string $file): array => $this->rowsNotMetIn(basename($file), (string) $this->git('show', "{$commit}:{$file}")),
            array_values($files),
        ));
    }

    /** @return list<string> how each row is named: its axis and its line */
    private function rowsNotMetIn(string $file, string $text): array
    {
        $rows = preg_grep('/^\s*- \[(?:CODED|MISSING)\] /', explode("\n", $text)) ?: [];

        return array_map(static fn (int $index): string => $file[strlen('axis-')] . ':' . ($index + 1), array_keys($rows));
    }

    /** @return array<string, string> how the record names a head => the head the handoff gives for it */
    private function headsTheHandoffNames(): array
    {
        $handoff = $this->read(self::HANDOFF);
        $heads = [];

        preg_match_all('/^\| #(\d+) \| `[^`]+` \| `([0-9a-f]{8})` \|/m', $handoff, $table, PREG_SET_ORDER);
        preg_match_all('/`#(\d+)` \(`([0-9a-f]{8})`\)/', $handoff, $older, PREG_SET_ORDER);
        preg_match_all('/`(lavkooapp(?:seller)?)#(\d+)` \(`[^`]+`, `([0-9a-f]{8})`/', $handoff, $apps, PREG_SET_ORDER);

        foreach ([...$table, ...$older] as [, $number, $head]) {
            $heads["lavkoo {$number}"] = $head;
        }

        foreach ($apps as [, $repository, $number, $head]) {
            $heads["{$repository} {$number}"] = $head;
        }

        return $heads;
    }

    /** What git answers, or null when it refuses. */
    private function git(string ...$arguments): ?string
    {
        $process = new Process(['git', ...$arguments], $this->root());
        $process->run();

        return $process->isSuccessful() ? $process->getOutput() : null;
    }

    private function read(string $path): string
    {
        $this->assertFileExists($this->root() . '/' . $path);

        return (string) file_get_contents($this->root() . '/' . $path);
    }

    private function root(): string
    {
        return dirname(__DIR__, 3);
    }
}
