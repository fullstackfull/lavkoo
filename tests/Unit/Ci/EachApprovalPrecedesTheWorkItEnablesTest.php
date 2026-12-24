<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/**
 * "Each owner approval precedes the work it enables" (`axis-m`:1387), and where one did not, the record says so.
 *
 * The order is git history, and most jobs of CI run on a clone of one commit. So the measurement belongs to a tool,
 * `docs/gcc/tools/each_approval_precedes_its_work.php`, and this holds four things about it:
 *
 *  - **Nothing is left out.** Every approval document, every dated heading of `DECISIONS.md`, `OWNER_DECISION_REGISTER.md` and `STATUS.md`,
 *    and every sentence there that gives the owner's answer a date is placed against its work, or listed with the reason it cannot be. This
 *    is read from the documents, so it runs everywhere.
 *  - **The answer comes from the history.** The tool is run in a small repository made here, where the right answer is known: an approval
 *    written after its merge is a counter-example whatever date it carries, and a claim the history does not bear out is refused.
 *  - **The real history, in three repositories.** No approval document is younger than its work, and every merge into `main` since
 *    2026-11-23 stands on the page with what it rests on.
 *  - **A counter-example stays one.** The page is what the tool writes, and the merges that had nothing written before them are named here
 *    too, so that none of them can be given a kinder word unnoticed.
 *
 * A case that needs the history skips on a shallow clone, and one that needs an app where it is not beside this repository. They do not
 * pass there. The job `history-and-app-repositories` clones all three repositories whole and fails on a skip.
 */
class EachApprovalPrecedesTheWorkItEnablesTest extends TestCase
{
    private const TOOL = 'docs/gcc/tools/each_approval_precedes_its_work.php';

    private const LEDGER = 'docs/gcc/tools/data/approvals-and-merges.json';

    private const PAGE = 'docs/gcc/WHAT-EACH-MERGE-RESTS-ON.md';

    private const REGISTER = 'docs/gcc/OWNER_DECISION_REGISTER.md';

    /** The approval documents as they stand. A fifth is discovered by the tool, and this list is what a reader can be told is covered today. */
    private const APPROVALS = [
        'docs/gcc/AUTONOMOUS_DEVELOPMENT_CHARTER.md' => 'the kind of work it names',
        'docs/gcc/PHASE0-B-SAUDI-REGRESSION-CI-AUTHORIZATION.md' => 'the head it cites and the branch it names',
        'docs/gcc/PHASE0-COUPON-GTE-SELLER-VERSION-OWNER-APPROVAL.md' => 'the head it cites and the branch it names',
        'docs/gcc/PHASE0-D01B-LIMITED-AUTHORIZATION.md' => 'the output directory it names',
    ];

    /** The merges into `main` before which nothing had been written that allowed them, by repository. */
    private const COUNTER_EXAMPLES = [
        'lavkoo' => [
            'ebe35e87', 'a75ee775', '66d2b805', 'fb7753af', '32b90e98',
            'dd06beaa', '8feba418', '6e6d4ea4', '93551da3', '47b612a9', '1a47e320', '1684e835',
            // The thirty of 2026-12-24, on the owner's words of that hour, which were written down after them.
            '244443a3', 'af93a325', '635347cd', '1a15927f', '242069f2', '78c91ea1', '19dccc34', 'cb680e10', '599d7c56', 'b8f64003',
            'f8a8f328', '64233ab1', '848c5fdd', 'df1499aa', '5fcee25d', 'b1b47059', '8c629067', '1f7829c1', '3bdb2f20', '87ed3318',
            '02f58d23', '187d637f', 'dab94496', 'e2c290df', '16d716e9', 'f5b7cb6e', '2a642245', 'f41204f7', '310bb472', '13699359',
        ],
        'lavkooapp' => ['9743e5ed', '0ef7f9c8', '92ebd6de', 'aa2cbc87', '5389391d', 'e5134be2', '886253ad'],
        'lavkooappseller' => ['2fba4835', '6c976267', '142feb57', 'f6c402b5', '3432d5d1'],
    ];

    private const KINDS = ['an approval written before it', 'words only', '**COUNTER-EXAMPLE**'];

    /** Two commits on `main` in the small repository, an hour apart, start here. */
    private const FIRST_HOUR = '2030-01-01T08:00:00Z';

    private static ?array $measured = null;

    private ?string $small = null;

    private int $commits = 0;

