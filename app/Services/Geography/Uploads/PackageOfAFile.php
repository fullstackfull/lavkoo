<?php

namespace App\Services\Geography\Uploads;

use App\Enums\Geography\PlaceLevel;
use App\Services\Geography\Directory\PlaceText;
use App\Services\Geography\Package\PackageWriter;
use App\Services\Geography\Package\PlaceRow;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * Makes a package out of a table, so that a file of a person goes the same way as the world: laid aside, compared, looked at, published whole, taken back. It
 * only adds. A row that speaks of a place the directory has gives it its names and codes; a row whose place above is not certain is set apart and not guessed.
 */
final class PackageOfAFile
{
    /** What a row of the directory itself is called in the package: it only says where others lie. */
    public const STANDING = '=';

    private const SAMPLES = 200;

    /** @var array<string, array<string, int>> */
    private array $counts = [];

    /** @var array<string, list<array{0: string, 1: string, 2: string|null}>> */
    private array $samples = [];

    /** @var array<string, array<int, true>> */
    private array $anchors = [];

    /** @var array<string, array{level: string, our: int|null}> */
    private array $laid = [];

    public function __construct(private readonly RowsOfAFile $rows, private readonly PackageWriter $writer, private readonly StandingPlaces $standing)
    {
    }

    /**
     * @param array{path: string, format: string, called: string, sha256: string} $file
     * @param array<string, string> $map what a column means => its head
     * @param array{country: string, level: string, source: string, licence: string|null, url: string|null, may_be_passed_on: bool} $said what the person says of the whole file
     * @return string the path of the package
     */
    public function make(array $file, array $map, array $said): string
    {
        $this->counts = $this->samples = $this->anchors = $this->laid = [];
        $work = config('geography.directory') . '/work/file-' . Str::lower(Str::random(12));
        File::ensureDirectoryExists($work, 0750);
        try {
            $countries = $this->sortByLevel($file, $map, $said, $work);
            $about = [];
            foreach ($countries as $country) {
                $files = $this->writeCountry($work, $country);
                if ($files !== null) {
                    $about[$country] = ['files' => ['places' => $files], 'problems' => ['counts' => $this->counts[$country] ?? [], 'rows' => $this->samples[$country] ?? []]];
                }
            }
            if ($about === []) {
                $first = array_key_first($this->counts[$said['country']] ?? ['no_row' => 1]);

                throw new UploadRefusedException('no_row_of_the_file_is_a_place', ['why' => (string) $first]);
            }
            $code = self::codeOf($said['source']);
            $version = $code . '-' . now()->format('Ymd-His') . '-' . substr($file['sha256'], 0, 6);
            $target = config('geography.directory') . "/incoming/{$version}.zip";
            File::ensureDirectoryExists(dirname($target), 0750);
            $this->writer->write(
                path: $target, version: $version, sourceCode: $code, countries: $about, takenOn: now()->toDateString(), covers: 'part',
                sources: [$code => [
                    'name' => $said['source'], 'url' => $said['url'], 'licence' => $said['licence'], 'licence_url' => null, 'attribution' => $said['may_be_passed_on'] ? $said['source'] : null,
                    'terms_note' => null, 'may_be_passed_on' => $said['may_be_passed_on'], 'file' => $file['called'], 'sha256' => $file['sha256'], 'columns' => $map,
                ]],
            );

            return $target;
        } finally {
            File::deleteDirectory($work);
        }
    }

    public static function codeOf(string $source): string
    {
        $slug = Str::slug($source);

        return 'file-' . mb_substr($slug === '' ? hash('xxh3', $source) : $slug, 0, 30);
    }

    /**
     * @param array{path: string, format: string} $file
     * @param array<string, string> $map
     * @param array{country: string, level: string} $said
     * @return list<string>
     */
    private function sortByLevel(array $file, array $map, array $said, string $work): array
    {
        $open = [];
        $countries = [];
        foreach ($this->rows->read($file) as $line => $texts) {
            $row = [];
            foreach ($map as $meaning => $head) {
                if (isset($texts[$head])) {
                    $row[$meaning] = $texts[$head];
                }
            }
            $country = strtoupper($row[ColumnsOfAFile::COUNTRY] ?? $said['country']);
            if (preg_match('/^[A-Z]{2}$/', $country) !== 1) {
                $this->apart($said['country'], 'unknown_country', $line, $country);
                continue;
            }
            $countries[$country] = true;
            $level = WordsForALevel::level($row[ColumnsOfAFile::LEVEL] ?? $said['level']);
            if ($level === null || $level === PlaceLevel::Country) {
                $this->apart($country, 'unknown_level', $line, $row[ColumnsOfAFile::LEVEL] ?? '');
                continue;
            }
            $name = $row[ColumnsOfAFile::NAME] ?? $row[ColumnsOfAFile::ENGLISH] ?? $row[ColumnsOfAFile::ARABIC] ?? '';
            if (PlaceText::key($name) === '' || mb_strlen($name) > PlaceRow::MAX_NAME) {
                $this->apart($country, 'no_name', $line, $name);
                continue;
            }
            $open["{$country}.{$level->value}"] ??= fopen("{$work}/{$country}.{$level->value}", 'wb');
            fwrite($open["{$country}.{$level->value}"], json_encode(['line' => $line, 'name' => $name] + $row, JSON_UNESCAPED_UNICODE) . "\n");
        }
        array_map(fclose(...), $open);

        return array_keys($countries);
    }

