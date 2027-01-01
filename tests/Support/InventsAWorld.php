<?php

namespace Tests\Support;

use App\Enums\Geography\PlaceLevel;
use App\Services\Geography\Directory\DirectorySchema;
use App\Services\Geography\Directory\PlaceNumbers;
use App\Services\Geography\Directory\PlaceWriter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A small world that does not exist, in the real tables and through the real writer. Two countries whose codes ISO leaves to whoever wants them:
 *
 *   XA  two governorates, a centre under one of them; "New Harbour" in both governorates, a village that hangs under its governorate alone, a city of two districts,
 *       a ruin, a place that was merged and one that is held
 *   XB  no divisions at all, a city named like one of XA
 *
 * `$this->places` gives the number of a place by the short name it has here.
 */
trait InventsAWorld
{
    /** @var array<string, int> */
    protected array $places = [];

    protected function inventAWorld(): void
    {
        $this->raiseTheDirectory();

        $this->country('XA', 'Xanadia', 'زنادية', 'ar-XA,en');
        $this->place('XA', 'north', 'XA', PlaceLevel::First, 'North Governorate', 'محافظة الشمال');
        $this->place('XA', 'south', 'XA', PlaceLevel::First, 'South Governorate', 'محافظة الجنوب');
        $this->place('XA', 'centre', 'north', PlaceLevel::Second, 'Upper Centre', 'المركز الأعلى');
        $this->place('XA', 'capital', 'north', PlaceLevel::Locality, 'Al Madar', 'المدار', weight: 200, others: ['Madar City']);
        $this->place('XA', 'harbour-north', 'centre', PlaceLevel::Locality, 'New Harbour', 'الميناء الجديد', weight: 90);
        $this->place('XA', 'harbour-south', 'south', PlaceLevel::Locality, 'New Harbour', 'الميناء الجديد', weight: 60);
        $this->place('XA', 'old-harbour', 'south', PlaceLevel::Locality, 'Old Harbour', 'الميناء القديم', weight: 40);
        $this->place('XA', 'village', 'south', PlaceLevel::Locality, 'Umm Ramla', 'أم رملة', weight: 5);
        $this->place('XA', 'district-one', 'capital', PlaceLevel::District, 'First District', 'الحي الأول', weight: 10);
        $this->place('XA', 'district-two', 'capital', PlaceLevel::District, 'Garden District', 'حي الحديقة', weight: 8);
        $this->place('XA', 'ruin', 'south', PlaceLevel::Locality, 'Harbour of the Ancients', 'ميناء القدماء', status: 'historic');
        $this->place('XA', 'merged', 'south', PlaceLevel::Locality, 'Um Ramla', 'ام رمله', status: 'merged', mergedInto: 'village');
        $this->place('XA', 'held', 'north', PlaceLevel::Locality, 'Doubtful', 'مشكوك فيه', status: 'held');

        $this->country('XB', 'Xebec', 'زيبك', 'en');
        $this->place('XB', 'other-madar', 'XB', PlaceLevel::Locality, 'Al Madar', 'المدار', weight: 250);
        $this->place('XB', 'zeros', 'XB', PlaceLevel::Locality, 'Zeros', 'أصفار');
    }

    /** As many towns as a test needs, one after the other: "Town 0001" and so on. */
    protected function manyTowns(string $country, string $under, int $howMany): void
    {
        for ($number = 1; $number <= $howMany; $number++) {
            $this->place($country, "town-{$number}", $under, PlaceLevel::Locality, sprintf('Town %04d', $number), sprintf('بلدة %04d', $number));
        }
    }

    protected function raiseTheDirectory(): void
    {
        foreach (glob(database_path('migrations/2027_09_01_*.php')) as $migration) {
            (require $migration)->up();
        }
        DirectorySchema::forget();
    }

    protected function country(string $code, string $name, string $arabic, string $languages = ''): int
    {
        $release = DB::table('geo_releases')->where('version', 'invented-1')->value('id')
            ?? DB::table('geo_releases')->insertGetId(['version' => 'invented-1', 'source_code' => 'invented', 'state' => 'published', 'created_at' => now(), 'updated_at' => now()]);
        $id = $this->place($code, $code, null, PlaceLevel::Country, $name, $arabic);
        DB::table('geo_countries')->insert(['code' => $code, 'place_id' => $id, 'languages' => $languages, 'release_id' => $release, 'released_at' => now(), 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    /** @param list<string> $others names without a language */
    protected function place(
        string $country,
        string $called,
        ?string $under,
        PlaceLevel $level,
        string $name,
        string $arabic,
        int $weight = 0,
        string $status = 'active',
        array $others = [],
        ?string $mergedInto = null,
    ): int {
        $id = app(PlaceNumbers::class)->take(PlaceNumbers::PLACES);
        $parentId = $under === null ? null : $this->places[$under];
        $path = $parentId === null ? '/' : DB::table('geo_places')->where('id', $parentId)->value('path') . $parentId . '/';
        DB::table('geo_places')->insert([
            'id' => $id, 'country_code' => $country, 'parent_id' => $parentId, 'path' => $path, 'level' => $level->value, 'name' => $name, 'weight' => $weight, 'status' => $status,
            'is_selectable' => $level->isLivedIn(), 'merged_into_id' => $mergedInto === null ? null : $this->places[$mergedInto],
            'merged_from' => $mergedInto === null ? null : '2026-01-01', 'created_at' => now(), 'updated_at' => now(),
        ]);
        if ($parentId !== null) {
            DB::table('geo_places')->where('id', $parentId)->update(['has_children' => true]);
        }
        $rows = [
            ['place_id' => $id, 'language' => 'en', 'name' => $name, 'kind' => 'translation'],
            ['place_id' => $id, 'language' => 'ar', 'name' => $arabic, 'kind' => 'original'],
        ];
        foreach ($others as $other) {
            $rows[] = ['place_id' => $id, 'language' => '', 'name' => $other, 'kind' => 'common'];
        }
        app(PlaceWriter::class)->insert('geo_place_names', $rows);
        app(PlaceWriter::class)->rebuildKeys($id);

        return $this->places[$called] = $id;
    }
}
