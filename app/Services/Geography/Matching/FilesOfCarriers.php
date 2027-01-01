<?php

namespace App\Services\Geography\Matching;

use App\Models\CarrierPlaceScope;
use App\Services\AuditLogger;
use App\Services\Fulfillment\Exceptions\CityMappingRefusedException;
use App\Services\Geography\Carriers\PlacesOfAFile;
use App\Services\Geography\Directory\PlaceText;
use App\Services\Geography\Uploads\ColumnsOfAFile;
use App\Services\Geography\Uploads\RowsOfAFile;
use App\Services\Geography\Uploads\ShelfOfUploads;
use App\Services\Geography\Uploads\UploadRefusedException;

/** Takes the official file of a carrier that cannot be asked for its list, and hands it to the same reading every list goes through. */
final readonly class FilesOfCarriers
{
    /** What a list of cities calls its columns, beside the heads the directory knows. */
    private const HEADS_OF_A_CITY = [
        ColumnsOfAFile::NUMBER => ['City Code', 'City ID', 'City Number', 'رقم المدينة', 'رمز المدينة', 'كود المدينة'],
        ColumnsOfAFile::ARABIC => ['اسم المدينة', 'المدينة', 'City Arabic', 'City AR', 'City Name AR', 'City Name Arabic'],
        ColumnsOfAFile::ENGLISH => ['City', 'City Name', 'City English', 'City EN', 'City Name EN', 'City Name English'],
        ColumnsOfAFile::PARENT_NUMBER => ['Region ID', 'Region Code', 'State ID', 'State Code', 'رقم المنطقة', 'رمز المنطقة'],
        ColumnsOfAFile::REGION => ['Region Name', 'State Name', 'Province Name', 'اسم المنطقة'],
    ];

    public function __construct(
        private CarrierLists $carriers,
        private CarrierListReader $reader,
        private ShelfOfUploads $shelf,
        private RowsOfAFile $rows,
        private AuditLogger $audit,
    ) {
    }

    public function isReadFromAFile(CarrierPlaceScope $scope): bool
    {
        return $this->carriers->of($scope->carrier) === null;
    }

    /** @return array{file: array<string, mixed>, heads: list<string>, first: array<int, array<string, string>>, guess: array<string, string>} what the form for its columns shows */
    public function look(string $mark): array
    {
        $file = $this->shelf->open($mark);
        $heads = array_values($this->rows->heads($file));
        $first = [];
        foreach ($this->rows->read($file) as $line => $texts) {
            $first[$line] = $texts;
            if (count($first) >= (int) config('geography.upload.preview_rows')) {
                break;
            }
        }

        return ['file' => $file, 'heads' => $heads, 'first' => $first, 'guess' => self::guess($heads)];
    }

    /**
     * @param list<string> $heads
     * @return array<string, string> what it means => head; only where the form begins
     */
    private static function guess(array $heads): array
    {
        $guessed = array_intersect_key(ColumnsOfAFile::guess($heads), array_flip(PlacesOfAFile::COLUMNS));
        foreach ($heads as $head) {
            foreach (self::HEADS_OF_A_CITY as $meaning => $known) {
                if (!isset($guessed[$meaning]) && !in_array($head, $guessed, true) && in_array(PlaceText::key($head), array_map(PlaceText::key(...), $known), true)) {
                    $guessed[$meaning] = $head;
                }
            }
        }

        return $guessed;
    }

    /**
     * @param array<string, string> $map what a column means => its head
     * @param int|null $cities how many cities the carrier says it has
     */
    public function take(CarrierPlaceScope $scope, string $mark, array $map, string $level, bool $isWhole, ?int $cities, Decider $by): void
    {
        $file = $this->shelf->open($mark);
        $map = array_intersect_key(ColumnsOfAFile::checked($map, $this->rows->heads($file)), array_flip(PlacesOfAFile::COLUMNS));

        $isTaken = $this->reader->whileNobodyReads($scope, static fn (): bool => $scope->forceFill([
            'list_file' => ['mark' => $mark, 'called' => $file['called'], 'sha256' => $file['sha256'], 'map' => $map, 'level' => $level, 'is_whole' => $isWhole, 'cities' => $cities, 'by' => $by->id, 'at' => now()->toIso8601String()],
            'next_read_at' => now(),
            'failures' => 0,
        ])->save());
        if (!$isTaken) {
            throw new CityMappingRefusedException('places_the_list_is_being_read');
        }

        $this->audit->record(
            action: 'carrier_place_scope.file_given',
            subject: ['type' => 'carrier_place_scope', 'id' => $scope->id],
            after: ['carrier' => $scope->carrier, 'country' => $scope->country, 'file' => $file['called']],
            context: ['scope_id' => $scope->id, 'sha256' => $file['sha256'], 'columns' => $map, 'is_whole' => $isWhole, 'cities' => $cities],
            country: $scope->country,
        );
    }
}