    protected function tearDown(): void
    {
        if ($this->small !== null) {
            (new Process(['rm', '-rf', $this->small]))->run();
        }

        parent::tearDown();
    }

    public function test_every_approval_is_read_by_the_tool_and_names_what_its_work_is_found_by(): void
    {
        $approvals = $this->measured()['approvals'];

        foreach (self::APPROVALS as $approval => $foundBy) {
            $this->assertArrayHasKey(
                $approval,
                $approvals,
                "{$approval} is an owner approval and the tool did not read it. Either it was renamed, or its name no longer says it is an "
                . 'approval: the tool finds them by name (AUTHORIZATION, APPROVAL or CHARTER).',
            );
            $this->assertSame(
                $foundBy,
                $approvals[$approval]['placed_by'],
                "{$approval} no longer names {$foundBy}, so the tool cannot place it, or places it by something else.",
            );
        }

        foreach ($approvals as $path => $record) {
            $this->assertSame(
                [],
                $record['branches']['unclassified'],
                "{$path} names a branch on a line that is neither work nor context to the tool, so its work would be left out in silence. The "
                . 'line has to say which it is, or the two phrase lists of the tool need its words.',
            );
        }
    }

    public function test_every_dated_approval_of_the_three_records_is_placed_or_listed_with_its_reason(): void
    {
        $measured = $this->measured();

        $this->assertSame(
            [],
            $measured['not_listed'],
            'An approval with a date is neither placed against its work nor listed. Give each line its entry in ' . self::LEDGER . ': `work`, '
            . 'the commits it allowed, `not_placed`, the reason the history cannot place it, or `approves_nothing`, what it is instead.',
        );
        $this->assertSame([], $measured['not_in_the_document'], self::LEDGER . ' names a heading or a sentence that its document no longer holds.');
        $this->assertSame(
            [],
            $measured['neither_placed_nor_explained'],
            'An entry says what it allowed, why the history cannot place it, or that it approves nothing. One of the three.',
        );

        $documents = array_count_values(array_column($measured['dated_approvals'], 'in'));

        foreach (['docs/gcc/DECISIONS.md', self::REGISTER, 'docs/gcc/STATUS.md'] as $record) {
            $this->assertGreaterThan(0, $documents[$record] ?? 0, "Nothing of {$record} was read, so nothing above says anything about it.");
        }
    }

    public function test_a_dated_approval_that_nobody_placed_or_listed_is_named(): void
    {
        $this->makeASmallRepository();
        $status = 'docs/gcc/STATUS.md';
        $this->append($status, "\n### 2030-02-02 — One more approval\n");
        $this->append(self::REGISTER, "\nThe owner approved it on 2030-03-03, in a sentence and not in a heading.\n");
        $this->append($status, "\n## What happened on 2030-04-04\n");
        $ledger = $this->smallLedger();
        $day = ['date' => '2030-02-02'];
        $ledger['approvals'][] = ['key' => 'silent', 'in' => self::REGISTER, 'sentence' => 'in a sentence and not in a heading', ...$day];
        $ledger['approvals'][] = ['key' => 'gone', 'in' => $status, 'heading' => '2029', 'not_placed' => 'It is gone.', ...$day];
        $both = ['not_placed' => 'It allowed a document.', 'approves_nothing' => 'It is a report.'];
        $ledger['approvals'][] = ['key' => 'both', 'in' => self::REGISTER, 'sentence' => 'in a sentence and not in a heading', ...$both, ...$day];
        $this->writeLedger($ledger);

        $measured = $this->measuredBy($this->small);

        $this->assertSame(
            [
                self::REGISTER . ':3 an answer of the owner dated 2030-03-03, a day on which no approval is listed',
                'docs/gcc/STATUS.md:3 2030-02-02 — One more approval',
            ],
            $measured['not_listed'],
            'the heading and the sentence are both approvals nobody placed; the report of a day is not one.',
        );
        $this->assertSame(['docs/gcc/STATUS.md: "2029"'], $measured['not_in_the_document']);
        $this->assertSame(['silent', 'both'], $measured['neither_placed_nor_explained']);
        $this->assertSame(1, $this->tool($this->small, '--check')->getExitCode(), 'the tool has to fail on any one of these.');
    }

