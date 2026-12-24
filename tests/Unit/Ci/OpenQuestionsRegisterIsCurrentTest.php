<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * "One register shows today's open questions with status and answer, and which entries the drafts close" (criterion `m:1259`, M2-09).
 *
 * `docs/gcc/OPEN_QUESTIONS.md` exists because the questions were in five lists in three numbering schemes and nobody could say what was
 * still open. A hand-edited sixth list would be the sixth list: this runs the generator in `--check` mode, so the register in the tree
 * cannot drift from the lists it is made of.
 *
 * And it reads the same sources a SECOND time, with a reader of its own, because a generator that loses a column is current with itself. So
 * a question whose own list calls it settled is never printed open, an answer is a line a reader can open, a part-answer says what it does
 * not answer, every P0 entry is printed in words and names what closed it or what stays open, and the marks behind that are the marks the
 * tracker carries today.
 *
 * What it does not judge is whether a record truly answers its question, or whether a criterion truly is what an entry asks for. Those are
 * two judgements a person wrote down, in two data files, and the register names both files so that a reader can disagree.
 */
class OpenQuestionsRegisterIsCurrentTest extends TestCase
{
    private const REGISTER = 'docs/gcc/OPEN_QUESTIONS.md';

    private const TOOL = 'docs/gcc/tools/build_open_questions_register.php';

    private const ANSWERS = 'docs/gcc/tools/data/which-decisions-answer-which-questions.json';

    private const CLOSERS = 'docs/gcc/tools/data/what-closed-each-p0-entry.json';

    private const QUESTIONS = 'docs/gcc/audits/2026-11-12-1240-discovery-02-followup/04-owner-questions-q01-q50.md';

    private const GAP_REGISTER = 'docs/gcc/audits/2026-11-12-0115-discovery-01/05-gap-risk-register.md';

    private const TRIAGE = 'docs/gcc/audits/2026-11-12-1240-discovery-02-followup/01-security-triage-public.md';

    /** The source list opens each cell of its own column "settled by GCC-07..GCC-20?" with one of these, and the register says it in English. */
    private const SETTLED = ['نعم' => 'yes', 'جزئي' => 'in part', 'لا' => 'no'];

    public function test_the_register_is_what_its_tool_produces(): void
    {
        [$status, $said] = $this->runTheTool('--check');

        $this->assertSame(
            0,
            $status,
            "the committed register is not what the generator produces, so it has drifted from the lists it is made of. Run:\n  php "
            . self::TOOL . "\n" . $said,
        );
    }

    public function test_every_question_and_decision_of_the_source_lists_appears_exactly_once(): void
    {
        $register = $this->register();

        foreach ([['Q-%02d', 1, 50], ['D-%02d', 1, 10]] as [$shape, $from, $to]) {
            for ($number = $from; $number <= $to; $number++) {
                $id = sprintf($shape, $number);
                $rows = preg_match_all('/^\| ' . preg_quote($id, '/') . ' \|/m', $register);

                $this->assertSame(
                    1,
                    $rows,
                    $id . " is in the register " . $rows . " times; every id of the source lists is one row, or a reader cannot count what is open",
                );
            }
        }
    }

    public function test_a_question_its_own_list_calls_settled_is_never_printed_open(): void
    {
        $questions = $this->questionRows();
        $read = 0;

        foreach ($this->linesOf(self::QUESTIONS) as $line) {
            if (preg_match('/^\| (Q-\d{2}) \|/', $line, $found) !== 1) {
                continue;
            }

            $read++;
            $says = $this->settledAs($this->cellsOf($line)[4]);
            $row = $questions[$found[1]];

            $this->assertSame($says, $row['settled'], "{$found[1]}: its own list says \"{$says}\" and the register prints \"{$row['settled']}\"");

            if ($says !== 'no') {
                $this->assertNotSame(
                    '**OPEN**',
                    $row['status'],
                    "{$found[1]} is printed OPEN, and the list it comes from says the approved decisions settle it ({$says})",
                );
            }
        }

        $this->assertSame(50, $read, 'the source list no longer holds fifty questions this guard can read');
    }

