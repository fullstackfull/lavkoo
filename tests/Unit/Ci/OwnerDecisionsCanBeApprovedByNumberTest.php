<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;

/**
 * The owner approves a decision BY NUMBER, so every numbered item of the register has to name exactly one thing (M2-09).
 *
 * **Why this exists.** Two different round-13 findings were both written as item 18 -- a shop's unsent seller notifications and the
 * password reset that writes a seller's telephone number to the log -- while 19 belonged to a third. "Approve item 18" named two
 * things at once, and one of them was a security decision. Nothing checked it, because the register is prose and the numbers are
 * written by hand each round.
 *
 * **The register numbers in four formats, and that is not a defect to fix here.** Items 1-14 are rows of a table; the round sections
 * number their own findings `1.`, `2.`, `3.`, so "round 9 item 1" and "item 1 of the table" are different things and a reference has to
 * name its section; the FAST round names its items by the criterion they are about (`G-07's fifth criterion`) in bold bullets; and the
 * series the owner quotes as a bare number is the bold one, `**15.**` upwards, which runs across sections and includes `**Item 19.**`.
 * Only the BOLD series is guarded, because that is the series a bare number refers to and where the collision happened.
 *
 * **A case was written here and removed, and the reason is the useful part.** It asserted that every section putting something to the
 * owner carries at least one referable item -- and its own mutation, deleting the item from a section, left it GREEN: the options of an
 * item are spelled `1. **RECOMMENDED ...`, exactly like an item of a round's own list, so "this section numbers its items" cannot be
 * told from "this section lists options" by text alone. A case that cannot fail on the mutation it exists to catch is not evidence of
 * anything, so it is gone rather than left looking like cover.
 *
 * **File order is NOT guarded, and the reason is worth keeping.** Item 20 is written above item 19, because 19 was already quoted by
 * two handoff sections, `EXECUTION_STATE.md` and a test docblock when 20 was given its number, and renumbering a quoted item breaks
 * every reference to it to buy nothing. A number here is an identifier, not a position.
 *
 * What it deliberately does NOT do is renumber anything or read what the items say. The register is the owner's record; this only
 * asserts that it can be referred to.
 */
class OwnerDecisionsCanBeApprovedByNumberTest extends TestCase
{
    private const REGISTER = 'docs/gcc/tracker/owner-decisions.md';

    /** The series the owner quotes as a bare number. An option of an item, a rule of an authorization and a decimal in prose are all
     * `N.` at a line start, so only a BOLD number counts here. */
    private const BOLD_ITEM = '/^\*\*(?:Item )?(\d{1,3})\.\s/m';

    private function register(): string
    {
        $text = (string) file_get_contents(dirname(__DIR__, 3) . '/' . self::REGISTER);

        $this->assertNotSame('', $text, self::REGISTER . ' was not found, so this guard would pass on nothing');

        return $text;
    }

    public function test_no_two_items_carry_the_same_number(): void
    {
        preg_match_all(self::BOLD_ITEM, $this->register(), $matches);

        $numbers = array_map('intval', $matches[1]);
        $duplicated = array_values(array_unique(array_diff_assoc($numbers, array_unique($numbers))));

        $this->assertSame(
            [],
            $duplicated,
            'two items of the owner register carry the same number (' . implode(', ', $duplicated) . '), so approving it by number names more than one thing',
        );
    }

    public function test_the_numbers_are_a_run_with_no_gap_so_a_missing_item_is_visible(): void
    {
        preg_match_all(self::BOLD_ITEM, $this->register(), $matches);

        $numbers = array_unique(array_map('intval', $matches[1]));
        sort($numbers);

        $this->assertSame(
            range(min($numbers), max($numbers)),
            $numbers,
            'the item numbers of the owner register have a gap in them: an item was renumbered or removed and the one that quoted it now points at nothing',
        );
    }
}