    /** A question that waits for the owner has a date as well, and a sentence that says he answered on that day is about something else. */
    public function test_a_day_that_holds_only_an_open_question_covers_no_sentence_about_an_answer(): void
    {
        $this->makeASmallRepository();
        $this->append('docs/gcc/STATUS.md', "\n### 2030-05-05 — An open question\n\nThe owner approved the third wave on 2030-05-05.\n");
        $question = ['key' => 'question', 'in' => 'docs/gcc/STATUS.md', 'heading' => '2030-05-05 — An open question', 'date' => '2030-05-05'];
        $ledger = $this->smallLedger();
        $this->writeLedger([...$ledger, 'approvals' => [...$ledger['approvals'], [...$question, 'approves_nothing' => 'It waits for an answer.']]]);

        $this->assertSame(
            ['docs/gcc/STATUS.md:5 an answer of the owner dated 2030-05-05, a day on which no approval is listed'],
            $this->measuredBy($this->small)['not_listed'],
        );
        $this->assertSame(1, $this->tool($this->small, '--check')->getExitCode());

        $this->writeLedger([...$ledger, 'approvals' => [...$ledger['approvals'], [...$question, 'not_placed' => 'It allowed a document.']]]);

        $this->assertSame([], $this->measuredBy($this->small)['not_listed'], 'an approval of that day is what the sentence can be about.');
    }

    public function test_an_approval_written_after_its_merge_is_a_counter_example_whatever_date_it_carries(): void
    {
        $this->makeASmallRepository();
        $written = $this->tool($this->small, '--write');
        $approvals = $this->measuredBy($this->small)['dated_approvals'];

        $this->assertSame(
            ['first' => 'before', 'second' => 'after', 'at once' => 'same commit'],
            array_map(static fn (array $approval): string => $approval['standing'], $approvals),
            'all three headings carry one date, and only the commits say which approval came first.',
        );
        $this->assertSame(0, $written->getExitCode(), $written->getOutput());

        $page = (string) file_get_contents($this->small . '/' . self::PAGE);

        foreach ([
            'first" .*\| Written 1 h 0 min before `\w{8}` \(the first merge\)\. \|$',
            'second" .*\*\*COUNTER-EXAMPLE\.\*\* Written down 1 h 0 min after `\w{8}` \(the second merge\)\. \|$',
            'carried out at once" .*\| No order to read in `\w{8}` ',
        ] as $row) {
            $this->assertMatchesRegularExpression('/^\|.*Owner decision: ' . $row . '/m', $page);
        }
        $this->assertSame(0, $this->tool($this->small, '--check')->getExitCode(), 'a counter-example that is written as one is no failure.');

        file_put_contents($this->small . '/' . self::PAGE, str_replace('**COUNTER-EXAMPLE.** ', '', $page));

        $this->assertSame(1, $this->tool($this->small, '--check')->getExitCode(), 'the page was made kinder by hand and the tool said nothing.');
    }

    /** @return array<string, array{0: array<string, string>|null, 1: string}> what the second merge is said to rest on, and the answer */
    public static function claimsTheHistoryDoesNotBearOut(): array
    {
        return [
            'an approval that was written after it' => [
                ['rests_on' => 'approval', 'approval' => 'second'],
                'is said to rest on an approval written before it, and `second` was not',
            ],
            'an approval nobody listed' => [['rests_on' => 'approval', 'approval' => 'third'], 'leans on `third`, which is not listed'],
            'words its message does not hold' => [
                ['rests_on' => 'words', 'quoted_in' => 'itself', 'quote' => 'the owner said so'],
                'does not say "the owner said so"',
            ],
            'words that were said later' => [
                ['rests_on' => 'words', 'quoted_in' => 'the second approval', 'quote' => 'the second approval'],
                'are not on `main` before',
            ],
            'an approval that does not name it, without saying so' => [
                ['rests_on' => 'words', 'approval' => 'first'],
                'does not say why `first` proves no order',
            ],
            'nothing, without a reason' => [['rests_on' => 'counter-example'], 'is a counter-example and does not say why'],
            'an approval nobody can look up' => [['rests_on' => 'approval'], 'names neither an approval nor the message that quotes one'],
            'no entry at all' => [null, '1 merge(s) after'],
            'an approval, when all there is is a message that quotes one' => [
                ['rests_on' => 'approval', 'quoted_in' => 'itself', 'quote' => 'the second merge'],
                'names a message that quotes one: those are words only',
            ],
            'an approval, with an older one beside the message' => [
                ['rests_on' => 'approval', 'approval' => 'first', 'quoted_in' => 'itself', 'quote' => 'the second merge'],
                'names a message that quotes one: those are words only',
            ],
            'an entry that approves nothing' => [['rests_on' => 'approval', 'approval' => 'question'], 'leans on `question`, which approves nothing'],
            'an approval for another branch' => [
                ['rests_on' => 'approval', 'approval' => 'one branch'],
                'leans on `one branch`, which is for the branch `release/one` alone',
            ],
            'words for another branch, with a reason' => [
                ['rests_on' => 'words', 'approval' => 'one branch', 'short_of' => 'It came from a branch of its own.'],
                'leans on `one branch`, which is for the branch `release/one` alone',
            ],
        ];
    }

