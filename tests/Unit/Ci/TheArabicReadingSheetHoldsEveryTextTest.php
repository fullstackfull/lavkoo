<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/**
 * Every Arabic text this programme added, from the last commit before it to this tree, is on the sheet the native reader works from (`axis-m:311`).
 *
 * `scripts/ci/arabic-review-guard.php` asks it of the lines ONE change adds. Whether the whole is on a list was never asked, and the list that guard reads begins at the
 * fourteenth merge: 1,364 lines written before that were on none. The sheet is counted from the beginning, so this needs the whole history.
 */
class TheArabicReadingSheetHoldsEveryTextTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../..';

    private const SHEET = self::ROOT . '/docs/gcc/reviews/R5-arabic-texts-of-the-platform.md';

    public function test_no_arabic_text_of_the_programme_is_missing_from_the_readers_sheet(): void
    {
        $check = $this->check(self::SHEET);

        $this->assertSame(0, $check->getExitCode(), $check->getErrorOutput());
    }

    public function test_a_text_that_was_taken_off_the_sheet_is_named(): void
    {
        $rows = file(self::SHEET);
        $numbered = array_keys(array_filter($rows, static fn (string $row): bool => preg_match('/^\| \d+ \| /', $row) === 1));

        // A sentence of the language files, and the last name of a place: the two are read from different files.
        foreach ([$numbered[0], end($numbered)] as $taken) {
            $text = explode(' | ', $rows[$taken])[1];
            $kept = tempnam(sys_get_temp_dir(), 'sheet');
            file_put_contents($kept, implode('', array_filter($rows, static fn (string $row): bool => !str_contains($row, "| {$text} |"))));
            $check = $this->check($kept);
            unlink($kept);

            $this->assertSame(1, $check->getExitCode());
            $this->assertStringContainsString("is not on it: {$text}", $check->getErrorOutput());
        }
    }

    private function check(string $sheet): Process
    {
        $check = new Process(['php', 'docs/gcc/tools/build_arabic_reading_sheet.php', '--check', $sheet], self::ROOT);
        $check->run();
        if ($check->getExitCode() === 2) {
            $this->markTestSkipped('the clone is shallow, so nothing can be compared with the time before the programme');
        }

        return $check;
    }
}
