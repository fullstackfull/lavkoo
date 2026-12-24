<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;

/**
 * The four channel questions axis-i:436 claims are written for the owner are still written, and still written as questions (axis-i:436).
 *
 * The criterion is a claim about a DOCUMENT, and about four of its sections by number: that the open questions of the channels -- the
 * consent model, the Firebase project, the seller topic and the coupon limits -- are put to the owner in
 * `11-open-decisions-for-owner.md` as Q-04, Q-15, Q-32 and Q-44. Nothing read it, and the card's blockers field said the report was on a
 * branch that is not in `main`, which is how the row stayed CODED: the file has been on `main` since the discovery reports merged, byte
 * for byte what this tree holds.
 *
 * A report of this kind does not go wrong by being contradicted. It goes wrong in three ways a reader cannot check for themselves, and
 * each is a case below:
 *
 *   - a question is dropped, or renumbered, so the criterion cites an id the report no longer carries;
 *   - a question survives as a HEADING over a paragraph that no longer asks anything -- the shape the report gives every question is a
 *     stated question, why it matters, and the options with their evidence, and a row that loses the question keeps the heading;
 *   - the subject moves: Q-32 stops being about the Firebase project, or Q-44 about the seller's topic, while four headings still stand
 *     where the criterion points.
 *
 * What this does NOT check: whether any of the four has been ANSWERED. They have not, and answering them is the owner's; the criterion
 * asks only that they be written, which is why it is this guard and not a count of answers that closes it. `OpenQuestionsRegisterIsCurrentTest`
 * is where the answered state of Q-01..Q-50 is read, from the live documents that record an answer.
 *
 * The assertions are ASCII although the report is in Arabic: the ids, the mechanism names and the paths are the parts a guard can pin
 * without putting Arabic prose into a test file. The subject of each question is pinned by the ASCII token its own sentence carries --
 * `Firebase`, `lavkoo_seller`, `OrderManager.php`, `SendAbandonedCartReminders.php` -- which is also what a reader would look for.
 */
class TheChannelsOpenQuestionsAreWrittenForTheOwnerTest extends TestCase
{
    private const REPORT = 'docs/gcc/audits/2026-11-12-0115-discovery-01/11-open-decisions-for-owner.md';

    /**
     * The four questions the criterion cites, as `id => [the channel topic it stands for, the ASCII token its own text has to keep]`.
     *
     * The token is the mechanism or the file the question is ABOUT, taken from the question's own sentence, so a heading that kept its
     * number over a paragraph about something else fails here.
     */
    private const QUESTIONS = [
        'Q-04' => ['coupon limits and the first order', 'OrderManager.php'],
        'Q-15' => ['the marketing consent model, per channel and per market', 'SendAbandonedCartReminders.php'],
        'Q-32' => ['the Firebase project, the domains and the deep links', 'Firebase'],
        'Q-44' => ['the seller app\'s FCM topics', 'lavkoo_seller'],
    ];

    /** The three things the report asks of every question. A heading that lost them is a title, not a question put to anybody. */
    private const SHAPE = ['**السؤال:**', '**لماذا يهم:**'];

    public function test_every_question_the_criterion_cites_has_a_section_of_its_own(): void
    {
        $report = $this->report();

        foreach (self::QUESTIONS as $id => [$topic]) {
            $this->assertSame(
                1,
                preg_match('/^### ' . $id . ' /mu', $report),
                'axis-i:436 cites ' . $id . ' as where ' . $topic . ' is put to the owner, so ' . self::REPORT . ' has to carry exactly '
                . 'one section headed that way. A question that was renumbered leaves the criterion citing an id nobody can find.',
            );
        }
    }

    public function test_every_question_still_asks_something_and_says_why_it_matters(): void
    {
        foreach (self::QUESTIONS as $id => [$topic]) {
            $section = $this->sectionOf($id);

            foreach (self::SHAPE as $field) {
                $this->assertStringContainsString(
                    $field,
                    $section,
                    $id . ', which axis-i:436 cites for ' . $topic . ', no longer carries its ' . $field . ' field. The criterion\'s words '
                    . 'are "written for the owner": a heading over a paragraph that states no question is not a question put to anybody.',
                );
            }

            $this->assertStringContainsString(
                '؟',
                $section,
                $id . ' asks no question at all -- there is no question mark anywhere in the section. ' . $topic . ' is what the criterion '
                . 'says is being asked about.',
            );
        }
    }

    public function test_every_question_is_still_about_the_channel_the_criterion_names(): void
    {
        foreach (self::QUESTIONS as $id => [$topic, $token]) {
            $this->assertStringContainsString(
                $token,
                $this->sectionOf($id),
                $id . ' no longer names `' . $token . '`, which is the mechanism ' . $topic . ' turns on. A section can keep its number '
                . 'and change its subject, and then four headings stand exactly where axis-i:436 points and none of them is the question '
                . 'it claims.',
            );
        }
    }

    public function test_the_four_questions_are_the_ones_a_reader_reaches_from_the_index(): void
    {
        $report = $this->report();

        foreach (array_keys(self::QUESTIONS) as $id) {
            $this->assertSame(
                1,
                preg_match('/^\| ' . $id . ' \|/mu', $report),
                $id . ' is in no row of the report\'s own index table, so a reader who opens ' . self::REPORT . ' at the top is not led '
                . 'to it. The criterion claims the questions are written FOR somebody, which means reachable.',
            );
        }
    }

    private function sectionOf(string $id): string
    {
        $pattern = '/^### ' . $id . ' [^\n]*\n(.*?)(?=^### |\z)/msu';

        $this->assertSame(1, preg_match($pattern, $this->report(), $match), 'section ' . $id . ' of ' . self::REPORT);

        return $match[1];
    }

    private function report(): string
    {
        $path = dirname(__DIR__, 3) . '/' . self::REPORT;
        $this->assertFileExists($path);

        return (string) file_get_contents($path);
    }
}
