<?php

namespace App\Services\SalesChannels\Support;

use InvalidArgumentException;

/** The item codes of a CSV a person exported from a channel's seller portal: the column that is named as the seller's own code, or the first one of a file with no heading. */
final class ItemCodesFile
{
    private const HEADINGS = ['partner_sku', 'partnersku', 'psku', 'seller_sku', 'sku'];

    private const LONGEST_CODE = 191;

    /**
     * @return list<string>
     * @throws InvalidArgumentException when the file cannot be read or holds no code
     */
    public static function read(string $path): array
    {
        $file = is_file($path) ? fopen($path, 'rb') : false;
        if ($file === false) {
            throw new InvalidArgumentException('The file does not exist or cannot be read.');
        }

        $codes = [];
        $column = null;
        try {
            while (($row = fgetcsv($file, escape: '')) !== false) {
                $cells = array_map(static fn (?string $cell): string => trim((string) preg_replace('/^\xEF\xBB\xBF/', '', (string) $cell)), $row);
                if ($column === null) {
                    $named = self::headingIn($cells);
                    $column = $named ?? 0;
                    if ($named !== null) {
                        continue;
                    }
                }
                $code = $cells[$column] ?? '';
                if (mb_strlen($code) > self::LONGEST_CODE) {
                    throw new InvalidArgumentException('A line of the file holds a code longer than any item code: it is not a list of codes.');
                }
                if ($code !== '') {
                    $codes[$code] = $code;
                }
            }
        } finally {
            fclose($file);
        }
        if ($codes === []) {
            throw new InvalidArgumentException('The file holds no item code.');
        }

        return array_values($codes);
    }

    /** @param list<string> $cells */
    private static function headingIn(array $cells): ?int
    {
        $names = array_map(static fn (string $cell): string => str_replace([' ', '-'], '_', mb_strtolower($cell)), $cells);
        foreach (self::HEADINGS as $heading) {
            $at = array_search($heading, $names, true);
            if ($at !== false) {
                return (int) $at;
            }
        }

        return null;
    }
}