    /** @return array{path: string, rows: int, sha256: string}|null */
    private function writeCountry(string $work, string $country): ?array
    {
        if ($this->standing->country($country) === null) {
            $this->apart($country, 'country_not_in_the_directory', 0, $country);

            return null;
        }

        $body = "{$work}/{$country}.body";
        $out = fopen($body, 'wb');
        $written = 0;
        foreach (PlaceLevel::cases() as $level) {
            $path = "{$work}/{$country}.{$level->value}";
            $waiting = is_file($path) ? $this->lines($path) : [];
            do {
                $later = [];
                $before = $written;
                foreach ($waiting as $row) {
                    $laid = $this->place($country, $level, $row, $later);
                    if ($laid !== null) {
                        fwrite($out, PlaceRow::line($laid) . "\n");
                        $written++;
                    }
                }
                $waiting = $later;
            } while ($later !== [] && $written > $before);
            foreach ($later as $row) {
                $this->apart($country, 'parent_missing', $row['line'], $row['name']);
            }
        }
        fclose($out);
        if ($written === 0) {
            return null;
        }

        $target = "{$work}/{$country}.places.ndjson";
        $file = fopen($target, 'wb');
        foreach (array_keys($this->anchors[$country] ?? []) as $number) {
            $place = $this->standing->byNumber($country, (string) $number);
            fwrite($file, PlaceRow::line(['r' => self::STANDING . $number, 'l' => $place->level, 'n' => $place->name, 'm' => $number, 'a' => 1]) . "\n");
            $written++;
        }
        $from = fopen($body, 'rb');
        stream_copy_to_stream($from, $file);
        fclose($from);
        fclose($file);

        return ['path' => $target, 'rows' => $written, 'sha256' => hash_file('sha256', $target)];
    }

