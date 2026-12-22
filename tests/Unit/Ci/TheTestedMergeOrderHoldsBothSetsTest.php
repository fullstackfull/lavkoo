<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;

/**
 * "A tested merge order covers the security set and the GCC chain together" (`axis-m`:1172), and it is the order the documents name.
 *
 * Two documents each published an order, and they contradict each other. `MERGE_ORDER.md` section 3 suggested four waves with the GCC
 * chain last; nobody ever built that tree. The all-in-one integration of 2026-11-18 joined the two sets first, then merged every other pull
 * request on top one after another, and run 293 ran on the tree that made. A reader who opens the first has to be sent to the second.
 *
 * The words are read everywhere. The order itself is read from the history: that `8598331b` was built by exactly the merges of the record's
 * table, in the order the table gives, on a base holding both sets. `main` was not built by those merges, and the record has to say so, so
 * the way both sets reached `main` is read as well. A clone of one commit cannot answer any of that, and the cases skip there and say why;
 * the job `history-and-app-repositories` clones the whole history and fails on a skip.
 */
class TheTestedMergeOrderHoldsBothSetsTest extends TestCase
{
    private const RECORD = 'docs/gcc/audits/2026-11-18-all-in-one-integration/README.md';

    private const PLAN = 'docs/gcc/MERGE_ORDER.md';

    private const SECURITY_SET = '47b78ab8';

    private const GCC_CHAIN = '8ff34109';

    /** The commit both sets were joined in, before the first merge of the table. */
    private const BOTH_SETS = 'f6fb03af';

    private const TESTED_HEAD = '8598331b';

    private const TESTED_BY = 'run 293 (id 44277028272)';

    /** The merge that brought both sets into `main`, and the later one of the tested branch itself, which changed no file. */
    private const REACHED_MAIN_IN = 'ebe35e87';

    private const THE_BRANCH_MERGED_LATER = 'a2a5293f';

    public function test_the_record_names_the_tested_tree_the_run_and_how_the_work_reached_main(): void
    {
        $record = $this->contentsOf(self::RECORD);

        foreach ([
            '**Base:** `gcc/release/security-gcc-integration-ci` (`' . self::BOTH_SETS . '`)',
            '`' . self::SECURITY_SET . '`',
            '`' . self::GCC_CHAIN . '`',
            self::TESTED_BY . ' ran on `' . self::TESTED_HEAD . '`',
            '`main` was not built by these merges',
            '`' . self::REACHED_MAIN_IN . '`',
            '`' . self::THE_BRANCH_MERGED_LATER . '`',
        ] as $said) {
            $this->assertStringContainsString($said, $record, self::RECORD . ' no longer says what a reader checks the merge order by');
        }

        $this->assertGreaterThan(40, count($this->mergesOfTheRecord()), 'the table was read short, so nothing below would mean anything');
    }

    public function test_the_waves_that_were_never_built_send_a_reader_to_the_order_that_was_tested(): void
    {
        $section = $this->sectionOf(document: self::PLAN, heading: 'Suggested waves');

        $this->assertMatchesRegularExpression('/\bSuperseded\b.*\bnever tested\b/', $section);
        $this->assertStringContainsString('(audits/2026-11-18-all-in-one-integration/README.md#merges-in-order)', $section);
        $this->assertStringContainsString('`' . self::TESTED_HEAD . '`', $section);
        $this->assertMatchesRegularExpression('/^## Merges in order$/m', $this->contentsOf(self::RECORD), 'the heading that link leads to has gone');
    }

    public function test_the_tested_head_was_built_by_the_merges_of_the_table_in_its_order(): void
    {
        $this->skipUnlessTheHistoryIsHere();

        $built = [];
        $merges = $this->gitLines('log --first-parent --merges --reverse --format=%h%x09%s ' . self::BOTH_SETS . '..' . self::TESTED_HEAD);

        foreach ($merges as $line) {
            [$commit, $subject] = explode("\t", $line, 2);
            preg_match('/merge PR (\d+) \(([^,)]+)/', $subject, $named);
            $built[] = [substr($commit, 0, 8), (int) ($named[1] ?? 0), $named[2] ?? $subject];
        }

        $this->assertSame(
            $this->mergesOfTheRecord(),
            $built,
            'the merges that built ' . self::TESTED_HEAD . ', the tree ' . self::TESTED_BY . ' tested, are not the table of the record',
        );
    }