    public function test_an_approval_for_one_branch_allows_the_merge_that_names_it(): void
    {
        $this->makeASmallRepository();
        $ledger = $this->smallLedger();
        $ledger['approvals'][0]['only_for_branch'] = 'the first merge';
        $this->writeLedger($ledger);

        $this->assertSame([], $this->measuredBy($this->small)['merges']['lavkoo']['problems']);
    }

    #[DataProvider('claimsTheHistoryDoesNotBearOut')]
    public function test_no_merge_is_said_to_rest_on_more_than_the_history_shows(?array $claim, string $answer): void
    {
        $this->makeASmallRepository();
        $ledger = $this->smallLedger();
        $older = array_diff_key($ledger['approvals'][0], ['work' => true]);
        $ledger['approvals'][] = [...$older, 'key' => 'question', 'approves_nothing' => 'It is a question.'];
        $ledger['approvals'][] = [...$ledger['approvals'][0], 'key' => 'one branch', 'only_for_branch' => 'release/one'];
        $second = array_pop($ledger['merges']['lavkoo']['groups']);

        if ($claim !== null) {
            if (($claim['quoted_in'] ?? 'itself') !== 'itself') {
                $claim['quoted_in'] = $this->commitSaying($claim['quoted_in']);
            }

            $ledger['merges']['lavkoo']['groups'][] = ['from' => $second['from'], 'to' => $second['to'], ...$claim];
        }

        $this->writeLedger($ledger);

        $checked = $this->tool($this->small, '--check');

        $this->assertSame(1, $checked->getExitCode(), "the claim was believed:\n" . $checked->getOutput());
        $this->assertStringContainsString($answer, $checked->getOutput());
    }

    public function test_a_merge_that_took_main_as_its_second_parent_hides_no_merge_before_it(): void
    {
        $this->makeASmallRepository();
        $ledger = $this->smallLedger();
        $formerHead = trim($this->git('rev-parse', '--short=8', 'main'));
        $this->git('checkout', '-q', '-b', 'a-line-of-its-own', $this->commitSaying('the documents'));
        $this->write('app/of-its-own.php', "<?php\n");
        $this->commit('work on that line');
        $this->git('merge', '-q', '--no-ff', '-m', 'main joined to that line', 'main');
        $this->git('branch', '-q', '-f', 'main', 'a-line-of-its-own');
        $this->git('update-ref', 'refs/remotes/origin/main', 'main');
        $this->writeLedger($ledger);

        $this->assertSame(1, $this->measuredBy($this->small)['merges']['lavkoo']['later'], 'the list ends before a merge that is on `main`.');

        $joined = $this->commitSaying('main joined to that line');
        $ledger['merges']['lavkoo']['to'] = $joined;
        $ledger['merges']['lavkoo']['groups'][] = ['from' => $joined, 'to' => $joined, 'rests_on' => 'counter-example', 'why' => 'It has none.'];
        $this->writeLedger($ledger);

        $this->assertStringContainsString(
            'does not follow the group before it on `main`',
            $this->tool($this->small, '--check')->getOutput(),
            'the first parents of that merge lead away from `main`, and the tool has to say that it lost the merges before it.',
        );

        $ledger['merges']['lavkoo']['through'] = [$formerHead];
        $this->writeLedger($ledger);
        $merges = $this->measuredBy($this->small)['merges']['lavkoo'];

        $this->assertSame([], $merges['problems']);
        $this->assertSame(0, $merges['later']);
        $this->assertSame(
            ['the first merge', 'the second merge', 'main joined to that line'],
            array_column(array_merge(...array_column($merges['groups'], 'merges')), 'subject'),
        );
        $this->assertSame(2, $merges['straight'], 'the two approvals written after the second merge are on `main`; the work on that line is not.');
    }