    public function test_a_row_is_answered_only_with_the_file_that_answers_it(): void
    {
        foreach ($this->questionRows() as $id => $row) {
            if ($row['status'] === '**OPEN**') {
                $this->assertSame(['—', '—'], [$row['answer'], $row['where']], "{$id} is OPEN and names an answer");

                continue;
            }

            $this->assertContains($row['status'], ['**PART**', 'ANSWERED', 'DEFERRED'], "{$id} has a status nobody defined: {$row['status']}");
            $this->assertGreaterThan(10, mb_strlen($row['answer']), "{$id} is {$row['status']} and does not say what the answer is");
            preg_match_all('/`([^`:]+):(\d+)`/', $row['where'], $places, PREG_SET_ORDER);
            $this->assertNotEmpty($places, "{$id} is marked {$row['status']} without naming the file and line that answers it: {$row['where']}");

            foreach ($places as [, $document, $number]) {
                $this->assertStringStartsNotWith('docs/gcc/audits/', $document, "{$id} rests on a question paper, which records no answer");
                $said = trim($this->linesOf($document)[(int) $number] ?? '');
                $this->assertNotSame('', $said, "{$id} names {$document}:{$number}, and nothing is written there");
            }
        }
    }

    public function test_an_answer_says_what_it_leaves_open_and_a_whole_one_leaves_nothing(): void
    {
        foreach ($this->questionRows() as $id => $row) {
            $row['status'] === 'ANSWERED'
                ? $this->assertSame('—', $row['open'], "{$id} is ANSWERED and still names something open")
                : $this->assertGreaterThan(10, mb_strlen($row['open']), "{$id} is {$row['status']} and does not say what is still open");
        }
    }

    public function test_the_figures_the_register_opens_with_are_the_rows_below_them(): void
    {
        $register = $this->register();
        $statuses = array_count_values(array_column($this->questionRows(), 'status'));
        $states = array_count_values(array_column($this->entryRows(), 'state'));

        foreach ([
            '%d are OPEN' => $statuses['**OPEN**'] ?? 0,
            '%d are answered in PART' => $statuses['**PART**'] ?? 0,
            '%d are ANSWERED' => $statuses['ANSWERED'] ?? 0,
            '%d is DEFERRED' => $statuses['DEFERRED'] ?? 0,
            '%d CLOSED' => $states['CLOSED'] ?? 0,
            '%d closed in PART' => $states['**PART**'] ?? 0,
        ] as $sentence => $count) {
            $this->assertStringContainsString(
                '**' . sprintf($sentence, $count) . '**',
                $register,
                'the register opens with a figure its own rows do not add up to: it should say "' . sprintf($sentence, $count) . '"',
            );
        }
    }

    public function test_the_p0_entries_of_the_gap_register_are_all_listed(): void
    {
        $register = $this->register();
        $rows = preg_match_all('/^\| R-\d{3} \|/m', $register);

        $this->assertSame(
            29,
            $rows,
            'the register lists ' . $rows . ' P0 entries; the gap register grades 29 P0, a count its own section 5 pins, so a different number here means one list has moved and the other has not',
        );
    }

    public function test_a_p0_entry_is_printed_in_words_and_never_as_its_grade(): void
    {
        $short = [];
        foreach ($this->linesOf(self::GAP_REGISTER) as $line) {
            $cells = $this->cellsOf($line);
            if (count($cells) === 5 && preg_match('/^R-\d{3}$/', $cells[0]) === 1) {
                $short[$cells[0]] = $cells[2];
            }
        }

        $this->assertCount(29, $short, 'the gap register no longer opens with its short list of the P0 entries');

        foreach ($this->entryRows() as $id => $row) {
            $this->assertDoesNotMatchRegularExpression('/^\**(P\d|INFO)\**$/', $row['entry'], "{$id} prints its grade where its text should be");
            $this->assertSame($short[$id] ?? null, $row['entry'], "{$id} is not printed in the words of the gap register's short list");
        }
    }

