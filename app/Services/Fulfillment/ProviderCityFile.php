<?php

namespace App\Services\Fulfillment;

use InvalidArgumentException;

/**
 * A courier's list of cities as a CSV with a heading line: `code` and a name (`name_ar`, `name_en`) for each city, and where the courier states them `region_code`,
 * `region_ar`, `region_en` and `country`. A file with one wrong line is refused whole and the line is named: half a courier's list is a list nobody checked.
 */
final class ProviderCityFile
{
    private const HEADINGS = ['code', 'name_ar', 'name_en', 'region_code', 'region_ar', 'region_en', 'country'];

    private const MAX_LINES = 100000;

    /**
     * @return list<array<string, string>> each city of the file by heading, an absent cell as an empty text
     *
     * @throws InvalidArgumentException naming the line
     */
    public static function read(string $path, string $country): array
    {
        $file = is_file($path) ? fopen($path, 'rb') : false;
        if ($file === false) {
            throw new InvalidArgumentException('The file does not exist or cannot be read.');
        }

        try {
            $headings = self::headings(fgetcsv($file, escape: ''));
            $cities = [];
            for ($line = 2; ($cells = fgetcsv($file, escape: '')) !== false; $line++) {
                if ($cells === [null]) {
                    continue;
                }
                $city = self::city(cells: $cells, headings: $headings, line: $line, country: $country);
                if (isset($cities[$city['code']])) {
                    throw new InvalidArgumentException(sprintf('Line %d repeats the code %s.', $line, $city['code']));
                }
                if (count($cities) === self::MAX_LINES) {
                    throw new InvalidArgumentException(sprintf('The file holds more than %d cities: it is not a city list.', self::MAX_LINES));
                }
                $cities[$city['code']] = $city;
            }
        } finally {
            fclose($file);
        }

        return $cities === [] ? throw new InvalidArgumentException('The file holds no city.') : array_values($cities);
    }

    /**
     * @param list<string|null>|false $cells
     * @return list<string>
     */
    private static function headings(array|false $cells): array
    {
        $headings = array_map(static fn (?string $cell): string => mb_strtolower(trim((string) preg_replace('/^\xEF\xBB\xBF/', '', (string) $cell))), $cells ?: []);
        $unknown = array_diff($headings, self::HEADINGS);
        if ($unknown !== [] || count($headings) !== count(array_unique($headings)) || !in_array('code', $headings, true) || array_intersect(['name_ar', 'name_en'], $headings) === []) {
            throw new InvalidArgumentException('The first line must name the columns: code, name_ar or name_en, and if wanted ' . implode(', ', array_slice(self::HEADINGS, 3)) . '.');
        }

        return $headings;
    }

    /**
     * @param list<string|null> $cells
     * @param list<string> $headings
     * @return array<string, string>
     */
    private static function city(array $cells, array $headings, int $line, string $country): array
    {
        if (count($cells) !== count($headings)) {
            throw new InvalidArgumentException(sprintf('Line %d has %d cells and the heading has %d.', $line, count($cells), count($headings)));
        }
        $city = array_combine($headings, array_map(static fn (?string $cell): string => trim((string) $cell), $cells)) + array_fill_keys(self::HEADINGS, '');

        return match (true) {
            !mb_check_encoding(implode('', $city), 'UTF-8') => throw new InvalidArgumentException(sprintf('Line %d is not written in UTF-8.', $line)),
            $city['code'] === '' => throw new InvalidArgumentException(sprintf('Line %d has no code.', $line)),
            $city['name_ar'] === '' && $city['name_en'] === '' => throw new InvalidArgumentException(sprintf('Line %d has no name.', $line)),
            self::isTooLong($city) => throw new InvalidArgumentException(sprintf('Line %d holds a text that is too long for a code or a name.', $line)),
            !in_array(strtoupper($city['country']), ['', $country], true) => throw new InvalidArgumentException(sprintf('Line %d is a city of %s, and the list is for %s.', $line, $city['country'], $country)),
            default => $city,
        };
    }

    /** @param array<string, string> $city */
    private static function isTooLong(array $city): bool
    {
        foreach ($city as $heading => $text) {
            if (mb_strlen($text) > (in_array($heading, ['code', 'region_code'], true) ? ProviderCityListStore::MAX_ID_LENGTH : ProviderCityListStore::MAX_NAME_LENGTH)) {
                return true;
            }
        }

        return false;
    }
}
