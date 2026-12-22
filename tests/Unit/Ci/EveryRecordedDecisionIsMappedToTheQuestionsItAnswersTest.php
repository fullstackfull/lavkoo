<?php

namespace Tests\Unit\Ci;

use Tests\TestCase;

/**
 * Every approved decision says, in writing, which of the discovery questions it answers -- or that it answers none of them, and why.
 *
 * THE DEFECT THIS EXISTS FOR, measured 2026-12-21. The owner asked what remained of the plan, and no page could answer it. The questions
 * put to him are numbered `Q-01..Q-50`, `D-01..D-10` and `R-nnn`; a decision is recorded in `DECISIONS.md` under what it decides -- a
 * `GCC-` number, a date, the CRITERION it changes. The two numbering schemes never meet, so no string match can tell that one answers the
 * other, and the register of open questions reported nearly all of them open while the decisions were on record.
 *
 * AND IT WAS HALF CLOSED ONCE, measured 2026-12-22. The map took only the records written under the delegation of 2026-12-20, and this guard
 * said that the ones above it were not its business. They were the ones that answer the most: the foundation, `GCC-07` to `GCC-20`, the
 * constraints, the guardrails and every dated decision of the owner's own. The register went on printing a wallet of each country's own as
 * "not taken" beside the record that takes it. So the whole of `DECISIONS.md` is asked for here, from its first line.
 *
 * The bridge is `docs/gcc/tools/data/which-decisions-answer-which-questions.json`, and it is a JUDGEMENT about subject matter that no
 * string match can make. A judgement left to drift is worse than none, so this guard makes it two-way:
 *
 *   1. every record the map names is one line a reader can open: the opening of a line of `DECISIONS.md`, or quoted words of one line of
 *      another live document;
 *   2. every approved decision appears in the map EITHER as answering a question OR as answering none, never both and never neither -- so
 *      the next decision cannot be recorded without someone deciding which it is;
 *   3. every question the map answers is a real row of `OPEN_QUESTIONS.md`;
 *   4. a PART answer says what is answered AND what is still open, because a part-answer that cannot name its remainder is a whole answer
 *      wearing a hedge; and a whole one names no remainder, for the same reason read backwards.
 *
 * Read-only: it runs no generator and writes nothing. {@see OpenQuestionsRegisterIsCurrentTest} is what holds the register itself to what
 * the generator produces from this map.
 */
class EveryRecordedDecisionIsMappedToTheQuestionsItAnswersTest extends TestCase
{
    private const MAP = 'docs/gcc/tools/data/which-decisions-answer-which-questions.json';

    private const DECISIONS = 'docs/gcc/DECISIONS.md';

    private const REGISTER = 'docs/gcc/OPEN_QUESTIONS.md';

    private const ANSWERS_NONE = 'records_that_answer_no_question_in_these_lists';

    /**
     * How `DECISIONS.md` writes the decisions of a section: the opening of the section's heading, and the shape of one decision inside it.
     * A section that is not here is ONE decision, the one its heading names, so a record added tomorrow is asked for with no change here.
     */
    private const DECISIONS_INSIDE_A_SECTION = [
        'Core foundation' => '/^- /',
        'Approved numbered decisions' => '/^\| GCC-\d+ \|/',
        'Additional provisionally accepted operational constraints' => '/^- /',
        'Non-negotiable migration / compatibility guardrails' => '/^\d+\. /',
        'Owner decisions, 2026-11-22' => '/^### /',
        '2026-12-19 — Owner decision: the five of the closure report' => '/^\| \*\*\d+\*\* \|/',
        '2026-12-20 — The owner DELEGATED list C' => '/^### /',
    ];

    /** The one section that decides nothing: it says where the older repositories are. */
    private const DECIDES_NOTHING = 'Legacy references for investigation';

    public function test_every_record_the_map_names_is_one_line_a_reader_can_open(): void
    {
        foreach ($this->everyRecordTheMapNames() as $record) {
            [$document, $words] = is_string($record) ? [self::DECISIONS, $record] : [$record['document'], $record['words']];

            $matches = array_filter(explode("\n", $this->read($document)), fn (string $line): bool => is_string($record)
                ? str_starts_with($this->asQuoted($line), $this->asQuoted($words))
                : str_contains($line, $words));

            $this->assertCount(
                1,
                $matches,
                "the map names \"{$words}\", and {$document} holds " . count($matches) . ' lines of it. A map row must name exactly one '
                . 'line: none means the claim rests on nothing, and more than one means a reader cannot tell which decision is meant.',
            );
        }
    }

