<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;
use Tests\Support\WalksTheDocsHub;

/**
 * `docs/gcc/WHAT-WAITS-ON-A-HUMAN-REVIEWER.md` carries one proposal per criterion that waits on a person this track is not.
 *
 * Point 5 of the owner's delegation of list C (2026-12-20) asks for exactly this and says what it is not: "لست أنت المراجع" -- you are not
 * the reviewer. So the document's whole value rests on two things staying true, and this guards both:
 *
 *  - **It holds the rows the blocked list holds.** The row set is asked of `build_blocked_list.php --of-class=…` rather than typed, so the
 *    two cannot drift. A row entering that class with no proposal, or a proposal left behind by a row that left it, makes the tool refuse
 *    to write -- and a refusal is invisible once the file is committed, so the published file is checked here against the class directly,
 *    not only through the generator's own `--check`.
 *  - **No entry reads as an answer.** Each is marked «بانتظار مراجعة بشرية», and the file says in its own first lines that it approves no
 *    wording, no legal position and no set of books. A proposal that lost its mark would read as a review that happened.
 *
 * And the third thing every register here needs: a reader arriving at the hub must get to it, which is the rule
 * {@see DeferredRiskRegisterIsReachableTest} states for the deferred risks.
 *
 * What this does NOT check is whether a proposal is GOOD. It cannot: the thing a proposal asks for is a judgement no test can make, which
 * is why the row is in this class at all.
 */
class EveryHumanReviewRowCarriesItsProposalTest extends TestCase
{
    private const REGISTER = 'WHAT-WAITS-ON-A-HUMAN-REVIEWER.md';

    private const TOOL = 'docs/gcc/tools/build_human_review_register.php';

    private const BLOCKED_LIST_TOOL = 'docs/gcc/tools/build_blocked_list.php';

    private const THE_CLASS = 'a human reviewer (legal, accounting, translation)';

    private const AWAITING = 'بانتظار مراجعة بشرية';

    use WalksTheDocsHub;

    private function repositoryRoot(): string
    {
        return dirname(__DIR__, 3);
    }

    public function test_the_register_is_what_its_tool_produces(): void
    {
        exec(
            sprintf('%s %s --check 2>&1', escapeshellarg(PHP_BINARY), escapeshellarg($this->repositoryRoot() . '/' . self::TOOL)),
            $output,
            $status,
        );

        $this->assertSame(
            0,
            $status,
            "the committed register is not what the generator produces. THIS IS THE GUARD DOING ITS JOB: either a criterion moved in an "
            . "axis file, or a row entered or left the class and its proposal has not been written or removed. The fix is ONE COMMAND, "
            . "and it REFUSES rather than writing a row with no proposal:\n  php " . self::TOOL . "\n" . implode("\n", $output),
        );
    }

    public function test_the_register_names_every_criterion_the_blocked_list_puts_in_this_class(): void
    {
        $register = $this->contentsOf(self::REGISTER);
        $ofClass = $this->criteriaOfTheClass();

        $this->assertNotSame([], $ofClass, 'the blocked list put no criterion in this class, so every case below would pass vacuously');

        foreach ($ofClass as $where => $headline) {
            [$file, $line] = explode(':', $where);
            preg_match('/^axis-([a-m])-/', $file, $matches);
            $id = ($matches[1] ?? '?') . ':' . $line;

            $this->assertStringContainsString(
                "## `{$id}` —",
                $register,
                "`{$id}` (\"{$headline}\") waits on a human reviewer and the register carries no proposal for it. A row cannot sit in that "
                . 'class unwritten: run `php ' . self::TOOL . '`, which refuses until PROPOSALS has an entry for it',
            );
        }
    }

    public function test_every_proposal_is_marked_awaiting_and_none_reads_as_an_answer(): void
    {
        $register = $this->contentsOf(self::REGISTER);

        $headings = preg_match_all('/^## `([a-m]:\d+)` —/m', $register, $matches) ? $matches[1] : [];

        $this->assertNotSame([], $headings, 'the register carries no proposal headings at all');

        $this->assertSame(
            count($headings),
            substr_count($register, '- **State:** «' . self::AWAITING . '»'),
            'every proposal must carry the mark that says it is awaiting a human review, and the number of marks does not match the number '
            . 'of proposals. An unmarked proposal reads as a review that happened, which is the one thing this document may never do',
        );

        $this->assertStringContainsString(
            'This document is not a review and contains no reviewer\'s answer.',
            $register,
            'the register must say in its own words that it approves nothing, because it is written by the party that is not the reviewer',
        );
    }

    public function test_a_reader_arriving_at_the_hub_gets_to_the_register(): void
    {
        $reached = $this->documentsReachableFromTheHub();

        $this->assertArrayHasKey(
            self::REGISTER,
            $reached,
            'the register of what waits on a human reviewer is not reachable from ' . self::DOCS . '/' . self::HUB
            . ', so a session that reads the hub first would never learn that fourteen criteria wait on a person. Reached from the hub: '
            . implode(', ', array_keys($reached)),
        );

        $this->assertContains(
            self::REGISTER,
            $this->linksIn(document: self::HUB),
            'the hub reaches the register only through another document. The hub is the first thing a session reads and this register is '
            . 'what it has to know not to attempt, so the hub links it itself',
        );
    }

    /** @return array<string, string> */
    private function criteriaOfTheClass(): array
    {
        $json = shell_exec(sprintf(
            '%s %s --of-class=%s',
            escapeshellarg(PHP_BINARY),
            escapeshellarg($this->repositoryRoot() . '/' . self::BLOCKED_LIST_TOOL),
            escapeshellarg(self::THE_CLASS),
        ));

        return json_decode((string) $json, true) ?? [];
    }
}
