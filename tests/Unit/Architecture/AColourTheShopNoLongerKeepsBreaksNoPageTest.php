<?php

namespace Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * A product keeps the code of a colour, and the colour itself may be gone from the shop's list. One such product answered 500 for the whole
 * gallery of the panel, so whoever reads the name of a colour by its code says what is shown when there is none.
 */
class AColourTheShopNoLongerKeepsBreaksNoPageTest extends TestCase
{
    private const READS_A_NAME = '/(?:colorRepo->getFirstWhere\([^;]*\)|Color::where\(\'code\'[^;]*first\(\))\??->name[^;]*;/';

    public function test_every_reader_of_a_colours_name_has_words_for_a_colour_that_is_gone(): void
    {
        $readers = $withoutWords = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__, 3) . '/app', RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
            preg_match_all(self::READS_A_NAME, (string) file_get_contents($file->getPathname()), $found);
            foreach ($found[0] as $reader) {
                $readers[] = $reader;
                str_contains($reader, '??') || $withoutWords[] = $file->getFilename() . ': ' . $reader;
            }
        }

        $this->assertGreaterThan(5, count($readers));
        $this->assertSame([], $withoutWords);
    }
}
