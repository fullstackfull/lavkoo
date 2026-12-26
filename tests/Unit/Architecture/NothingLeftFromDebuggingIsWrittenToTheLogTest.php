<?php

namespace Tests\Unit\Architecture;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/** Two lines marked DEBUG were written as warnings for every order that was placed, in front of the warnings somebody has to read. */
class NothingLeftFromDebuggingIsWrittenToTheLogTest extends TestCase
{
    private const A_LINE_MARKED_AS_DEBUGGING = '/(?:Log::|logger\(\)->)(?:info|notice|warning|error|critical|alert|emergency)\(\s*[\'"][^\'"]*\bDEBUG\b/';

    public function test_no_line_of_the_log_is_marked_as_debugging(): void
    {
        $found = [];
        foreach (['app', 'Modules'] as $folder) {
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__, 3) . "/{$folder}", FilesystemIterator::SKIP_DOTS)) as $file) {
                if ($file->getExtension() === 'php' && preg_match(self::A_LINE_MARKED_AS_DEBUGGING, (string) file_get_contents($file->getPathname())) === 1) {
                    $found[] = $file->getPathname();
                }
            }
        }

        $this->assertSame([], $found, 'A line that was written to look for a fault goes out with the fault.');
    }
}