    public function test_every_approved_decision_is_either_mapped_to_a_question_or_declared_to_answer_none(): void
    {
        $answering = array_filter($this->recordsAnsweringAQuestion(), 'is_string');
        $answeringNothing = array_keys((array) $this->map()[self::ANSWERS_NONE]);

        foreach ($this->approvedDecisions() as $decision) {
            $inAnswers = $this->speaksOf($decision, $answering);
            $inNothing = $this->speaksOf($decision, $answeringNothing);

            $this->assertTrue(
                $inAnswers || $inNothing,
                "the decision \"{$decision[0]}\" is on record and the map says nothing about it. Add it to `answers` under the question it "
                . 'settles, or to `' . self::ANSWERS_NONE . '` with the reason it settles none of them. Leaving it out is how '
                . 'OPEN_QUESTIONS.md came to print questions as open while their answers were written down.',
            );

            $this->assertFalse(
                $inAnswers && $inNothing,
                "the map both answers a question with \"{$decision[0]}\" and declares that it answers none. One of the two is wrong.",
            );
        }
    }

    public function test_every_section_of_the_decisions_document_is_read(): void
    {
        $sections = $this->sections();

        foreach ([...array_keys(self::DECISIONS_INSIDE_A_SECTION), self::DECIDES_NOTHING] as $opening) {
            $this->assertCount(
                1,
                array_filter(array_keys($sections), static fn (string $heading): bool => str_starts_with($heading, $opening)),
                "no single section of DECISIONS.md opens with \"{$opening}\" any more, so this guard no longer reads the decisions inside it",
            );
        }

        foreach ($sections as $heading => $lines) {
            $shape = $this->shapeOfADecisionIn($heading);

            if ($shape !== null) {
                $this->assertNotEmpty(preg_grep($shape, $lines), "\"{$heading}\" holds no decision this guard can read");
            }
        }
    }

    public function test_every_question_the_map_answers_is_a_row_of_the_register(): void
    {
        $register = $this->read(self::REGISTER);

        foreach (array_keys((array) $this->map()['answers']) as $id) {
            $this->assertMatchesRegularExpression(
                '/^\| ' . preg_quote((string) $id, '/') . ' \|/m',
                $register,
                "the map answers \"{$id}\", which is no row of OPEN_QUESTIONS.md. The id was renamed or withdrawn, and the map still claims it.",
            );
        }
    }

    public function test_a_part_answer_names_both_what_it_settles_and_what_it_leaves_open(): void
    {
        $answers = (array) $this->map()['answers'];
        $this->assertNotEmpty($answers, 'the map answers nothing, so this guard measures nothing');

        foreach ($answers as $id => $answer) {
            $extent = $answer['extent'] ?? null;
            $remainder = trim((string) ($answer['what_is_still_open'] ?? ''));

            $this->assertContains(
                $extent,
                ['part', 'whole', 'deferred'],
                "\"{$id}\" declares an extent that is not `part`, `whole` or `deferred`, so the register cannot tell which status to print.",
            );
            $this->assertNotEmpty($answer['records'] ?? [], "\"{$id}\" names no decision record, so it answers nothing.");
            $this->assertNotEmpty(
                trim((string) ($answer['what_is_answered'] ?? '')),
                "\"{$id}\" does not say WHAT the decision settles, which is the whole content of the claim.",
            );

            if ($extent === 'whole') {
                $this->assertSame('', $remainder, "\"{$id}\" is answered WHOLE and names something still open, so it is answered in part.");

                continue;
            }

            $this->assertNotSame(
                '',
                $remainder,
                "\"{$id}\" is answered in PART, or deferred, and does not say what is still open. A part-answer that cannot name its "
                . 'remainder is a whole answer wearing a hedge, and the owner would read it as progress it is not.',
            );
        }
    }