    public function test_an_approval_document_that_names_nothing_is_not_passed_off_as_placed(): void
    {
        $this->makeASmallRepository();
        $this->write('docs/gcc/SMALL-AUTHORIZATION.md', "The owner allows the work.\n");
        $this->write('docs/gcc/audits/2030-01-01-0800-small-report/README.md', "A report.\n");
        $this->commit('a report');
        $this->write('docs/gcc/LATE-AUTHORIZATION.md', "Reports go to `docs/gcc/audits/YYYY-MM-DD-HHMM-small-report/`.\n");
        $this->commit('the permission for that report');

        $approvals = $this->measuredBy($this->small)['approvals'];

        $this->assertStringStartsWith('not placeable', $approvals['docs/gcc/SMALL-AUTHORIZATION.md']['verdict']);
        $this->assertStringStartsWith('FAILS: 1 commit(s)', $approvals['docs/gcc/LATE-AUTHORIZATION.md']['verdict']);
        $this->assertStringContainsString(
            'LATE-AUTHORIZATION.md is dated after work it enables',
            $this->tool($this->small, '--check')->getOutput(),
        );
    }

    public function test_no_approval_is_dated_after_the_work_it_enables(): void
    {
        $measured = $this->measuredWithItsHistory();

        foreach (array_keys(self::APPROVALS) as $approval) {
            $this->assertStringStartsWith(
                'precedes the work',
                $measured['approvals'][$approval]['verdict'],
                "{$approval} is not shown to be older than its work. If a branch it names is missing, fetch every branch of the remote.",
            );
        }

        foreach ($measured['approvals'] as $path => $record) {
            $this->assertSame([], $record['violations'], "{$path} is dated AFTER work it enables.");
        }
    }

    public function test_every_merge_into_main_of_23_and_24_november_is_on_the_page_with_what_it_rests_on(): void
    {
        $this->measuredWithItsHistory();
        $merges = array_filter(
            $this->mergesOf($this->repositoryRoot(), 'lavkoo'),
            static fn (int $landed): bool => in_array(gmdate('Y-m-d', $landed), ['2026-11-23', '2026-11-24'], true),
        );

        $this->assertCount(135, $merges, 'the first-parent line of `main` holds 127 merges of the first day and 8 of the second.');
        $this->assertStandsOnThePage('lavkoo', array_keys($merges));
    }

    public function test_every_merge_into_main_of_the_two_apps_is_on_the_page_with_what_it_rests_on(): void
    {
        $this->measuredWithItsHistory();

        foreach (['lavkooapp', 'lavkooappseller'] as $app) {
            $checkout = dirname($this->repositoryRoot()) . '/' . $app;

            if (! is_dir($checkout . '/.git')) {
                $this->markTestSkipped($app . ' is not checked out beside this repository, so its `main` cannot be read here');
            }

            $this->assertStandsOnThePage($app, array_keys($this->mergesOf($checkout, $app)));
        }
    }

    public function test_a_merge_with_nothing_written_before_it_is_called_a_counter_example(): void
    {
        foreach (self::COUNTER_EXAMPLES as $repository => $merges) {
            $said = array_keys($this->rowsOfThePage($repository), '**COUNTER-EXAMPLE**', true);

            $this->assertSame(
                $merges,
                array_map('strval', $said),
                "The counter-examples of {$repository} changed. If an approval written before one of them was found, name it in " . self::LEDGER
                . ' and here. A confirmation written afterwards changes nothing.',
            );
        }

        preg_match('/^## 0d\. .*?(?=^## )/ms', $this->contentsOf(self::REGISTER), $roundTwentyThree);

        $this->assertStringContainsString(
            'COUNTER-EXAMPLE to the rule that an approval is committed first',
            (string) preg_replace('/\s+/', ' ', $roundTwentyThree[0] ?? ''),
            'the register gives the answer about round 23 without saying that it was written down after the merge.',
        );
    }

    public function test_the_page_says_what_the_history_shows(): void
    {
        $this->measuredWithItsHistory();
        $checked = $this->tool($this->repositoryRoot(), '--check');

        $this->assertSame(0, $checked->getExitCode(), "The page or its data is not what the history shows:\n" . $checked->getOutput());
    }

