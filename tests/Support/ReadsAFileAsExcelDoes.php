<?php

namespace Tests\Support;

/** What a double click on a CSV file shows: Excel takes its letters from the mark at the head of the file, and from the code page of the computer where there is none. */
trait ReadsAFileAsExcelDoes
{
    protected function asExcelReads(string $file): string
    {
        $mark = "\xEF\xBB\xBF";

        return str_starts_with($file, $mark) ? substr($file, strlen($mark)) : mb_convert_encoding($file, 'UTF-8', 'Windows-1252');
    }
}