    public function test_a_p0_entry_names_what_closed_it_or_what_stays_open(): void
    {
        foreach ($this->entryRows() as $id => $row) {
            $closed = $this->criteriaIn($row['closed']) !== [] || preg_match('/\(`docs\/gcc\/[^`]+:\d+`\)/', $row['closed']) === 1;
            $open = $row['open'] !== '—';

            $this->assertTrue($closed || $open, "{$id} names neither what closed it nor what stays open");
            $this->assertSame(
                match (true) {
                    !$closed => '**OPEN**',
                    $open => '**PART**',
                    default => 'CLOSED',
                },
                $row['state'],
                "{$id} is printed {$row['state']}, and its own row names " . ($closed ? 'what closed it' : 'nothing that closes it') . ' and '
                . ($open ? 'something that stays open' : 'nothing open'),
            );
        }
    }

    public function test_no_p0_entry_is_closed_over_a_security_id_its_own_row_names_and_the_triage_leaves_open(): void
    {
        $rows = $this->entryRows();
        $named = 0;

        foreach ($this->linesOf(self::GAP_REGISTER) as $line) {
            if (preg_match('/^\| (R-\d{3}) \| [^|]+ \| P0 \|/', $line, $entry) !== 1) {
                continue;
            }

            preg_match_all('/SEC-E\d{2}-\d{2}/', $line, $ids);
            foreach (array_unique($ids[0]) as $id) {
                $named++;
                $triage = preg_grep("/^\| {$id} \|/", $this->linesOf(self::TRIAGE)) ?: [];
                $this->assertCount(1, $triage, "the triage holds no single row for {$id}, which {$entry[1]} names");
                [$status, $closedBy] = array_slice($this->cellsOf((string) reset($triage)), 5, 2);

                if ($status === 'OPEN' && $closedBy !== 'CLOSED-WITH-TEST') {
                    $this->assertNotSame('CLOSED', $rows[$entry[1]]['state'], "{$entry[1]} reads CLOSED, and {$id}, which its row names, is OPEN");
                }
            }
        }

        $this->assertGreaterThan(5, $named, 'the gap register names no security id this guard can read');
    }

    public function test_the_marks_behind_a_p0_entry_are_the_ones_the_tracker_carries_today(): void
    {
        $stoodOn = [];

        foreach ($this->entryRows() as $id => $row) {
            foreach ($this->criteriaIn($row['closed']) as $reference => $printed) {
                $stoodOn[] = $reference;
                $this->assertSame('MET', $this->markOf($reference), "{$id} is closed by {$reference}, which is not MET");
            }
            foreach ($this->criteriaIn($row['open']) as $reference => $printed) {
                $stoodOn[] = $reference;
                $this->assertContains($printed, ['CODED', 'MISSING'], "{$id} leaves {$reference} open without saying how");
                $this->assertSame($printed, $this->markOf($reference), "{$id} prints {$reference} as {$printed}, and the tracker no longer does");
            }
        }

        $this->assertNotEmpty($stoodOn, 'no entry stands on a criterion, so this guard measures nothing');
        $this->assertEqualsCanonicalizing(
            array_values(array_unique($stoodOn)),
            array_keys($this->criterionRows()),
            'section 3 does not list the criteria section 2 reads, so a reader cannot see what an entry was judged by',
        );

        foreach ($this->criterionRows() as $reference => $row) {
            $this->assertStringStartsWith($row['says'], $this->criterionText($reference), "{$reference} is printed in words its line does not open with");
        }
    }

