<?php

namespace Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * A test that asks a report for a calendar period pins its clock first.
 *
 * The report screens group by week, month and year, so their tests write a fixture on a day they compute from `now()` and then ask the
 * report for the period `now()` is in. Both halves read the clock, and between them lies a write, a query and however long the suite
 * takes: across the period's last midnight the two halves name two different periods and the figure the case asserts is not there. The
 * same clock decides WHICH day is today, so a case that files a fixture midweek and another one on `now()` means one thing on six days
 * of the week and another on the seventh.
 *
 * Both failed in CI on 2026-12-08 (run 48115559158, job 147652499494): three cases of `AdminChartFiguresPerDateFilterTest` reported one
 * fixture too many because `config('app.timezone')` is Asia/Dhaka, so the job crossed into Wednesday six hours before UTC did and
 * Wednesday was the midweek day they filed on. Every job of the same commit that had finished before 18:00 UTC was green. A failure
 * that arrives with the hour cannot be found by re-running, which is the whole reason this is a guard and not a fix in three files.
 *
 * **What it asks for is a pin, not a particular pin.** `freezeTime()` holds the instant the case started; `travelTo()` moves it
 * somewhere the case chooses, which is what a case needs when it must know which weekday today is. Either answers the question *is this
 * case reading one clock or two*, and a case may also be pinned by its class's `setUp()` or by a helper of its own class.
 */
class EveryTestThatGroupsByACalendarPeriodPinsItsClockTest extends TestCase
{
    /** Reading the clock to name a calendar period: the shape whose two halves can fall on either side of a midnight. */
    private const GROUPS_BY_A_PERIOD = '/startOf(Week|Month|Year|Quarter)\(/';

    /** Pinning it, in the three forms this suite uses. */
    private const PINS_THE_CLOCK = '/\$this->(freezeTime|travelTo)\(|Carbon::setTestNow\(/';

    public function test_no_test_groups_by_a_calendar_period_on_an_unpinned_clock(): void
    {
        $this->assertSame([], $this->unpinned(), 'these read the clock twice to name one period, so a midnight between the two reads changes the answer');
    }

    public function test_the_scan_reads_the_suite_and_not_an_empty_list(): void
    {
        $files = $this->testFiles();

        // A scan that found nothing would pass the test above while reading nothing, which is the failure mode of every census.
        $this->assertGreaterThan(400, count($files));
        $this->assertContains('tests/Feature/Reports/AdminChartFiguresPerDateFilterTest.php', $files);
    }

    public function test_the_two_patterns_fire_on_the_shapes_they_describe(): void
    {
        $groups = [
            'the week the report is asked for' => 'now()->startOfWeek()',
            'the month a fixture day is taken from' => '$day = now()->startOfMonth()->setTime(9, 0);',
            'a year range' => 'Carbon::now()->startOfYear(), Carbon::now()->endOfYear()',
        ];
        foreach ($groups as $case => $line) {
            $this->assertMatchesRegularExpression(self::GROUPS_BY_A_PERIOD, $line, $case);
        }

        foreach ([
            'a day of the month, which names no period' => '$day = now()->subDays(3);',
            'the end of a period, which only ever appears beside its start' => 'now()->endOfWeek()',
        ] as $case => $line) {
            $this->assertDoesNotMatchRegularExpression(self::GROUPS_BY_A_PERIOD, $line, $case);
        }

        foreach ([
            'the freeze' => '$this->freezeTime();',
            'the travel' => '$this->travelTo(now()->startOfWeek()->addDays(4));',
            'the facade' => 'Carbon::setTestNow($wednesday);',
        ] as $case => $line) {
            $this->assertMatchesRegularExpression(self::PINS_THE_CLOCK, $line, $case);
        }

        $this->assertDoesNotMatchRegularExpression(self::PINS_THE_CLOCK, '$this->travel(5)->days();', 'travel() without a destination advances the clock, it does not pin it');
    }

    /**
     * The methods that group by a period and are not pinned: not by their own body, not by their class's `setUp()`, and not by a helper
     * of their own class that they call.
     *
     * @return list<string> "path::method"
     */
    private function unpinned(): array
    {
        $unpinned = [];

        foreach ($this->testFiles() as $path) {
            $methods = $this->methodsOf((string) file_get_contents($this->root() . '/' . $path));
            $pinners = array_keys(array_filter($methods, fn (string $body): bool => preg_match(self::PINS_THE_CLOCK, $body) === 1));

            foreach ($methods as $name => $body) {
                if (preg_match(self::GROUPS_BY_A_PERIOD, $body) !== 1 || in_array($name, $pinners, true)) {
                    continue;
                }
                if (in_array('setUp', $pinners, true) || $this->calls($body, $pinners)) {
                    continue;
                }
                $unpinned[] = $path . '::' . $name;
            }
        }

        return $unpinned;
    }

    /** Whether this body calls one of these methods of its own class. */
    private function calls(string $body, array $methods): bool
    {
        foreach ($methods as $method) {
            if (str_contains($body, '$this->' . $method . '(')) {
                return true;
            }
        }

        return false;
    }

    /**
     * The methods of a class, by name. Read from the source with a brace-counting scan rather than a regular expression, because a
     * method body holds braces of its own and a pattern that stops at the first `}` reads a quarter of a method and calls it whole.
     *
     * @return array<string, string> name => body
     */
    private function methodsOf(string $source): array
    {
        $methods = [];

        if (preg_match_all('/function\s+(\w+)\s*\(/', $source, $found, PREG_OFFSET_CAPTURE) === false) {
            return $methods;
        }

        foreach ($found[1] as $index => [$name, $_]) {
            $start = strpos($source, '{', (int) $found[0][$index][1]);
            if ($start === false) {
                continue;
            }
            $depth = 0;
            for ($at = $start; $at < strlen($source); $at++) {
                $depth += $source[$at] === '{' ? 1 : ($source[$at] === '}' ? -1 : 0);
                if ($depth === 0) {
                    $methods[$name] = substr($source, $start, $at - $start + 1);
                    break;
                }
            }
        }

        return $methods;
    }

    /** @return list<string> every test file of the suite, as a path from the root */
    private function testFiles(): array
    {
        $files = [];
        $walk = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->root() . '/tests', \FilesystemIterator::SKIP_DOTS));
        foreach ($walk as $file) {
            if ($file->isFile() && str_ends_with((string) $file, 'Test.php')) {
                $files[] = str_replace($this->root() . '/', '', (string) $file);
            }
        }
        sort($files);

        return $files;
    }

    private function root(): string
    {
        return dirname(__DIR__, 3);
    }
}