    public function test_every_declared_non_answer_gives_its_reason(): void
    {
        $nothing = (array) $this->map()[self::ANSWERS_NONE];
        $this->assertNotEmpty($nothing, 'no record is declared as answering none of these questions, so this guard measures nothing');

        foreach ($nothing as $record => $reason) {
            $this->assertNotEmpty(
                trim((string) $reason),
                "\"{$record}\" is declared to answer none of these questions and gives no reason. The reason is what a later reader checks "
                . 'the judgement against.',
            );
        }
    }

    /** @return array<string, mixed> */
    private function map(): array
    {
        $decoded = json_decode($this->read(self::MAP), true);

        $this->assertIsArray($decoded, self::MAP . ' is not readable JSON');
        $this->assertArrayHasKey('answers', $decoded);
        $this->assertArrayHasKey(self::ANSWERS_NONE, $decoded);

        return $decoded;
    }

    /**
     * Every approved decision of `DECISIONS.md`, each as the lines it is made of, quoted: the first is the one that names it.
     *
     * @return list<list<string>>
     */
    private function approvedDecisions(): array
    {
        $decisions = [];

        foreach ($this->sections() as $heading => $lines) {
            if (str_starts_with($heading, self::DECIDES_NOTHING)) {
                continue;
            }

            $shape = $this->shapeOfADecisionIn($heading);
            if ($shape === null) {
                $decisions[] = [$heading, ...array_map($this->asQuoted(...), $lines)];

                continue;
            }

            foreach (array_keys(preg_grep($shape, $lines)) as $position) {
                // A decision under a heading of its own is its whole text; one that is a bullet or a row of a table is that line.
                $reaches = str_starts_with($lines[$position], '### ') ? $this->nextHeadingAfter($lines, $position) : $position + 1;
                $decisions[] = array_map($this->asQuoted(...), array_slice($lines, $position, $reaches - $position));
            }
        }

        return $decisions;
    }

    /** @return array<string, list<string>> the heading of each `## ` section, quoted => the lines under it */
    private function sections(): array
    {
        $sections = [];
        $heading = null;

        foreach (explode("\n", $this->read(self::DECISIONS)) as $line) {
            if (str_starts_with($line, '## ')) {
                $heading = $this->asQuoted($line);
                $sections[$heading] = [];
            } elseif ($heading !== null) {
                $sections[$heading][] = $line;
            }
        }

        return $sections;
    }

    private function shapeOfADecisionIn(string $heading): ?string
    {
        foreach (self::DECISIONS_INSIDE_A_SECTION as $opening => $shape) {
            if (str_starts_with($heading, $opening)) {
                return $shape;
            }
        }

        return null;
    }

    private function nextHeadingAfter(array $lines, int $position): int
    {
        for ($next = $position + 1; $next < count($lines); $next++) {
            if (str_starts_with($lines[$next], '### ')) {
                return $next;
            }
        }

        return count($lines);
    }

    /** A line as a reader would quote it: no heading mark, bullet, number or table pipe in front, no emphasis and no backticks inside. */
    private function asQuoted(string $line): string
    {
        return trim(preg_replace('/^[#>\-|\s]*(?:\d+\.\s+)?/u', '', str_replace(['*', '`'], '', $line)) ?? '');
    }

    /** @return array<int, string|array{document: string, words: string}> */
    private function everyRecordTheMapNames(): array
    {
        return [...$this->recordsAnsweringAQuestion(), ...array_keys((array) $this->map()[self::ANSWERS_NONE])];
    }

    /** @return array<int, string|array{document: string, words: string}> */
    private function recordsAnsweringAQuestion(): array
    {
        return array_merge(...array_values(array_map(static fn (array $answer): array => $answer['records'] ?? [], (array) $this->map()['answers'])));
    }

    /**
     * Whether one of the records named opens the decision, or a line inside it -- the map holds the opening of a line and not all of it.
     *
     * @param list<string> $decision
     * @param array<int, string> $named
     */
    private function speaksOf(array $decision, array $named): bool
    {
        foreach ($named as $record) {
            foreach ($decision as $line) {
                if (str_starts_with($line, $this->asQuoted($record))) {
                    return true;
                }
            }
        }

        return false;
    }

    private function read(string $path): string
    {
        return (string) file_get_contents(base_path($path));
    }
}