    public function test_the_merges_stand_on_a_base_that_holds_both_sets(): void
    {
        $this->skipUnlessTheHistoryIsHere();

        $joined = explode(' ', $this->git('log -1 --format=%P ' . self::BOTH_SETS . '^'));

        $this->assertSame(
            [self::GCC_CHAIN, self::SECURITY_SET],
            array_map(static fn (string $parent): string => substr($parent, 0, 8), $joined),
            'the base is no longer one commit on top of the merge of the two sets',
        );
        $this->assertStringStartsWith(
            self::BOTH_SETS,
            $this->git('rev-parse ' . $this->mergesOfTheRecord()[0][0] . '^1'),
            'the first merge of the table does not stand on the base',
        );
    }

    public function test_both_sets_reached_main_in_one_merge_and_the_branch_itself_brought_nothing_more(): void
    {
        $this->skipUnlessTheHistoryIsHere();

        foreach ([self::SECURITY_SET, self::GCC_CHAIN, self::TESTED_HEAD] as $commit) {
            $this->assertFalse($this->isIn($commit, self::REACHED_MAIN_IN . '^1'), $commit . ' was in main before ' . self::REACHED_MAIN_IN);
            $this->assertTrue($this->isIn($commit, self::REACHED_MAIN_IN . '^2'), $commit . ' is not in what ' . self::REACHED_MAIN_IN . ' merged');
        }

        $this->assertTrue($this->isIn(self::REACHED_MAIN_IN, 'HEAD'), 'this checkout does not stand on the main those sets are in');
        $this->assertSame(
            '',
            $this->git('diff --name-only ' . self::THE_BRANCH_MERGED_LATER . '^1 ' . self::THE_BRANCH_MERGED_LATER),
            'the record says the merge of the branch itself changed no file',
        );
    }

    /**
     * The table "Merges in order", a row as what the history can be compared with.
     *
     * @return list<array{0: string, 1: int, 2: string}> the merge commit, the pull request and its branch
     */
    private function mergesOfTheRecord(): array
    {
        preg_match_all(
            '/^\| (\d+) \| \[#(\d+)\]\([^)]*\) \| `([^`]+)` \| `([0-9a-f]{8})` \|/m',
            $this->sectionOf(document: self::RECORD, heading: 'Merges in order'),
            $rows,
            PREG_SET_ORDER,
        );

        $this->assertSame(range(1, count($rows)), array_map(static fn (array $row): int => (int) $row[1], $rows), 'a row of the table is missing');

        return array_map(static fn (array $row): array => [$row[4], (int) $row[2], $row[3]], $rows);
    }

    private function skipUnlessTheHistoryIsHere(): void
    {
        if ($this->git('rev-parse --is-shallow-repository') !== 'false') {
            $this->markTestSkipped('the clone is shallow, so the merges that built ' . self::TESTED_HEAD . ' cannot be read here');
        }
    }

    private function isIn(string $commit, string $tree): bool
    {
        exec($this->command('merge-base --is-ancestor ' . escapeshellarg($commit) . ' ' . escapeshellarg($tree)), $ignored, $status);

        return $status === 0;
    }

    private function git(string $arguments): string
    {
        return implode("\n", $this->gitLines($arguments));
    }

    /** @return list<string> */
    private function gitLines(string $arguments): array
    {
        exec($this->command($arguments), $lines);

        return $lines;
    }

    private function command(string $arguments): string
    {
        return 'git -C ' . escapeshellarg(dirname(__DIR__, 3)) . ' ' . $arguments . ' 2>/dev/null';
    }

    /** The text under one second-level heading, up to the next. */
    private function sectionOf(string $document, string $heading): string
    {
        $found = preg_match('/^## [^\n]*' . preg_quote($heading, '/') . '[^\n]*\n(.*?)(?=^## |\z)/ms', $this->contentsOf($document), $section);

        $this->assertSame(1, $found, $document . ' has no section "' . $heading . '"');

        return $section[1];
    }

    private function contentsOf(string $document): string
    {
        return (string) file_get_contents(dirname(__DIR__, 3) . '/' . $document);
    }
}
