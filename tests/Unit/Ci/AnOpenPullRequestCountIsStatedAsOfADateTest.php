<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;

/**
 * The number of OPEN pull requests is a figure that changes with every merge, and no document may state it in the present tense.
 *
 * Nine criteria of the tracker carried a bolded sentence saying that one pull request was open across the three repositories, with the
 * figures of 2026-12-04. By 2026-12-17 the figure was zero: the pull request that reading counted was lavkoo #171, closed unmerged on
 * 2026-12-06, and rounds 24 and 25 opened none. Thirteen days, nine rows, and nothing could notice -- the claim was not wrong when it was
 * written, it was written in a tense that cannot stay true.
 *
 * So the figure is recorded rather than narrated. `docs/gcc/tools/collect_pull_request_landscape.php` counts it with `gh api` and writes
 * `docs/gcc/pull-request-landscape.json`; this guard reads that record and every Markdown document under `docs/`, in every CI job, and
 * holds three rules:
 *
 * 1. The record is internally consistent: three repositories and no others, `ever` equal to merged + closed-unmerged + open, the totals
 *    equal to the sum of the rows, as many open numbers listed as the open count, and a measurement date.
 * 2. No document states the open count with a present-tense verb -- "there is one open pull request", "there are no open pull requests",
 *    whatever the figure. A document may state the count as many times as it likes, as of a date.
 * 3. A document that cites the record by path says the date the record was measured, so a reader can tell how old the figure it
 *    quotes is. Re-collecting the record on a new date therefore forces every document that cites it to be re-read, which is the
 *    whole point: a figure nobody has to update is a figure that goes stale.
 * 4. The OTHER stored index of the same pull requests agrees with it. There are two: this record, and
 *    `docs/gcc/tools/tracker-generator/data/lavkoo-pulls.json`, which `PR_LEDGER.md` and `MERGE_ORDER_BRANCHES.md` are generated from.
 *    On 2026-12-17 they disagreed and nothing noticed: the record counted lavkoo's 232 pull requests with none open, while the ledger's
 *    index -- last fetched on 2026-12-08 -- held 216 and called 46 of them open. Both generated documents then printed 46, one of them
 *    telling the reader it counted "from the remote's own record". Two indexes of one fact is a thing to check, not a thing to trust.
 *
 * ## Why the rule is the tense and not the figure
 *
 * "No document may name a count" would delete the record of what was measured on 2026-12-04 and 2026-11-18, which this programme keeps on
 * purpose -- `MERGE_ORDER.md` and the pull-request-landscape audit are readings, and a reading is not rewritten. What makes a reading safe
 * is that it says when it was taken. The present tense is the one form that cannot be dated, so it is the one form this guard forbids.
 *
 * This file and the collector beside it both quote the forbidden sentence, to say what it was; the rule is over `.md` documents, which is
 * where a reader meets a claim as a claim.
 */
class AnOpenPullRequestCountIsStatedAsOfADateTest extends TestCase
{
    private const RECORD = 'docs/gcc/pull-request-landscape.json';

    private const TOOL = 'docs/gcc/tools/collect_pull_request_landscape.php';

    /** The second stored index of the same pull requests: what `PR_LEDGER.md` and `MERGE_ORDER_BRANCHES.md` are generated from. */
    private const LEDGER_INDEX = 'docs/gcc/tools/tracker-generator/data/lavkoo-pulls.json';

    /** What refreshes that index from the remote, and whose `--check` says in one line when it has gone stale. */
    private const LEDGER_FETCHER = 'docs/gcc/tools/tracker-generator/fetch_lavkoo_pulls.py';

    /** The repository the ledger's index covers; the record covers three. */
    private const LEDGER_REPOSITORY = 'fullstackfull/lavkoo';

    private const DOCUMENTS = 'docs';

    private const BLOCKED_LIST = 'docs/gcc/WHAT-WAITS-ON-SOMEONE-ELSE.md';

    /** The blocked list's class for a criterion whose subject is a set of open pull requests that is now empty. */
    private const VANISHED_CLASS = 'a set of open pull requests that no longer exists';

    /** The repositories the record is about, and the only ones. */
    private const REPOSITORIES = ['fullstackfull/lavkoo', 'fullstackfull/lavkooapp', 'fullstackfull/lavkooappseller'];

