<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;
use Tests\Support\WalksTheDocsHub;

/**
 * `docs/gcc/WHAT-EACH-OWNER-DECISION-UNBLOCKS.md` is the index from the criteria that are waiting on a decision INTO the owner's register,
 * and this holds the two in step.
 *
 * **What went wrong before it existed, measured on 2026-12-18.** `OWNER_DECISION_REGISTER.md` cited 86 criterion ids. 37 of them named a
 * criterion that is now MET and 37 named no criterion line at all, and of the 85 criteria the blocked list filed under
 * `a decision that is the owner's` the register named **7**. The register was not wrong -- most of the other 78 are answered by a question
 * it already asks -- but nothing could show that, so nothing could show the opposite either: a criterion waiting on a question nobody had
 * written down read exactly like a criterion waiting on question 4.
 *
 * Four things can go wrong with an index of that shape, and each is a case here:
 *
 *  - **It goes stale.** A criterion raised to MET, a new one written, or a row reclassified changes what the page should say. So the page
 *    is GENERATED and this runs its tool in `--check` mode.
 *  - **A criterion appears that the page answers for nobody.** The tool's mapping is a reading, one criterion at a time; a criterion added
 *    to the owner class tomorrow is in no reading, and the page says so rather than omitting it silently. This case re-derives the set from
 *    the blocked list itself, so it is not the tool marking its own homework, and it reads only the sections under a QUESTION -- the page
 *    also prints the unanswered criteria, and a search of the whole page would find each of them in the report of its own absence.
 *  - **A question is deleted from the register.** Then the criteria mapped to it point at nothing. The tool holds each question to a phrase
 *    of the register's own and counts the misses; this requires that count to be zero.
 *  - **A row is read as "nothing to do until an answer comes" when something else has to move too.** Three rows are in that position today,
 *    and the page names them. This case requires each still to be a criterion that is not MET, so the note cannot outlive its row.
 *
 * What this does NOT check: whether a mapping is RIGHT, or whether a question is answerable. Both are readings, and the readings live in
 * the tool beside the criteria they were made from.
 */
class EveryOwnerBlockedCriterionIsNamedInTheRegisterTest extends TestCase
{
    private const PAGE = 'WHAT-EACH-OWNER-DECISION-UNBLOCKS.md';

    private const TOOL = 'docs/gcc/tools/build_owner_decision_coverage.php';

    private const BLOCKED_LIST = 'docs/gcc/WHAT-WAITS-ON-SOMEONE-ELSE.md';

    private const OWNER_CLASS = "a decision that is the owner's";

    use WalksTheDocsHub;

    private function repositoryRoot(): string
    {
        return dirname(__DIR__, 3);
    }

    public function test_the_page_is_what_its_tool_produces(): void
    {
        $command = sprintf(
            '%s %s --check 2>&1',
            escapeshellarg(PHP_BINARY),
            escapeshellarg($this->repositoryRoot() . '/' . self::TOOL),
        );

        exec($command, $output, $status);

        $this->assertSame(
            0,
            $status,
            "the committed page is not what its generator produces, so the index into the owner's register has drifted from the criteria "
            . "it is made of. THIS IS THE GUARD DOING ITS JOB. The fix is ONE COMMAND:\n  php " . self::TOOL . "\n"
            . implode("\n", $output),
        );
    }

    public function test_every_criterion_waiting_on_a_decision_is_answered_by_a_question_on_the_page(): void
    {
        $answered = $this->theCriteriaListedUnderEachQuestion();
        $missing = [];

        foreach ($this->criteriaThatHangOffADecision() as $id) {
            if (!array_key_exists($id, $answered)) {
                $missing[] = $id;
            }
        }

        $this->assertSame(
            [],
            $missing,
            "These criteria say in their own words that they wait on a decision, and no question on " . self::PAGE . " answers them:\n  "
            . implode("\n  ", $missing)
            . "\nRead each one. Either it is already covered by a question the register asks, in which case add it to ANSWERED_BY in "
            . self::TOOL . ' with that question\'s key, or the register does not ask it at all, in which case the question goes into '
            . 'OWNER_DECISION_REGISTER.md first and the key is added here with a phrase of that row as its anchor. Do NOT invent an answer: '
            . 'a row may be added with no recommendation and the sentence saying why one would be an engineer asserting a business answer.',
        );
    }

