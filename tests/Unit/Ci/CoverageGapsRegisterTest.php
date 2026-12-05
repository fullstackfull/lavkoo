<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;
use Tests\Support\WalksTheDocsHub;

/**
 * M3-15: what could not be inspected is stated as a coverage gap, in ONE current register that names who can close each.
 *
 * Three registers came before it. 03a and 03b enumerate 286 gaps by id and 03a groups its open ones by the party required, but they are
 * dated 2026-11-12, before every draft; `tracker/coverage-gaps.md` lists what each assessment unit could not inspect and names no closing
 * party at all. A gap with no owner is a complaint, not a register: nobody can act on it and nobody can tell when it became closable.
 *
 * So `COVERAGE_GAPS.md` is the current register, and these cases hold it to the three things that make it one:
 *
 *  - every row names a party from its own declared list, so a row cannot be added without saying whose it is;
 *  - every document a row points at is really there, because a pointer that leads nowhere is the same as no pointer;
 *  - the counts it quotes for 03a and 03b are the counts those files state, so the arithmetic cannot drift away from its source;
 *  - and it is reached by following links from the hub, the way a reader arrives.
 */
class CoverageGapsRegisterTest extends TestCase
{
    use WalksTheDocsHub;

    private const REGISTER = 'COVERAGE_GAPS.md';

    /** The parties the register declares. A row closed by nobody on this list is a row nobody can act on. */
    private const PARTIES = [
        'Owner',
        'Owner (production read)',
        'Owner (repository settings)',
        'A named person',
        'An outside party',
        'A CI run',
        'A session',
    ];

    /** The earlier registers, which this one points at for the per-id detail and does not replace. */
    private const EARLIER = [
        'audits/2026-11-12-1240-discovery-02-followup/03a-coverage-gaps-e01-e11.md',
        'audits/2026-11-12-1240-discovery-02-followup/03b-coverage-gaps-e12-e23.md',
        'audits/2026-11-12-1240-discovery-02-followup/03-n1-n8-and-coverage-gaps.md',
        'tracker/coverage-gaps.md',
    ];

    public function test_every_gap_names_a_party_that_can_close_it(): void
    {
        $rows = $this->gapRows();

        $this->assertGreaterThanOrEqual(20, count($rows), 'the register holds fewer gaps than the earlier registers and the handoffs name');

        foreach ($rows as $number => $cells) {
            $this->assertCount(6, $cells, "gap {$number} must give the gap, why it could not be inspected, who can close it, since when and where the detail is");

            foreach ([1 => 'what the gap is', 2 => 'why it could not be inspected', 4 => 'since when', 5 => 'where the detail is'] as $index => $what) {
                $this->assertNotSame('', trim($cells[$index]), "gap {$number} does not say {$what}");
            }

            $this->assertContains(
                $this->partyOf($cells[3]),
                self::PARTIES,
                "gap {$number} is closed by nobody the register declares: {$cells[3]}",
            );
        }
    }

    public function test_every_gap_is_still_open_and_says_since_when(): void
    {
        foreach ($this->gapRows() as $number => $cells) {
            $this->assertMatchesRegularExpression(
                '/^20\d\d-\d\d-\d\d$/',
                trim($cells[4]),
                "gap {$number}'s 'since' is not a date, so nobody can tell how long it has been open",
            );
        }
    }

    public function test_every_document_a_gap_points_at_is_there(): void
    {
        $missing = [];

        foreach ($this->gapRows() as $number => $cells) {
            foreach ($this->documentsNamedIn(text: $cells[3] . ' ' . $cells[5]) as $named) {
                if (!is_file($this->repositoryRoot() . '/' . self::DOCS . '/' . $named) && !is_file($this->repositoryRoot() . '/' . $named)) {
                    $missing[] = "gap {$number} points at {$named}";
                }
            }
        }

        $this->assertSame([], $missing, "A pointer that leads nowhere is the same as no pointer:\n  " . implode("\n  ", $missing));
    }

    public function test_the_earlier_registers_are_named_and_are_still_there(): void
    {
        $text = $this->contentsOf(document: self::REGISTER);

        foreach (self::EARLIER as $register) {
            $this->assertFileExists($this->repositoryRoot() . '/' . self::DOCS . '/' . $register, $register . ' has gone');
            $this->assertStringContainsString(
                basename($register),
                $text,
                'the current register must point at ' . basename($register) . ' for the per-id detail rather than appear to replace it',
            );
        }
    }

    /** The arithmetic of the 286 is its source's, and a figure retyped here has to stay the figure that file states. */
    public function test_the_counts_quoted_for_the_earlier_registers_are_the_counts_those_files_state(): void
    {
        $text = $this->contentsOf(document: self::REGISTER);
        $arithmetic = $this->contentsOf(document: 'audits/2026-11-12-1240-discovery-02-followup/03-n1-n8-and-coverage-gaps.md');

        foreach (['286', '36', '231', '19'] as $figure) {
            $this->assertStringContainsString($figure, $text, "the register no longer quotes {$figure}");
            $this->assertStringContainsString($figure, $arithmetic, "03-n1-n8 no longer states {$figure}, so the register is quoting a figure its source does not");
        }

        $this->assertStringContainsString('149', $this->contentsOf(document: self::EARLIER[0]), '03a no longer states its own total of 149');
        $this->assertStringContainsString('137', $this->contentsOf(document: self::EARLIER[1]), '03b no longer states its own total of 137');
    }

    public function test_the_register_is_reached_by_following_links_from_the_hub(): void
    {
        $reached = $this->documentsReachableFromTheHub();

        $this->assertArrayHasKey(self::REGISTER, $reached, 'nothing a reader opens leads to the register of coverage gaps');
        $this->assertArrayNotHasKey('NO_DOCUMENT_LINKS_THIS.md', $reached, 'the walk reaches names that are in no link at all');
    }

    /**
     * The rows of the register's gap table, by the number in their first column.
     *
     * @return array<int, list<string>>
     */
    private function gapRows(): array
    {
        $rows = [];

        foreach (explode("\n", $this->contentsOf(document: self::REGISTER)) as $line) {
            if (preg_match('/^\|\s*(\d+)\s*\|/', trim($line), $match) !== 1) {
                continue;
            }

            $rows[(int) $match[1]] = array_map('trim', explode('|', trim($line, "| \t")));
        }

        $this->assertNotSame([], $rows, 'no gap row was read out of the register, so everything above means nothing');

        return $rows;
    }

    /** The party a cell names, with the emphasis and the parenthetical reason a row may add after it stripped. */
    private function partyOf(string $cell): string
    {
        $party = trim(str_replace('**', '', $cell));

        if (preg_match('/^(Owner \((?:production read|repository settings)\)|Owner|A named person|An outside party|A CI run|A session)/', $party, $match) === 1) {
            return $match[1];
        }

        return $party;
    }
}