    /** @return array<string, array{string, callable(array<string, mixed>): array<string, mixed>, string}> */
    public static function judgementsTheToolMustRefuse(): array
    {
        $answers = static fn (callable $change): callable => static fn (array $map): array => ['answers' => $change($map['answers'])] + $map;
        $entries = static fn (callable $change): callable => static fn (array $map): array => ['entries' => $change($map['entries'])] + $map;

        return [
            'a question its list calls settled, and no record for it' => [
                '--answers',
                $answers(static fn (array $all): array => array_diff_key($all, ['Q-04' => 0])),
                'Q-04: the source list says it is settled',
            ],
            'a live line that answers an id, and a map that is silent' => [
                '--answers',
                $answers(static fn (array $all): array => array_diff_key($all, ['D-01' => 0])),
                'D-01: docs/gcc/PHASE0-D01B-LIMITED-AUTHORIZATION.md:4 reads like an answer',
            ],
            'a record that is on no line of the decisions' => [
                '--answers',
                $answers(static fn (array $all): array => array_replace_recursive($all, [
                    'Q-04' => ['records' => ['GCC-99 | A decision nobody took']],
                ])),
                'is on 0 lines of docs/gcc/DECISIONS.md',
            ],
            'a record quoted from a question paper' => [
                '--answers',
                $answers(static fn (array $all): array => array_replace($all, [
                    'D-06' => ['extent' => 'whole', 'records' => [['document' => self::QUESTIONS, 'words' => '### D-06']]],
                ])),
                'is not a document an answer is recorded in',
            ],
            'an extent nobody defined' => [
                '--answers',
                $answers(static fn (array $all): array => array_replace_recursive($all, ['Q-04' => ['extent' => 'mostly']])),
                'Q-04: "mostly" is not an extent',
            ],
            'a P0 entry nobody judged' => [
                '--closers',
                $entries(static fn (array $all): array => array_diff_key($all, ['R-009' => 0])),
                'R-009: nobody has said what closed it or what stays open',
            ],
            'a P0 entry judged by nothing' => [
                '--closers',
                $entries(static fn (array $all): array => array_replace($all, ['R-009' => ['criteria' => []]])),
                'R-009: its judgement names neither',
            ],
            'a P0 entry closed over a security id the triage leaves open' => [
                '--closers',
                $entries(static fn (array $all): array => array_replace($all, [
                    'R-009' => ['criteria' => array_slice($all['R-009']['criteria'], 0, 1)],
                ])),
                'R-009: it reads CLOSED, and its own row names SEC-E04-10',
            ],
            'a criterion that is not in the tracker' => [
                '--closers',
                $entries(static fn (array $all): array => array_replace($all, [
                    'R-009' => ['criteria' => [['axis' => 'e', 'opens' => 'A sentence no axis holds']]],
                ])),
                'opens 0 criteria of axis e',
            ],
            'a pull request nothing connects to the entry' => [
                '--closers',
                $entries(static fn (array $all): array => array_replace_recursive($all, ['R-009' => ['pull_requests' => ['83']]])),
                'nothing connects pull request 83',
            ],
            'an entry that waits on a question that is answered' => [
                '--closers',
                $entries(static fn (array $all): array => array_replace_recursive($all, [
                    'R-009' => ['open_besides' => [['what' => 'a use of a coupon', 'question' => 'Q-04']]],
                ])),
                'it waits on Q-04, which is answered',
            ],
        ];
    }

    #[DataProvider('judgementsTheToolMustRefuse')]
    public function test_the_tool_refuses_a_judgement_the_tree_does_not_bear_out(string $option, callable $change, string $says): void
    {
        $committed = json_decode($this->read($option === '--answers' ? self::ANSWERS : self::CLOSERS), true);
        $broken = tempnam(sys_get_temp_dir(), 'judgements');
        file_put_contents($broken, json_encode($change($committed), JSON_UNESCAPED_UNICODE));

        [$status, $said] = $this->runTheTool('--check', "{$option}={$broken}");
        unlink($broken);

        $this->assertSame(1, $status, 'the tool built a register from a judgement the tree does not bear out');
        $this->assertStringContainsString('nothing was written', $said, 'the tool did not refuse, it only found the register out of date');
        $this->assertStringContainsString($says, $said);
    }