    /**
     * A present-tense statement of the open count, in any wording. Matched case-insensitively over each document.
     *
     * `there is|are` is the copula that cannot carry a date. "Sixteen days later one open pull request was left" is the same figure in a
     * tense a reader can place, and passes.
     */
    private const PRESENT_TENSE = '/there\s+(?:is|are)\s+(?:currently\s+|now\s+|still\s+)?'
        . '(?:no|zero|one|two|three|four|five|[0-9]+)\s+open\s+pull\s+requests?/i';

    private function repositoryRoot(): string
    {
        return dirname(__DIR__, 3);
    }

    /** @return array<string, mixed> */
    private function record(): array
    {
        $path = $this->repositoryRoot() . '/' . self::RECORD;

        $this->assertFileExists($path, self::RECORD . ' is missing. Rebuild it with: php ' . self::TOOL . ' > ' . self::RECORD);

        $record = json_decode((string) file_get_contents($path), true);

        $this->assertIsArray($record, self::RECORD . ' is not readable JSON.');

        return $record;
    }

    /** @return array<string, string> path => contents */
    private function documents(): array
    {
        $documents = [];
        $root = $this->repositoryRoot() . '/' . self::DOCUMENTS;

        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));

        foreach ($files as $file) {
            if ($file->isFile() && strtolower($file->getExtension()) === 'md') {
                $documents[substr($file->getPathname(), strlen($this->repositoryRoot()) + 1)] = (string) file_get_contents(
                    $file->getPathname(),
                );
            }
        }

        ksort($documents);

        return $documents;
    }

    /**
     * The blocked list files nine criteria as describing a set of open pull requests that no longer exists, which takes them out of remaining
     * development. That classification rests entirely on this record: the day a pull request is opened, the conflicts, merge order and stacked
     * bases those criteria ask for have a subject again, and filing them as answerable-by-nothing is wrong.
     *
     * So the two are tied here rather than left to agree by luck. If this fails, do not edit the class out of the tool: re-read the nine rows,
     * because something is open.
     *
     * **What it reads, corrected 2026-12-19.** It used to ask whether the list MENTIONS the class, which a summary row of `| ... | 0 |`
     * does even when the class holds nothing -- and the generator prints every declared class, member or not. That made the test fire on
     * the day pull request 233 was opened even though the nine rows had already been re-read and moved into the owner class, which is the
     * remedy the message asks for. It now reads the COUNT out of that row, so it fires on rows actually filed there and not on a declared
     * class standing empty. A row the generator stops printing is not a pass either: a missing row reads as -1 and fails loudly.
     */
    public function test_nothing_is_filed_as_describing_a_vanished_pull_request_world_while_one_is_open(): void
    {
        $blocked = $this->repositoryRoot() . '/' . self::BLOCKED_LIST;

        $this->assertFileExists($blocked);

        $open = (int) ($this->record()['totals']['open'] ?? -1);

        $list = (string) file_get_contents($blocked);

        if (!str_contains($list, self::VANISHED_CLASS)) {
            $this->assertTrue(true, 'the class is not declared at all, so there is nothing for an open pull request to contradict');

            return;
        }

        $filed = preg_match('/^\| ' . preg_quote(self::VANISHED_CLASS, '/') . ' \| (\d+) \|$/m', $list, $row) === 1
            ? (int) $row[1]
            : -1;

        $this->assertGreaterThanOrEqual(
            0,
            $filed,
            self::BLOCKED_LIST . ' names "' . self::VANISHED_CLASS . '" but its summary table has no row giving that class a count, so this '
                . 'test cannot tell how many criteria are filed there. Regenerate the list, and if the generator stopped printing a row per '
                . 'class, teach this test the new shape rather than deleting the check.',
        );

        if ($filed === 0) {
            $this->assertTrue(true, 'the class holds nothing, so there is nothing for an open pull request to contradict');

            return;
        }

        $this->assertSame(
            0,
            $open,
            self::BLOCKED_LIST . ' files criteria under "' . self::VANISHED_CLASS . '" while ' . self::RECORD . ' counts ' . $open
                . ' open pull request(s). Re-read those rows: what they ask about exists again.',
        );
    }

    public function test_the_record_counts_the_three_repositories_and_adds_up(): void
    {
        $record = $this->record();

        $this->assertMatchesRegularExpression(
            '/^\d{4}-\d{2}-\d{2}$/',
            (string) ($record['measured'] ?? ''),
            self::RECORD . ' must say the date it was measured, because that date is what makes the figure safe to state.',
        );
        $this->assertSame([], $record['counted_short'] ?? null, self::RECORD . ' reports a repository counted short; raise PAGES in '
            . self::TOOL . ' and collect it again.');
        $this->assertSame(
            self::REPOSITORIES,
            array_keys((array) ($record['repositories'] ?? [])),
            self::RECORD . ' must count exactly the three repositories of this programme.',
        );

        $totals = ['ever' => 0, 'merged' => 0, 'closed_unmerged' => 0, 'open' => 0];

        foreach ((array) $record['repositories'] as $repository => $counts) {
            $this->assertSame(
                (int) $counts['ever'],
                (int) $counts['merged'] + (int) $counts['closed_unmerged'] + (int) $counts['open'],
                $repository . ": every pull request ever opened is merged, closed unmerged or open, and these figures do not add up.",
            );
            $this->assertCount(
                (int) $counts['open'],
                (array) $counts['open_numbers'],
                $repository . ': the open count and the list of open pull request numbers disagree.',
            );

            foreach (array_keys($totals) as $key) {
                $totals[$key] += (int) $counts[$key];
            }
        }

        $this->assertSame($totals, array_map('intval', (array) $record['totals']), self::RECORD . "'s totals are not the sum of its rows.");
    }

    public function test_no_document_states_the_open_count_in_the_present_tense(): void
    {
        $offenders = [];

        foreach ($this->documents() as $path => $contents) {
            foreach (explode("\n", $contents) as $number => $line) {
                if (preg_match(self::PRESENT_TENSE, $line) === 1) {
                    $offenders[] = $path . ':' . ($number + 1) . ' -- ' . trim(substr($line, 0, 160));
                }
            }
        }

        $this->assertSame([], $offenders, "A document states how many pull requests are open, in a tense that cannot be dated and so "
            . "cannot stay true. Nine tracker rows did this for thirteen days. Say it as of a date instead -- \"a count of "
            . "<date> gives N open\" -- and cite " . self::RECORD . ":\n" . implode("\n", $offenders));
    }

    /**
     * A present-tense claim can also span the line break a Markdown paragraph is wrapped at, which is how prose in this repository is
     * written, so the same rule is applied to each document with its line breaks flattened.
     */
    public function test_the_present_tense_rule_reads_across_a_wrapped_line(): void
    {
        $offenders = [];

        foreach ($this->documents() as $path => $contents) {
            $flattened = preg_replace('/\s+/', ' ', $contents) ?? '';

            if (preg_match(self::PRESENT_TENSE, $flattened, $found) === 1) {
                $offenders[] = $path . ' -- ' . $found[0];
            }
        }

        $this->assertSame([], $offenders, "A document states the open pull request count in the present tense across a wrapped line:\n"
            . implode("\n", $offenders));
    }

    public function test_a_document_that_cites_the_record_says_the_date_the_record_was_measured(): void
    {
        $record = $this->record();
        $measured = (string) $record['measured'];
        $citing = [];
        $undated = [];

        foreach ($this->documents() as $path => $contents) {
            if (!str_contains($contents, self::RECORD)) {
                continue;
            }

            $citing[] = $path;

            if (!str_contains($contents, $measured)) {
                $undated[] = $path;
            }
        }

        $this->assertNotSame([], $citing, 'Nothing cites ' . self::RECORD . '. The record exists so that the prose can point at it; if no '
            . 'document does, the figure is back to being narrated.');
        $this->assertSame([], $undated, "A document cites the pull-request record without saying when the record was measured, so a "
            . "reader cannot tell how old the figure it quotes is. The record says " . $measured . "; re-read each of these against it "
            . "and date what it states:\n" . implode("\n", $undated));
    }

    public function test_the_tool_that_writes_the_record_is_in_the_tree_and_runs_by_hand(): void
    {
        $tool = $this->repositoryRoot() . '/' . self::TOOL;

        $this->assertFileExists($tool, self::RECORD . ' must be reproducible, and ' . self::TOOL . ' is what reproduces it.');

        $source = (string) file_get_contents($tool);

        $this->assertStringContainsString('gh api', $source, self::TOOL . ' must read the figure from GitHub, not from a document.');
        $this->assertStringContainsString(
            self::RECORD,
            $source,
            self::TOOL . ' must name the file it writes, so a reader of either finds the other.',
        );
    }

    /**
     * The two stored indexes of lavkoo's pull requests are counts of one fact, so they agree or one of them is stale.
     *
     * This is the case that would have caught the drift of 2026-12-08 to 2026-12-18. `PR_LEDGER.md` said 46 were open and
     * `MERGE_ORDER_BRANCHES.md` said it too, in a sentence its generator writes; both read {@see self::LEDGER_INDEX}, and that index had
     * not been fetched for ten days. The landscape record was collected on 2026-12-17 and had it right. Nothing compared them.
     *
     * It counts the ledger's index into the record's own four classes rather than trusting a figure written anywhere: `ever` is its rows,
     * `merged` the rows with a merge date, `open` the rows whose state is open, and `closed_unmerged` the rest.
     */
    public function test_the_two_stored_indexes_of_the_same_pull_requests_agree(): void
    {
        $index = $this->repositoryRoot() . '/' . self::LEDGER_INDEX;

        $this->assertFileExists($index, self::LEDGER_INDEX . ' is missing, and ' . self::LEDGER_FETCHER . ' is what writes it.');

        $rows = json_decode((string) file_get_contents($index), true);

        $this->assertIsArray($rows, self::LEDGER_INDEX . ' is not readable JSON.');
        $this->assertNotSame([], $rows, self::LEDGER_INDEX . ' holds no pull requests.');

        $merged = 0;
        $open = 0;

        foreach ($rows as $pull) {
            $merged += ($pull['merged_at'] ?? null) === null ? 0 : 1;
            $open += ($pull['state'] ?? '') === 'open' ? 1 : 0;
        }

        $counted = [
            'ever' => count($rows),
            'merged' => $merged,
            'open' => $open,
            'closed_unmerged' => count($rows) - $merged - $open,
        ];

        $recorded = array_map('intval', (array) ($this->record()['repositories'][self::LEDGER_REPOSITORY] ?? []));

        foreach ($counted as $class => $figure) {
            $this->assertSame(
                $recorded[$class] ?? -1,
                $figure,
                self::LEDGER_INDEX . " counts $figure pull requests as \"$class\" where " . self::RECORD . ' counts '
                    . ($recorded[$class] ?? -1) . ", measured " . (string) $this->record()['measured'] . '. One of the two is stale, and '
                    . 'PR_LEDGER.md and MERGE_ORDER_BRANCHES.md are generated from the first of them. Refresh whichever is older -- '
                    . 'python3 ' . self::LEDGER_FETCHER . ' (its --check names what is missing), or php ' . self::TOOL . ' > '
                    . self::RECORD . " -- then regenerate both documents. Do not edit either index by hand.",
            );
        }
    }

    /**
     * And the fetcher behind that index is in the tree, reads the remote, and offers the `--check` the failure above tells a reader to run.
     */
    public function test_the_fetcher_behind_the_ledgers_index_is_in_the_tree_and_can_report_its_own_staleness(): void
    {
        $fetcher = $this->repositoryRoot() . '/' . self::LEDGER_FETCHER;

        $this->assertFileExists($fetcher, self::LEDGER_INDEX . ' must be reproducible, and this is what reproduces it.');

        $source = (string) file_get_contents($fetcher);

        $this->assertStringContainsString(
            "'gh', 'api'",
            $source,
            self::LEDGER_FETCHER . ' must read the pull requests from GitHub rather than from a document. It calls the CLI as an argument '
                . 'list, not as a shell string, which is why this looks for the list and not for "gh api".',
        );
        $this->assertStringContainsString('--check', $source, self::LEDGER_FETCHER . ' must offer the --check this guard sends a reader to.');
    }
}
