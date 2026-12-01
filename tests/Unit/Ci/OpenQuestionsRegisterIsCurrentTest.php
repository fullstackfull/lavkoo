<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;

/**
 * The one register of open questions is what its tool produces, and the tool still reads the five lists (M2-09).
 *
 * `docs/gcc/OPEN_QUESTIONS.md` exists because the questions were in five lists in three numbering schemes and nobody could say what was
 * still open. A hand-edited sixth list would be the sixth list: this runs the generator in `--check` mode, so the register in the tree
 * cannot drift from the lists it is made of, and asserts the register keeps the shape a reader relies on.
 */
class OpenQuestionsRegisterIsCurrentTest extends TestCase
{
    private const REGISTER = 'docs/gcc/OPEN_QUESTIONS.md';

    private const TOOL = 'docs/gcc/tools/build_open_questions_register.php';

    private function repositoryRoot(): string
    {
        return dirname(__DIR__, 3);
    }

    private function register(): string
    {
        $path = $this->repositoryRoot() . '/' . self::REGISTER;

        $this->assertFileExists($path, self::REGISTER . ' is the one register of open questions; run ' . self::TOOL);

        return (string) file_get_contents($path);
    }

    public function test_the_register_is_what_its_tool_produces(): void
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
            "the committed register is not what the generator produces, so it has drifted from the lists it is made of. Run:\n  php "
            . self::TOOL . "\n" . implode("\n", $output),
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

    public function test_a_row_is_answered_only_with_the_file_that_answers_it(): void
    {
        $register = $this->register();

        $this->assertMatchesRegularExpression(
            '/\*\*\d+ are OPEN\*\*/',
            $register,
            'the register no longer states how many questions are open, which is the number it exists to give',
        );

        foreach (explode("\n", $register) as $line) {
            if (!str_contains($line, '| ANSWERED |')) {
                continue;
            }

            $this->assertMatchesRegularExpression(
                '/\| `docs\/gcc\/[^`]+:\d+` \|/',
                $line,
                'a row is marked ANSWERED without naming the file and line that answers it: ' . $line,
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
}