    public function test_the_rule_is_written_where_every_session_reads_it(): void
    {
        $rules = (string) preg_replace('/\s+/', ' ', $this->contentsOf('docs/gcc/COLLABORATION.md'));

        $this->assertStringContainsString('an approval is committed before the merge it allows', $rules);
        $this->assertStringContainsString('(./WHAT-EACH-MERGE-RESTS-ON.md)', $rules, 'the rule does not lead to the page that shows who kept it.');
        $this->assertStringContainsString('(./WHAT-EACH-MERGE-RESTS-ON.md)', $this->contentsOf('docs/gcc/README.md'));
    }

    /** @param list<string> $merges */
    private function assertStandsOnThePage(string $repository, array $merges): void
    {
        $rows = $this->rowsOfThePage($repository);

        $this->assertNotSame([], $merges, "No merge of {$repository} was read, so nothing below would mean anything.");

        foreach ($merges as $merge) {
            $this->assertArrayHasKey($merge, $rows, "{$merge} is a merge into `main` of {$repository}, and the page does not name it.");
            $this->assertContains($rows[$merge], self::KINDS, "{$merge} stands on the page without one of the three answers.");
        }
    }

    /** @return array<string, string> the merges of one repository on the page, each with what it is said to rest on */
    private function rowsOfThePage(string $repository): array
    {
        $page = $this->contentsOf(self::PAGE);
        preg_match('/^## Merges into `main` of `' . $repository . '`$.*?^### Each of them$(.*?)(?=^## |\z)/ms', $page, $section);
        preg_match_all('/^\| `(\w{8})` \| \d{4}-\d\d-\d\d \d\d:\d\d \| .* \| ([^|]+) \|$/m', $section[1] ?? '', $rows);

        return array_combine($rows[1], $rows[2]);
    }

    /**
     * The merges on `main`'s own line up to the last one the data file lists, read here without the tool.
     *
     * @return array<string, int> the eight characters of each, and when it landed
     */
    private function mergesOf(string $checkout, string $repository): array
    {
        $listed = json_decode($this->contentsOf(self::LEDGER), true, flags: JSON_THROW_ON_ERROR)['merges'][$repository];
        $merges = [];
        $formerHead = null;

        foreach ([...$listed['through'] ?? [], $listed['to']] as $head) {
            $range = $formerHead === null ? [$head] : ['--ancestry-path', $formerHead . '..' . $head];
            $log = new Process(['git', '-C', $checkout, 'log', '--first-parent', '--format=%h%x09%ct%x09%P%x09%s', '--abbrev=8', ...$range]);

            foreach (explode("\n", trim($log->mustRun()->getOutput())) as $commit) {
                [$sha, $landed, $parents, $subject] = explode("\t", $commit, 4);

                if (str_contains($parents, ' ') || preg_match('/\(#\d+\)$/', $subject) === 1) {
                    $merges[$sha] = (int) $landed;
                }
            }

            $formerHead = $head;
        }

        return $merges;
    }

    private function measured(): array
    {
        return self::$measured ??= $this->measuredBy($this->repositoryRoot());
    }

    private function measuredWithItsHistory(): array
    {
        $measured = $this->measured();

        if ($measured['shallow'] || ! $measured['is_git']) {
            $this->markTestSkipped('the clone is shallow, or no clone at all, so no commit can be placed here');
        }

        return $measured;
    }

    private function measuredBy(string $repository): array
    {
        $run = $this->tool($repository, '--json');

        $this->assertSame(0, $run->getExitCode(), "the tool did not run:\n" . $run->getOutput() . $run->getErrorOutput());

        return json_decode($run->getOutput(), true, flags: JSON_THROW_ON_ERROR);
    }

    /** Without a time limit of its own: the step of the workflow that runs this has one, and a slow machine is no finding about an approval. */
    private function tool(string $repository, string $option): Process
    {
        $run = new Process([PHP_BINARY, $repository . '/' . self::TOOL, $option], timeout: null);
        $run->run();

        return $run;
    }

    private function repositoryRoot(): string
    {
        return dirname(__DIR__, 3);
    }

    private function contentsOf(string $document): string
    {
        return (string) file_get_contents($this->repositoryRoot() . '/' . $document);
    }

