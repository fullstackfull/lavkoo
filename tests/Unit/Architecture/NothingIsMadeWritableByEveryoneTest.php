<?php

namespace Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/** On a server that several shops share, a file everyone may write is a file the neighbour may write. A file is 0644 and a folder 0755, or closer. */
final class NothingIsMadeWritableByEveryoneTest extends TestCase
{
    public function test_no_code_gives_everyone_the_right_to_write(): void
    {
        $root = dirname(__DIR__, 3);
        $found = [];
        foreach (Finder::create()->files()->in(["{$root}/app", "{$root}/Modules", "{$root}/routes", "{$root}/config"])->name('*.php') as $file) {
            foreach (preg_split('/\R/', $file->getContents()) as $number => $line) {
                if (preg_match('/(?<![\d.])0o?[0-7]{2}[2367]\b/', $line) && preg_match('/chmod|mkdir|makeDirectory|DirectoryExists|MODE/i', $line)) {
                    $found[] = substr($file->getPathname(), strlen($root) + 1) . ':' . ($number + 1);
                }
            }
        }

        $this->assertSame([], $found);
    }
}
