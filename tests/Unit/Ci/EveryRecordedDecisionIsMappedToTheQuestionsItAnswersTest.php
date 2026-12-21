<?php

namespace Tests\Unit\Ci;

use Tests\TestCase;

/**
 * Every decision recorded under the owner's delegation says, in writing, which of the discovery questions it answers -- or that it answers
 * none of them, and why.
 *
 * THE DEFECT THIS EXISTS FOR, measured 2026-12-21. The owner asked what remained of the plan, and no page could answer it. The questions
 * put to him are numbered `Q-01..Q-50`, `D-01..D-10` and `R-nnn`; a decision taken under the delegation is recorded in `DECISIONS.md`
 * under a heading that names the CRITERION it changes (`E-14`, `D2-15`, `E-V1`), because that is what the decision alters.
 * `build_open_questions_register.php` marks a question answered only when a line names the question's OWN id beside a word from
 * `ANSWER_MARKERS` -- so it could not see one of the thirteen records, and reported **59 of 60 still open**. Measured against the register's
 * 89 ids: **0 of 13 records name any of them.**
 *
 * The bridge is `docs/gcc/tools/data/which-decisions-answer-which-questions.json`, and it is a JUDGEMENT about subject matter that no
 * string match can make. A judgement left to drift is worse than none, so this guard makes it two-way:
 *
 *   1. every record the map names is still a heading of `DECISIONS.md`, and names exactly one;
 *   2. every record under the delegation appears in the map EITHER as answering a question OR as answering none, never both and never
 *      neither -- so a fourteenth decision cannot be recorded without someone deciding which it is;
 *   3. every question the map answers is a real row of `OPEN_QUESTIONS.md`;
 *   4. a PART answer says what is answered AND what is still open, because a part-answer that cannot name its remainder is a whole answer
 *      wearing a hedge.
 *
 * Read-only: it runs no generator and writes nothing. {@see OpenQuestionsRegisterIsCurrentTest} is what holds the register itself to what
 * the generator produces from this map.
 */
class EveryRecordedDecisionIsMappedToTheQuestionsItAnswersTest extends TestCase
{
    private const MAP = 'docs/gcc/tools/data/which-decisions-answer-which-questions.json';

    private const DECISIONS = 'docs/gcc/DECISIONS.md';

    private const REGISTER = 'docs/gcc/OPEN_QUESTIONS.md';

    /** The heading that opens the delegated decisions. Records above it are earlier work and are not this map's business. */
    private const DELEGATION = '## 2026-12-20 — The owner DELEGATED list C';

    public function test_every_record_the_map_names_is_a_heading_of_the_decisions_document(): void
    {
        $decisions = $this->decisions();

        foreach ($this->everyRecordTheMapNames() as $record) {
            $matches = array_values(array_filter(
                $this->headings($decisions),
                static fn (string $heading): bool => str_starts_with($heading, $record),
            ));

            $this->assertCount(
                1,
                $matches,
                "the map names the decision \"{$record}\", and DECISIONS.md holds " . count($matches) . ' headings that start with it. '
                . 'A map row must name exactly one record: none means the claim rests on nothing, and more than one means a reader cannot '
                . 'tell which decision is meant.',
            );
        }
    }

    public function test_every_delegated_decision_is_either_mapped_to_a_question_or_declared_to_answer_none(): void
    {
        $map = $this->map();
        $answering = $this->recordsAnsweringAQuestion($map);
        $answeringNothing = array_keys((array) $map['records_that_answer_no_question_in_these_lists']);

        foreach ($this->delegatedRecords() as $record) {
            $inAnswers = $this->namedAmong($record, $answering);
            $inNothing = $this->namedAmong($record, $answeringNothing);

            $this->assertTrue(
                $inAnswers || $inNothing,
                "the decision \"{$record}\" is recorded under the delegation and the map says nothing about it. Add it to `answers` under "
                . 'the question it settles, or to `records_that_answer_no_question_in_these_lists` with the reason it settles none of them. '
                . 'Leaving it out is how OPEN_QUESTIONS.md came to report 59 of 60 open while thirteen decisions were on record.',
            );

            $this->assertFalse(
                $inAnswers && $inNothing,
                "the map both answers a question with \"{$record}\" and declares that it answers none. One of the two is wrong.",
            );
        }
    }

    public function test_every_question_the_map_answers_is_a_row_of_the_register(): void
    {
        $register = (string) file_get_contents(base_path(self::REGISTER));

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
            $this->assertContains(
                $answer['extent'] ?? null,
                ['part', 'whole'],
                "\"{$id}\" declares an extent that is neither `part` nor `whole`, so the register cannot tell which status to print.",
            );
            $this->assertNotEmpty($answer['records'] ?? [], "\"{$id}\" names no decision record, so it answers nothing.");
            $this->assertNotEmpty(
                trim((string) ($answer['what_is_answered'] ?? '')),
                "\"{$id}\" does not say WHAT the decision settles, which is the whole content of the claim.",
            );

            if (($answer['extent'] ?? null) === 'part') {
                $this->assertNotEmpty(
                    trim((string) ($answer['what_is_still_open'] ?? '')),
                    "\"{$id}\" is answered in PART and does not say what is still open. A part-answer that cannot name its remainder is a "
                    . 'whole answer wearing a hedge, and the owner would read it as progress it is not.',
                );
            }
        }
    }

    public function test_every_declared_non_answer_gives_its_reason(): void
    {
        $nothing = (array) $this->map()['records_that_answer_no_question_in_these_lists'];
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
        $decoded = json_decode((string) file_get_contents(base_path(self::MAP)), true);

        $this->assertIsArray($decoded, self::MAP . ' is not readable JSON');
        $this->assertArrayHasKey('answers', $decoded);
        $this->assertArrayHasKey('records_that_answer_no_question_in_these_lists', $decoded);

        return $decoded;
    }

    private function decisions(): string
    {
        return (string) file_get_contents(base_path(self::DECISIONS));
    }

    /** @return array<int, string> */
    private function headings(string $document): array
    {
        preg_match_all('/^### (.+)$/m', $document, $found);

        return $found[1];
    }

    /** The `### ` records that come after the delegation's own heading, which are the ones this map is about. */
    private function delegatedRecords(): array
    {
        $decisions = $this->decisions();
        $at = strpos($decisions, self::DELEGATION);

        $this->assertNotFalse($at, 'the delegation heading is not in DECISIONS.md, so this guard cannot tell which records it covers');

        $records = $this->headings(substr($decisions, $at));
        $this->assertNotEmpty($records, 'no decision is recorded under the delegation, so this guard measures nothing');

        return $records;
    }

    /** @return array<int, string> */
    private function everyRecordTheMapNames(): array
    {
        $map = $this->map();

        return [
            ...$this->recordsAnsweringAQuestion($map),
            ...array_keys((array) $map['records_that_answer_no_question_in_these_lists']),
        ];
    }

    /**
     * @param array<string, mixed> $map
     * @return array<int, string>
     */
    private function recordsAnsweringAQuestion(array $map): array
    {
        $records = [];

        foreach ((array) $map['answers'] as $answer) {
            foreach ((array) ($answer['records'] ?? []) as $record) {
                $records[] = (string) $record;
            }
        }

        return $records;
    }

    /** Whether one of $named is the start of $record -- the map holds a heading's opening, not its criterion suffix. */
    private function namedAmong(string $record, array $named): bool
    {
        foreach ($named as $candidate) {
            if (str_starts_with($record, (string) $candidate)) {
                return true;
            }
        }

        return false;
    }
}
