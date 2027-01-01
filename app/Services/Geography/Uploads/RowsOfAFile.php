<?php

namespace App\Services\Geography\Uploads;

use DateTimeInterface;
use Generator;
use OpenSpout\Common\Entity\Cell\FormulaCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Exception\OpenSpoutException;
use OpenSpout\Reader\XLSX\Reader;

/** The rows of a table, one at a time, each as its texts under the heads of its first row. */
final class RowsOfAFile
{
    private const LARGEST_JSON = 24 * 1024 ** 2;

    private const LONGEST_CELL = 2000;

    /**
     * @param array{path: string, format: string} $file
     * @return list<string>
     */
    public function heads(array $file): array
    {
        foreach ($this->raw($file) as $row) {
            return $this->headsOf($row);
        }

        throw new UploadRefusedException('the_file_is_empty');
    }

    /**
     * @param array{path: string, format: string} $file
     * @return Generator<int, array<string, string>> number of the line => the texts, empty ones left out
     */
    public function read(array $file): Generator
    {
        $heads = null;
        $line = 0;
        foreach ($this->raw($file) as $row) {
            $line++;
            if ($heads === null) {
                $heads = $this->headsOf($row);
                continue;
            }
            if ($line > (int) config('geography.upload.max_rows') + 1) {
                throw new UploadRefusedException('the_table_has_too_many_rows', ['most' => (int) config('geography.upload.max_rows')]);
            }
            $texts = [];
            foreach ($heads as $position => $head) {
                $text = $this->text($row[$position] ?? null);
                if ($text !== '') {
                    $texts[$head] = $text;
                }
            }
            if ($texts !== []) {
                yield $line => $texts;
            }
        }
    }

    /**
     * @param array{path: string, format: string} $file
     * @return Generator<int, list<mixed>>
     */
    private function raw(array $file): Generator
    {
        return match ($file['format']) {
            'xlsx' => $this->sheet($file['path']),
            'json' => $this->objects($this->decoded($file['path'])),
            'ndjson' => $this->objects($this->decodedLines($file['path'])),
            default => $this->separated($file['path'], $file['format'] === 'tsv' ? "\t" : null),
        };
    }

    /** @return Generator<int, list<mixed>> */
    private function separated(string $path, ?string $separator): Generator
    {
        $handle = fopen($path, 'rb');
        $first = (string) fgets($handle, 1 << 20);
        if (str_starts_with($first, "\xFF\xFE") || str_starts_with($first, "\xFE\xFF") || !mb_check_encoding($first, 'UTF-8')) {
            fclose($handle);

            throw new UploadRefusedException('the_letters_of_the_file_are_not_utf_8');
        }
        $separator ??= $this->separatorOf($first);
        fseek($handle, str_starts_with($first, "\xEF\xBB\xBF") ? 3 : 0);
        try {
            while (($row = fgetcsv($handle, 1 << 20, $separator, '"', '')) !== false) {
                if ($row !== [null]) {
                    yield $row;
                }
            }
        } finally {
            fclose($handle);
        }
    }

    private function separatorOf(string $line): string
    {
        $counts = array_map(static fn (string $sign): int => substr_count($line, $sign), [',' => ',', ';' => ';', "\t" => "\t", '|' => '|']);
        arsort($counts);

        return (string) array_key_first($counts);
    }

    /** @return Generator<int, list<mixed>> the first sheet alone */
    private function sheet(string $path): Generator
    {
        $reader = new Reader();
        try {
            $reader->open($path);
            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $row) {
                    yield $this->values($row);
                }
                break;
            }
        } catch (OpenSpoutException) {
            throw new UploadRefusedException('the_sheet_cannot_be_read');
        } finally {
            $reader->close();
        }
    }

    /** @return list<mixed> */
    private function values(Row $row): array
    {
        return array_map(static fn ($cell): mixed => $cell instanceof FormulaCell ? $cell->getComputedValue() : $cell->getValue(), $row->getCells());
    }

    /**
     * @param iterable<mixed> $objects
     * @return Generator<int, list<mixed>>
     */
    private function objects(iterable $objects): Generator
    {
        $heads = null;
        foreach ($objects as $object) {
            if (!is_array($object) || array_is_list($object)) {
                throw new UploadRefusedException('the_file_is_a_list_of_objects');
            }
            if ($heads === null) {
                $heads = array_map(strval(...), array_keys($object));
                yield $heads;
            }
            yield array_map(static fn (string $head): mixed => $object[$head] ?? null, $heads);
        }
    }

    /** @return list<mixed> */
    private function decoded(string $path): array
    {
        if (filesize($path) > self::LARGEST_JSON) {
            throw new UploadRefusedException('so_large_a_json_is_sent_with_one_object_on_each_line');
        }
        $data = json_decode((string) file_get_contents($path), true, 16);
        $data = is_array($data) && !array_is_list($data) ? (array_values(array_filter($data, static fn (mixed $value): bool => is_array($value) && array_is_list($value)))[0] ?? null) : $data;
        if (!is_array($data) || $data === []) {
            throw new UploadRefusedException('the_file_is_a_list_of_objects');
        }

        return $data;
    }

    /** @return Generator<int, mixed> */
    private function decodedLines(string $path): Generator
    {
        $handle = fopen($path, 'rb');
        try {
            while (($line = fgets($handle, 1 << 20)) !== false) {
                if (trim($line) !== '') {
                    yield json_decode($line, true, 16);
                }
            }
        } finally {
            fclose($handle);
        }
    }

    /**
     * @param list<mixed> $row
     * @return array<int, string> by position; a column without a head is not read
     */
    private function headsOf(array $row): array
    {
        if (count($row) > (int) config('geography.upload.max_columns')) {
            throw new UploadRefusedException('the_table_has_too_many_columns');
        }
        $heads = [];
        foreach ($row as $position => $head) {
            $head = mb_substr($this->text($head), 0, 80);
            if ($head !== '' && !in_array($head, $heads, true)) {
                $heads[$position] = $head;
            }
        }
        if ($heads === []) {
            throw new UploadRefusedException('the_first_row_names_the_columns');
        }

        return $heads;
    }

    private function text(mixed $value): string
    {
        $text = match (true) {
            is_string($value) => $value,
            is_bool($value) => $value ? '1' : '0',
            is_int($value) => (string) $value,
            is_float($value) => rtrim(rtrim(number_format($value, 7, '.', ''), '0'), '.'),
            $value instanceof DateTimeInterface => $value->format('Y-m-d'),
            is_array($value) => implode('|', array_filter($value, is_scalar(...))),
            default => '',
        };
        $text = mb_check_encoding($text, 'UTF-8') ? $text : '';

        return mb_substr(trim((string) preg_replace('/[\p{C}\s]+/u', ' ', $text)), 0, self::LONGEST_CELL);
    }
}