    public function test_the_page_reports_no_question_the_register_has_stopped_asking(): void
    {
        $this->assertSame(
            0,
            $this->countInHeading('Questions whose phrase is no longer in the register'),
            'A question on ' . self::PAGE . ' is anchored on a phrase that is no longer in OWNER_DECISION_REGISTER.md, so every criterion '
            . 'mapped to it now points at nothing. Either the row was reworded, in which case correct the anchor in ' . self::TOOL
            . ', or the question was deleted, in which case the criteria it answered are waiting on nothing anybody has written down.',
        );
    }

    public function test_no_criterion_the_page_answers_has_left_the_blocked_list(): void
    {
        $this->assertSame(
            0,
            $this->countInHeading('Criteria mapped here that no longer wait on a decision'),
            'A criterion mapped in ' . self::TOOL . ' is no longer in the blocked list at all -- raised to MET, or reclassified. Its entry '
            . 'now says that somebody owes an answer for a row that is not waiting, so remove it from ANSWERED_BY. If the row still waits '
            . 'on a decision while being filed under another class, the place that says so is ALSO_WAITS_ON_AN_OWNER_DECISION in '
            . 'docs/gcc/tools/build_blocked_list.php, and then this page picks it up again.',
        );
    }

    public function test_every_row_where_a_decision_is_not_the_whole_of_it_is_still_an_open_criterion(): void
    {
        $states = $this->criterionStates();
        $section = $this->sectionNamed('Where the decision is only part of what the row waits on');

        preg_match_all('/^- `([a-m]:\d+)` — /mu', $section, $rows);

        $this->assertNotSame([], $rows[1], 'the page named no such row at all, so this case would pass vacuously. The note exists because a '
            . 'row filed under a decision reads as nothing to do, and on these rows something else has to move as well.');

        foreach ($rows[1] as $id) {
            $this->assertArrayHasKey(
                $id,
                $states,
                '`' . $id . '` is named on ' . self::PAGE . ' as a row where the decision is only part of what it waits on, and no criterion '
                . 'is at that line at all. The id has drifted: read the axis file and correct it in ' . self::TOOL,
            );

            $this->assertNotSame(
                'MET',
                $states[$id],
                '`' . $id . '` is named as a row where the decision is only part of what it waits on, and that criterion is now MET, so the '
                . 'other part has moved. Remove the entry from THE_DECISION_IS_NOT_THE_WHOLE_OF_IT in ' . self::TOOL,
            );
        }
    }

    public function test_the_page_is_reached_by_following_links_from_the_hub(): void
    {
        $reached = $this->documentsReachableFromTheHub();

        $this->assertArrayHasKey(
            self::PAGE,
            $reached,
            'nothing a reader opens leads to ' . self::PAGE . ', so the index into the owner register is not where it is read. Reached from '
            . 'the hub: ' . implode(', ', array_keys($reached)),
        );
    }

    /**
     * The criteria whose own words say a decision comes first, re-derived from the blocked list rather than from the tool.
     *
     * @return list<string>
     */
    private function criteriaThatHangOffADecision(): array
    {
        $list = (string) file_get_contents($this->repositoryRoot() . '/' . self::BLOCKED_LIST);
        $at = strpos($list, '## ' . self::OWNER_CLASS . ' —');

        $this->assertNotFalse($at, 'the blocked list has no `' . self::OWNER_CLASS . '` section, so this case has no subject');

        $section = substr($list, $at);
        $section = substr($section, 0, (int) strpos($section, "\n## ", 4));
        preg_match_all('/^- `axis-([a-m])-[^`]*\.md:(\d+)` — /mu', $section, $rows, PREG_SET_ORDER);

        $ids = [];

        foreach ($rows as $row) {
            $ids[] = $row[1] . ':' . $row[2];
        }

        $this->assertSame(
            1,
            preg_match('/^\d+ more are filed under a class that IS right.*?\n.*?$/mu', $list, $paragraph),
            'the blocked list no longer names the rows that ALSO wait on a decision while filed under another class, so this case would '
            . 'miss them',
        );

        preg_match_all('/`([a-m]:\d+)`/', $paragraph[0], $hits);

        return array_values(array_unique(array_merge($ids, $hits[1])));
    }