    /**
     * Three approvals under one date, and two merges. `first` was written before the first merge; `second` allowed the second merge and was
     * written after it; the third stands in the commit that carried it out. The data file tells the truth about all of it.
     */
    private function makeASmallRepository(): void
    {
        $this->small = sys_get_temp_dir() . '/approvals-' . bin2hex(random_bytes(4));
        $this->write(self::TOOL, $this->contentsOf(self::TOOL));
        $this->git('init', '-q', '-b', 'main');

        foreach (['docs/gcc/DECISIONS.md', self::REGISTER, 'docs/gcc/STATUS.md'] as $record) {
            $this->write($record, '# ' . basename($record) . "\n");
        }

        $this->commit('the documents');
        $this->append('docs/gcc/DECISIONS.md', "\n## 2030-01-01 — Owner decision: first\n");
        $this->commit('the first approval');
        $this->merge('the first merge');
        $this->merge('the second merge');
        $this->append('docs/gcc/DECISIONS.md', "\n## 2030-01-01 — Owner decision: second\n");
        $this->commit('the second approval');
        $this->append('docs/gcc/DECISIONS.md', "\n## 2030-01-01 — Owner decision: carried out at once\n");
        $this->write('app/at-once.php', "<?php\n");
        $this->commit('an approval with its work');
        $this->writeLedger($this->smallLedger());
    }

    private function smallLedger(): array
    {
        $first = $this->commitSaying('the first merge');
        $second = $this->commitSaying('the second merge');
        $approval = static fn (string $key, string $title, string $commit, string $work): array => [
            'key' => $key,
            'in' => 'docs/gcc/DECISIONS.md',
            'heading' => '2030-01-01 — Owner decision: ' . $title,
            'date' => '2030-01-01',
            'work' => [$commit => $work],
        ];

        return [
            'approvals' => [
                $approval('first', 'first', $first, 'the first merge'),
                $approval('second', 'second', $second, 'the second merge'),
                $approval('at once', 'carried out at once', $this->commitSaying('an approval with its work'), 'the work'),
            ],
            'merges' => ['lavkoo' => ['from' => $first, 'to' => $second, 'before' => 'It has no earlier merge.', 'groups' => [
                ['from' => $first, 'to' => $first, 'rests_on' => 'approval', 'approval' => 'first'],
                ['from' => $second, 'to' => $second, 'rests_on' => 'counter-example', 'why' => 'Nothing was written before it.'],
            ]]],
        ];
    }

    private function writeLedger(array $ledger): void
    {
        $this->write(self::LEDGER, json_encode($ledger, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    private function write(string $path, string $text): void
    {
        $file = $this->small . '/' . $path;

        if (! is_dir(dirname($file))) {
            mkdir(dirname($file), 0777, true);
        }

        file_put_contents($file, $text);
    }

    private function append(string $path, string $text): void
    {
        $this->write($path, file_get_contents($this->small . '/' . $path) . $text);
    }

    private function merge(string $name): void
    {
        $branch = str_replace(' ', '-', $name);
        $this->git('checkout', '-q', '-b', $branch);
        $this->write('app/' . $branch . '.php', "<?php\n");
        $this->commit('work for ' . $name, hours: 0);
        $this->git('checkout', '-q', 'main');
        $this->git('merge', '-q', '--no-ff', '-m', $name, $branch);
        $this->commits++;
    }

    /** Every commit on `main` is an hour after the one before it, so that the order never rests on how fast the test ran. */
    private function commit(string $message, int $hours = 1): void
    {
        $this->git('add', '-A');
        $this->git('commit', '-q', '-m', $message);
        $this->commits += $hours;
    }

    private function commitSaying(string $subject): string
    {
        return trim($this->git('log', '--all', '--format=%h', '--abbrev=8', '--grep=^' . $subject . '$'));
    }

    private function git(string ...$arguments): string
    {
        $now = gmdate('Y-m-d\TH:i:s\Z', (int) strtotime(self::FIRST_HOUR) + 3600 * $this->commits);
        $git = new Process(['git', '-C', $this->small, '-c', 'commit.gpgsign=false', '-c', 'core.hooksPath=/dev/null', ...$arguments], env: [
            'GIT_CONFIG_GLOBAL' => '/dev/null',
            'GIT_CONFIG_NOSYSTEM' => '1',
            'GIT_AUTHOR_NAME' => 'Test',
            'GIT_AUTHOR_EMAIL' => 'test@example.test',
            'GIT_AUTHOR_DATE' => $now,
            'GIT_COMMITTER_NAME' => 'Test',
            'GIT_COMMITTER_EMAIL' => 'test@example.test',
            'GIT_COMMITTER_DATE' => $now,
        ]);

        return $git->mustRun()->getOutput();
    }
}
