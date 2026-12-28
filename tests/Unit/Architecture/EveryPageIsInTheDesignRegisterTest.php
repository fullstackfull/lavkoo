<?php

namespace Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;
use Tests\Support\DesignRegister;

/**
 * No page is forgotten: every template a person can see has its row in docs/design-system/register, a row that says it was
 * composed anew wears nothing of the old look, and the pages that still wait only become fewer.
 */
class EveryPageIsInTheDesignRegisterTest extends TestCase
{
    /** How many pages still wait, by product. Take a figure down when pages were composed; it never goes up. */
    private const WAITING_AT_MOST = ['papers' => 49, 'platform' => 137, 'vendor' => 109, 'website' => 105];

    private const HOW = 'Run `php scripts/design/register.php build` and commit docs/design-system/register.';

    private static DesignRegister $register;

    /** @var array<string, array<string, mixed>> */
    private static array $rows;

    public static function setUpBeforeClass(): void
    {
        self::$register = DesignRegister::of(dirname(__DIR__, 3));
        self::$rows = self::$register->rows();
    }

    public function test_every_page_has_a_row_and_every_row_a_page(): void
    {
        $pages = self::$register->pages();

        $this->assertGreaterThan(800, count($pages), 'The templates were not read.');
        $this->assertSame([], array_values(array_diff($pages, array_keys(self::$rows))), 'These pages have no row. ' . self::HOW);
        $this->assertSame([], array_values(array_diff(array_keys(self::$rows), $pages)), 'These rows have no page any more. ' . self::HOW);
    }

    public function test_a_page_said_to_be_composed_wears_nothing_of_the_old_look(): void
    {
        $wrong = [];
        foreach (self::$rows as $page => $row) {
            if ($row['state'] === DesignRegister::COMPOSED) {
                $marks = self::$register->marks($page);
                if (mb_strlen($row['composed'] ?? '') < 20) {
                    $wrong[] = "$page: nobody says what was composed there";
                }
                if ($marks !== [] && mb_strlen($row['keeps'] ?? '') < 20) {
                    $wrong[] = "$page: still wears " . json_encode($marks);
                }
            }
        }

        $this->assertSame([], $wrong);
    }

    public function test_a_page_without_anything_to_compose_says_why(): void
    {
        $silent = array_keys(array_filter(self::$rows, static fn (array $row): bool => $row['state'] === DesignRegister::APART && mb_strlen($row['why'] ?? '') < 20));

        $this->assertSame([], $silent);
    }

    public function test_the_pages_that_wait_only_become_fewer(): void
    {
        $waiting = array_fill_keys(array_keys(self::WAITING_AT_MOST), 0);
        foreach (self::$rows as $page => $row) {
            $this->assertContains($row['state'], [DesignRegister::WAITS, DesignRegister::COMPOSED, DesignRegister::APART], $page);
            $waiting[DesignRegister::placeOf($page)[0]] += (int) ($row['state'] === DesignRegister::WAITS);
        }

        foreach (self::WAITING_AT_MOST as $product => $most) {
            $this->assertLessThanOrEqual($most, $waiting[$product], "More pages of the $product wait to be composed than before. A new page is composed by docs/design-system/README.md from the start.");
        }
    }
}
