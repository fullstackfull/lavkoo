<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;

/**
 * m:453: the restricted security annexes are read by someone.
 *
 * Only a person the owner names can read them, and no test can. What this holds is that the person's sheet leaves nothing out: every id of
 * the public triage has one line, the P0 ones first, with a place for each of the three answers. And that the sheet stays a list of ids: it
 * is public, so it says no more about a finding than the triage does.
 */
class TheReadingSheetOfTheRestrictedAnnexesNamesEveryIdTest extends TestCase
{
    private const TRIAGE = 'audits/2026-11-12-1240-discovery-02-followup/01-security-triage-public.md';

    private const SHEET = 'reviews/restricted-annexes-reading-sheet.md';

    private const IDS = 222;

    private const PRIORITY_IDS = 27;

    public function test_every_id_of_the_triage_has_one_line_and_the_urgent_ones_come_first(): void
    {
        $triaged = $this->linesById(self::TRIAGE, '/^\| (SEC-E\d+-\d+) \|/m');
        $listed = $this->linesById(self::SHEET, '/^\| `(SEC-E\d+-\d+)` \|/m');

        $this->assertCount(self::IDS, $triaged, 'this reader no longer finds the ids of the triage');
        $this->assertEqualsCanonicalizing(array_keys($triaged), array_keys($listed));

        $urgent = array_keys(array_filter($triaged, static fn (string $line): bool => str_contains($line, 'P0')));
        $this->assertCount(self::PRIORITY_IDS, $urgent);
        $this->assertSame($urgent, array_slice(array_keys($listed), 0, self::PRIORITY_IDS));
    }

    public function test_a_line_has_a_place_for_each_answer_and_says_nothing_of_the_finding(): void
    {
        $this->assertStringContainsString('| Closed by | Still open | Claim withdrawn |', $this->document(self::SHEET));

        foreach ($this->linesById(self::SHEET, '/^\| `(SEC-E\d+-\d+)` \|/m') as $id => $line) {
            $cells = array_map('trim', explode('|', trim($line, '|')));

            $this->assertCount(6, $cells, "{$id} has not one cell for each answer");
            $this->assertDoesNotMatchRegularExpression('/\.php|\.dart|::|https?:/', $cells[1] . $cells[2], "{$id} says where or how, on a public page");
        }
    }

    public function test_the_reading_has_its_row_in_the_register_of_the_reviews(): void
    {
        $this->assertMatchesRegularExpression(
            '/^## Readings that no pull request triggers$.+?^\| The restricted security annexes [^\n]+\(' . preg_quote(self::SHEET, '/') . '\)/ms',
            $this->document('REVIEW_GATES.md'),
        );
    }

    /** @return array<string, string> the lines, by the id each begins with */
    private function linesById(string $document, string $beginning): array
    {
        $byId = [];
        foreach (explode("\n", $this->document($document)) as $line) {
            if (preg_match($beginning, $line, $id) === 1) {
                $this->assertArrayNotHasKey($id[1], $byId, "{$id[1]} has two lines in {$document}");
                $byId[$id[1]] = $line;
            }
        }

        return $byId;
    }

    private function document(string $name): string
    {
        return (string) file_get_contents(dirname(__DIR__, 3) . '/docs/gcc/' . $name);
    }
}
