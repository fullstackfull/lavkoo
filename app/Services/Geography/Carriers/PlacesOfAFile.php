<?php

namespace App\Services\Geography\Carriers;

use App\Enums\Geography\PlaceLevel;
use App\Services\Geography\Contracts\ListsPlacesOfACarrier;
use App\Services\Geography\Data\CarrierScope;
use App\Services\Geography\Matching\PlacesToLink;
use App\Services\Geography\Uploads\ColumnsOfAFile;
use App\Services\Geography\Uploads\RowsOfAFile;
use App\Services\Geography\Uploads\ShelfOfUploads;
use App\Services\Geography\Uploads\UploadRefusedException;
use App\Services\Geography\Uploads\WordsForALevel;
use Illuminate\Support\Facades\File;

/**
 * The list of a carrier that sends it as a file, read like the list of any other. The file is sorted by level once, and each page goes on from the byte the last
 * one reached. That it is whole is never concluded from the file: a person says so, or the number of cities the carrier declared is reached.
 */
final readonly class PlacesOfAFile implements ListsPlacesOfACarrier
{
    /** What a column of such a file may mean; the rest of the directory's columns say nothing a parcel needs. */
    public const COLUMNS = [
        ColumnsOfAFile::NUMBER, ColumnsOfAFile::NAME, ColumnsOfAFile::ARABIC, ColumnsOfAFile::ENGLISH, ColumnsOfAFile::PARENT_NUMBER, ColumnsOfAFile::REGION,
        ColumnsOfAFile::LEVEL, ColumnsOfAFile::COUNTRY,
    ];

    /** Sent with a parcel under the carrier's own heads. */
    private const SENT = [ColumnsOfAFile::NUMBER, ColumnsOfAFile::NAME, ColumnsOfAFile::ARABIC, ColumnsOfAFile::ENGLISH, ColumnsOfAFile::PARENT_NUMBER, ColumnsOfAFile::REGION];

    private const PAGE = 1000;

    /** @param array{mark: string, called: string, map: array<string, string>, level: string, is_whole: bool, cities: int|null} $file */
    public function __construct(private string $carrier, private array $file, private ShelfOfUploads $shelf, private RowsOfAFile $rows)
    {
    }

    /** The levels a file may be said to hold where it does not say it itself. @return list<string> */
    public static function levelsOffered(): array
    {
        return [PlacesToLink::CITY, PlacesToLink::REGION];
    }

    public function carrier(): string
    {
        return $this->carrier;
    }

    public function levels(CarrierScope $scope): array
    {
        return array_keys($this->sorted($scope->country));
    }

    public function page(CarrierScope $scope, string $level, ?string $after = null): array
    {
        $handle = fopen($this->sorted($scope->country)[$level], 'rb');
        try {
            fseek($handle, (int) $after);
            $rows = [];
            while (count($rows) < self::PAGE && ($line = fgets($handle)) !== false) {
                $rows[] = json_decode($line, true);
            }
            $reached = ftell($handle);
            $isMore = fgetc($handle) !== false;
        } finally {
            fclose($handle);
        }

        return [
            'rows' => $rows,
            'next' => $isMore ? (string) $reached : null,
            'total' => $level === PlacesToLink::CITY ? $this->file['cities'] : null,
            'proves_the_end' => !$isMore && $this->file['is_whole'],
        ];
    }

    /** @return array<string, string> the file of each level, from the top down */
    private function sorted(string $country): array
    {
        $file = $this->shelf->open($this->file['mark']);
        $folder = dirname($file['path']) . '/carrier-' . hash('xxh3', (string) json_encode([$country, $this->file['map'], $this->file['level']]));
        if (!is_dir($folder)) {
            $this->sort(file: $file, country: $country, folder: $folder);
        }

        $levels = [];
        foreach (array_unique(array_map(self::levelOf(...), PlaceLevel::cases())) as $level) {
            if (is_file("{$folder}/{$level}")) {
                $levels[$level] = "{$folder}/{$level}";
            }
        }

        return $levels;
    }

    /**
     * It takes its name only when all of it is written, so that one cut in the middle is begun again.
     *
     * @param array{path: string, format: string, called: string} $file
     */
    private function sort(array $file, string $country, string $folder): void
    {
        $unfinished = $folder . '.' . getmypid();
        File::deleteDirectory($unfinished);
        File::ensureDirectoryExists($unfinished, 0750);
        $open = [];
        foreach ($this->rows->read($file) as $texts) {
            $said = [];
            foreach ($this->file['map'] as $meaning => $head) {
                if (isset($texts[$head])) {
                    $said[$meaning] = $texts[$head];
                }
            }
            if (!$this->isOf(country: $country, written: $said[ColumnsOfAFile::COUNTRY] ?? $country)) {
                continue;
            }
            $level = $this->levelSaid($said[ColumnsOfAFile::LEVEL] ?? $this->file['level']);
            $open[$level] ??= fopen("{$unfinished}/{$level}", 'wb');
            fwrite($open[$level], json_encode($this->row(said: $said, level: $level, called: $file['called']), JSON_UNESCAPED_UNICODE) . "\n");
        }
        array_map(fclose(...), $open);
        if ($open === []) {
            throw new UploadRefusedException('list_file_has_no_place_of_this_country');
        }
        rename($unfinished, $folder);
    }

    /**
     * @param array<string, string> $said
     * @return array<string, mixed>
     */
    private function row(array $said, string $level, string $called): array
    {
        $fields = [];
        foreach (array_intersect_key($this->file['map'], array_flip(self::SENT)) as $meaning => $head) {
            if (isset($said[$meaning])) {
                $fields[$head] = $said[$meaning];
            }
        }
        $region = $level === PlacesToLink::REGION ? null : $said[ColumnsOfAFile::REGION] ?? null;

        return [
            'id' => $said[ColumnsOfAFile::NUMBER] ?? null,
            'name' => $said[ColumnsOfAFile::NAME] ?? null,
            'names' => array_filter(['ar' => $said[ColumnsOfAFile::ARABIC] ?? null, 'en' => $said[ColumnsOfAFile::ENGLISH] ?? null]),
            'parent' => $said[ColumnsOfAFile::PARENT_NUMBER] ?? $region,
            'parent_names' => $region === null ? [] : [preg_match('/\p{Arabic}/u', $region) === 1 ? 'ar' : 'en' => $region],
            'fields' => $fields,
            'release' => $called,
        ];
    }

    private function isOf(string $country, string $written): bool
    {
        if (preg_match('/^[A-Za-z]{2}$/', $written) !== 1) {
            throw new UploadRefusedException('list_file_names_a_country_by_no_code');
        }

        return strtoupper($written) === $country;
    }

    private function levelSaid(string $word): string
    {
        $level = in_array($word, self::levelsOffered(), true) ? $word : null;
        $known = WordsForALevel::level($word);

        return $level ?? ($known === null ? throw new UploadRefusedException('list_file_names_an_unknown_level') : self::levelOf($known));
    }

    /** The two levels our addresses have; any other keeps its code and is linked to nothing. */
    private static function levelOf(PlaceLevel $level): string
    {
        return match ($level) {
            PlaceLevel::First => PlacesToLink::REGION,
            PlaceLevel::Locality => PlacesToLink::CITY,
            default => $level->value,
        };
    }
}