    /**
     * @param array<string, mixed> $row
     * @param list<array<string, mixed>> $later rows whose place above is of the same level and was not read yet
     * @return array<string, mixed>|null
     */
    private function place(string $country, PlaceLevel $level, array $row, array &$later): ?array
    {
        $point = $this->point($country, $row);
        if ($point === null) {
            return null;
        }
        $names = array_values(array_unique(array_filter([$row['name'], $row[ColumnsOfAFile::ARABIC] ?? null, $row[ColumnsOfAFile::ENGLISH] ?? null])));
        $number = $row[ColumnsOfAFile::NUMBER] ?? null;
        $above = $this->above($country, $level, $row);
        if ($above === 'later') {
            $later[] = $row;

            return null;
        }
        $our = isset($row[ColumnsOfAFile::OUR_NUMBER]) ? $this->standing->byNumber($country, $row[ColumnsOfAFile::OUR_NUMBER]) : null;
        if (isset($row[ColumnsOfAFile::OUR_NUMBER]) && $our === null) {
            $this->apart($country, 'our_number_unknown', $row['line'], $row[ColumnsOfAFile::OUR_NUMBER]);

            return null;
        }
        if ($above === null && $our === null) {
            $this->apart($country, 'parent_not_certain', $row['line'], $row['name']);

            return null;
        }
        [$parentRef, $parentOur] = $above ?? [null, null];
        if ($our === null && $parentOur !== null) {
            $our = $this->standing->same($country, $level, $parentOur, $names, $point[0], $point[1]);
        }

        $ref = mb_substr($number ?? 'h' . hash('xxh3', implode('|', [$level->value, $parentRef, PlaceText::key($row['name'])])), 0, PlaceRow::MAX_REF);
        if (isset($this->laid["{$country}:{$ref}"])) {
            $this->apart($country, 'double', $row['line'], $ref);

            return null;
        }
        $this->laid["{$country}:{$ref}"] = ['level' => $level->value, 'our' => $our === null ? null : (int) $our->id];
        if ($our === null && str_starts_with((string) $parentRef, self::STANDING)) {
            $this->anchors[$country][(int) $parentOur] = true;
        }

        return [
            'r' => $ref, 'u' => $our === null ? $parentRef : null, 'l' => $level->value, 'n' => $row['name'], 'y' => $point[0], 'x' => $point[1],
            'p' => isset($row[ColumnsOfAFile::POPULATION]) ? (int) preg_replace('/\D/', '', $row[ColumnsOfAFile::POPULATION]) : null,
            's' => in_array(PlaceText::key($row[ColumnsOfAFile::STATUS] ?? ''), ['historic', 'abandoned', 'تاريخي', 'مهجور'], true) ? 'historic' : 'active',
            'c' => 1, 't' => $this->names($row), 'z' => $this->split($row[ColumnsOfAFile::POSTCODES] ?? ''), 'm' => $our === null ? null : (int) $our->id,
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @return array{0: string, 1: int|null}|string|null the number in the package and ours, `later` where the file has it further on, null where it is not certain
     */
    private function above(string $country, PlaceLevel $level, array $row): array|string|null
    {
        $parentNumber = $row[ColumnsOfAFile::PARENT_NUMBER] ?? null;
        if ($parentNumber !== null) {
            $parent = $this->laid["{$country}:{$parentNumber}"] ?? null;

            return $parent === null ? 'later' : [$parentNumber, $parent['our']];
        }

        $place = match (true) {
            isset($row[ColumnsOfAFile::OUR_PARENT]) => $this->standing->byNumber($country, $row[ColumnsOfAFile::OUR_PARENT]),
            isset($row[ColumnsOfAFile::CITY]) && $level !== PlaceLevel::Locality => $this->town($country, $row),
            isset($row[ColumnsOfAFile::REGION]) => $this->standing->division($country, $row[ColumnsOfAFile::REGION]),
            $level === PlaceLevel::District || $level === PlaceLevel::Block => null,
            default => $this->standing->country($country),
        };

        return $place === null ? null : [self::STANDING . $place->id, (int) $place->id];
    }

    /** @param array<string, mixed> $row */
    private function town(string $country, array $row): ?object
    {
        $region = isset($row[ColumnsOfAFile::REGION]) ? $this->standing->division($country, $row[ColumnsOfAFile::REGION]) : null;

        return isset($row[ColumnsOfAFile::REGION]) && $region === null ? null : $this->standing->town($country, $row[ColumnsOfAFile::CITY], $region);
    }

    /**
     * @param array<string, mixed> $row
     * @return array{0: float|null, 1: float|null}|null null where what stands there is no point
     */
    private function point(string $country, array $row): ?array
    {
        $texts = [$row[ColumnsOfAFile::LATITUDE] ?? null, $row[ColumnsOfAFile::LONGITUDE] ?? null];
        if ($texts === [null, null]) {
            return [null, null];
        }
        [$latitude, $longitude] = array_map(static fn (?string $text): ?float => $text !== null && is_numeric($text) ? (float) $text : null, $texts);
        if ($latitude === null || $longitude === null || abs($latitude) > 90 || abs($longitude) > 180) {
            $this->apart($country, 'bad_point', $row['line'], $row['name']);

            return null;
        }

        return [$latitude, $longitude];
    }

    /**
     * @param array<string, mixed> $row
     * @return list<array<int, mixed>>
     */
    private function names(array $row): array
    {
        $names = [];
        foreach ([ColumnsOfAFile::ARABIC => 'ar', ColumnsOfAFile::ENGLISH => 'en'] as $meaning => $language) {
            if (isset($row[$meaning]) && mb_strlen($row[$meaning]) <= PlaceRow::MAX_NAME && PlaceText::key($row[$meaning]) !== '') {
                $names[] = [$language, $row[$meaning], 'translation', 1];
            }
        }
        foreach ($this->split($row[ColumnsOfAFile::OTHERS] ?? '') as $name) {
            if (mb_strlen($name) <= PlaceRow::MAX_NAME && PlaceText::key($name) !== '') {
                $names[] = ['', $name, 'variant'];
            }
        }

        return $names;
    }

    /** @return list<string> */
    private function split(string $text): array
    {
        return array_slice(array_values(array_unique(array_filter(array_map(trim(...), preg_split('/[|;,،]/u', $text) ?: [])))), 0, 50);
    }

    private function apart(string $country, string $problem, int $line, ?string $detail): void
    {
        $this->counts[$country][$problem] = ($this->counts[$country][$problem] ?? 0) + 1;
        if ($this->counts[$country][$problem] <= self::SAMPLES) {
            $this->samples[$country][] = [$problem, (string) $line, $detail === null ? null : mb_substr($detail, 0, 200)];
        }
    }

    /** @return iterable<array<string, mixed>> */
    private function lines(string $path): iterable
    {
        $handle = fopen($path, 'rb');
        while (($line = fgets($handle)) !== false) {
            yield json_decode($line, true);
        }
        fclose($handle);
    }
}