    /** @return array{int, string} the exit code, and what was printed */
    private function runTheTool(string ...$arguments): array
    {
        $command = implode(' ', array_map('escapeshellarg', [PHP_BINARY, $this->repositoryRoot() . '/' . self::TOOL, ...$arguments]));
        exec($command . ' 2>&1', $output, $status);

        return [$status, implode("\n", $output)];
    }

    /** @return array<string, array<string, string>> the rows of section 1, by id */
    private function questionRows(): array
    {
        return $this->rowsOf('/^\| ([QD]-\d{2}) \|/', ['id', 'grade', 'question', 'settled', 'status', 'answer', 'where', 'open']);
    }

    /** @return array<string, array<string, string>> the rows of section 2, by id */
    private function entryRows(): array
    {
        return $this->rowsOf('/^\| (R-\d{3}) \|/', ['id', 'category', 'entry', 'state', 'closed', 'open']);
    }

    /** @return array<string, array<string, string>> the rows of section 3, by the criterion they name */
    private function criterionRows(): array
    {
        return $this->rowsOf('/^\| `([a-m]:\d+)` \|/', ['criterion', 'mark', 'says', 'entries']);
    }

    /**
     * @param list<string> $columns
     * @return array<string, array<string, string>>
     */
    private function rowsOf(string $opening, array $columns): array
    {
        $rows = [];

        foreach (explode("\n", $this->register()) as $line) {
            if (preg_match($opening, $line, $found) === 1) {
                $cells = $this->cellsOf($line);
                $this->assertCount(count($columns), $cells, 'a row of the register has lost or gained a column: ' . $line);
                $rows[$found[1]] = array_combine($columns, $cells);
            }
        }

        $this->assertNotEmpty($rows, 'the register holds no row this guard can read, so it measures nothing');

        return $rows;
    }

    /** @return array<string, string> the criteria a cell names => the mark printed after each, or nothing */
    private function criteriaIn(string $cell): array
    {
        preg_match_all('/`([a-m]:\d+)`(?: ([A-Z]+))?/', $cell, $found, PREG_SET_ORDER);

        return array_column(array_map(static fn (array $match): array => [$match[1], $match[2] ?? ''], $found), 1, 0);
    }

    private function markOf(string $reference): string
    {
        return $this->criterionAt($reference)[1] ?? 'no criterion at all';
    }

    private function criterionText(string $reference): string
    {
        return $this->criterionAt($reference)[2] ?? '';
    }

    /** @return array<int, string> the mark and the words of a criterion, from the tracker itself */
    private function criterionAt(string $reference): array
    {
        [$axis, $number] = explode(':', $reference);
        $document = glob($this->repositoryRoot() . "/docs/gcc/tracker/axis-{$axis}-*.md")[0] ?? '';
        preg_match('/^\s*- \[([A-Z\/]+)\] (.+)$/u', $this->linesOf('docs/gcc/tracker/' . basename($document))[(int) $number] ?? '', $found);

        return $found;
    }

    private function settledAs(string $column): string
    {
        foreach (self::SETTLED as $word => $settled) {
            if (str_starts_with($column, $word)) {
                return $settled;
            }
        }

        $this->fail('the source list answers its own column with neither yes, in part nor no: ' . $column);
    }

    /** @return list<string> */
    private function cellsOf(string $line): array
    {
        return array_map('trim', explode('|', trim($line, "| \t")));
    }

    /** @return array<int, string> the lines of a document, numbered from one, and read once: the tracker is asked a hundred times */
    private function linesOf(string $path): array
    {
        static $lines = [];

        if (!isset($lines[$path])) {
            $read = explode("\n", $this->read($path));
            $lines[$path] = array_combine(range(1, count($read)), $read);
        }

        return $lines[$path];
    }

    private function register(): string
    {
        return $this->read(self::REGISTER);
    }

    private function read(string $path): string
    {
        $this->assertFileExists($this->repositoryRoot() . '/' . $path);

        return (string) file_get_contents($this->repositoryRoot() . '/' . $path);
    }

    private function repositoryRoot(): string
    {
        return dirname(__DIR__, 3);
    }
}
