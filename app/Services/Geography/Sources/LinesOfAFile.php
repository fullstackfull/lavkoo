<?php

namespace App\Services\Geography\Sources;

use Generator;
use RuntimeException;

/** Reads a file of text, or one inside an archive, line by line and never whole. */
final class LinesOfAFile
{
    private const LONGEST_LINE = 1 << 20;

    /** @return Generator<int, string> */
    public static function of(string $path, ?string $entry = null): Generator
    {
        $stream = @fopen($entry === null ? $path : "zip://{$path}#{$entry}", 'rb');
        if ($stream === false) {
            throw new RuntimeException(basename($path) . ($entry === null ? '' : " has no {$entry}, or") . ' cannot be read.');
        }
        try {
            while (($line = fgets($stream, self::LONGEST_LINE)) !== false) {
                yield rtrim($line, "\r\n");
            }
        } finally {
            fclose($stream);
        }
    }
}