    /**
     * The criteria the page lists UNDER A QUESTION, which is not every criterion the page prints.
     *
     * The four check sections list criteria too, in the same `- `id` — ...` shape, and the first one lists exactly the criteria that are
     * answered by no question. So a search of the whole page finds a criterion BECAUSE it is reported as unanswered, which is the one
     * reading this case exists to reject. Proved: dropping `a:734` from ANSWERED_BY and regenerating left the case green, because the id
     * moved from its question's section into "Criteria this page maps to no question".
     *
     * @return array<string, string> `axis:line` => the heading of the question that answers it.
     */
    private function theCriteriaListedUnderEachQuestion(): array
    {
        $checks = [
            'Criteria this page maps to no question',
            'Questions whose phrase is no longer in the register',
            'Criteria mapped here that no longer wait on a decision',
            'Where the decision is only part of what the row waits on',
        ];

        preg_match_all('/^## ([^\n]+)\n(.*?)(?=^## |\z)/msu', $this->page(), $sections, PREG_SET_ORDER);

        $answered = [];
        $checksSeen = 0;

        foreach ($sections as [, $heading, $body]) {
            $isACheck = false;

            foreach ($checks as $check) {
                if (str_starts_with($heading, $check)) {
                    $isACheck = true;
                    ++$checksSeen;
                }
            }

            if ($isACheck) {
                continue;
            }

            preg_match_all('/^- `([a-m]:\d+)` — /mu', $body, $rows);

            foreach ($rows[1] as $id) {
                $answered[$id] = $heading;
            }
        }

        $this->assertSame(
            count($checks),
            $checksSeen,
            'a check section of ' . self::PAGE . ' has been renamed, so this case would read its criteria as answered by a question and '
            . 'the heading it is listed under would be the report that nothing answers it. Correct the list in this file beside the '
            . 'generator\'s own headings.',
        );

        return $answered;
    }

    private function countInHeading(string $heading): int
    {
        $this->assertSame(
            1,
            preg_match('/^## ' . preg_quote($heading, '/') . ' — (\d+)$/mu', $this->page(), $found),
            'the heading "' . $heading . '" is not on ' . self::PAGE . ', so this case has nothing to read. Either the generator stopped '
            . 'printing it or it was renamed, and a count nobody prints is a check nobody runs.',
        );

        return (int) $found[1];
    }

    private function sectionNamed(string $heading): string
    {
        $pattern = '/^## ' . preg_quote($heading, '/') . ' — \d+\n(.*?)(?=^## |\z)/msu';

        $this->assertSame(1, preg_match($pattern, $this->page(), $match), 'section "' . $heading . '" of ' . self::PAGE);

        return $match[1];
    }

    /** @return array<string, string> `axis:line` => MET, CODED or MISSING. */
    private function criterionStates(): array
    {
        $states = [];

        foreach (glob($this->repositoryRoot() . '/docs/gcc/tracker/axis-*.md') ?: [] as $file) {
            preg_match('/axis-([a-m])-/', basename($file), $axis);

            foreach (file($file) ?: [] as $index => $line) {
                if (preg_match('/^\s*- \[(MET|CODED|MISSING)\]/', $line, $found)) {
                    $states[$axis[1] . ':' . ($index + 1)] = $found[1];
                }
            }
        }

        return $states;
    }

    private function page(): string
    {
        $path = $this->repositoryRoot() . '/docs/gcc/' . self::PAGE;
        $this->assertFileExists($path);

        return (string) file_get_contents($path);
    }
}
