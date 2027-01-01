<?php

namespace App\Services\Fulfillment\Providers\Entrusted;

/** Reads a table a person uploads: CSV in UTF-8 with the names of its columns in the first line. A file that is not that is refused whole. */
final class EntrustedSheet
{
    private const MOST_ROWS = 20000;
    private const MOST_BYTES = 5242880;

    /**
     * @param list<string> $columns what has to be there and filled
     * @param list<string> $optional
     * @return list<array<string, string>> @throws EntrustedRefusal
     */
    public static function rows(string $file, array $columns, array $optional = []): array
    {
        $text = str_starts_with($file, "\xEF\xBB\xBF") ? substr($file, 3) : $file;
        if (strlen($text) > self::MOST_BYTES || !mb_check_encoding($text, 'UTF-8')) {
            throw EntrustedRefusal::because('entrusted_file_cannot_be_read');
        }
        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $text);
        rewind($stream);
        $head = array_map(static fn (?string $name): string => mb_strtolower(trim((string) $name)), fgetcsv($stream, escape: '') ?: []);
        $missing = array_diff($columns, $head);
        if ($missing !== []) {
            throw EntrustedRefusal::because('entrusted_file_has_no_column', implode(', ', $missing));
        }

        $rows = [];
        for ($line = 2; ($cells = fgetcsv($stream, escape: '')) !== false; $line++) {
            if ($cells === [null] || implode('', $cells) === '') {
                continue;
            }
            $row = array_fill_keys([...$columns, ...$optional], '');
            foreach ($head as $at => $name) {
                if (isset($row[$name])) {
                    $row[$name] = trim((string) ($cells[$at] ?? ''));
                }
            }
            if (in_array('', array_intersect_key($row, array_flip($columns)), true) || count($rows) >= self::MOST_ROWS) {
                throw EntrustedRefusal::because('entrusted_file_line_is_not_complete', (string) $line);
            }
            $rows[] = $row;
        }
        fclose($stream);

        return $rows;
    }
}
