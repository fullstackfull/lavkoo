<?php

namespace Tests\Support;

use App\Services\Geography\Package\PackageWriter;
use App\Services\Geography\Releases\DirectoryReleases;
use App\Services\Geography\Releases\PackageShelf;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/** Packs invented places the way the builder does, in a folder of the test's own. */
trait WritesPackagesOfPlaces
{
    private string $folder = '';

    protected function folder(): string
    {
        if ($this->folder === '') {
            $this->folder = sys_get_temp_dir() . '/places-' . bin2hex(random_bytes(6));
            mkdir($this->folder, 0750, true);
            config(['geography.directory' => "{$this->folder}/shop"]);
            $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($this->folder));
        }

        return $this->folder;
    }

    /**
     * @param array<string, list<array<string, mixed>>> $countries rows as a package has them
     * @param array<string, list<array<string, mixed>>> $postcodes
     */
    protected function package(string $version, array $countries, array $postcodes = [], string $source = 'invented', string $covers = 'whole'): string
    {
        $folder = $this->folder();
        $about = [];
        foreach ($countries as $code => $rows) {
            $files = ['places' => $this->write("{$folder}/{$version}.{$code}.places", $rows)];
            if (isset($postcodes[$code])) {
                $files['postcodes'] = $this->write("{$folder}/{$version}.{$code}.postcodes", $postcodes[$code]);
            }
            $about[$code] = ['name' => $code, 'languages' => 'ar,en', 'files' => $files];
        }
        $path = "{$folder}/{$version}.zip";
        app(PackageWriter::class)->write(
            path: $path, version: $version, sourceCode: $source, countries: $about,
            sources: [$source => ['name' => $source, 'url' => null, 'licence' => 'none', 'licence_url' => null, 'attribution' => null, 'may_be_passed_on' => false]], takenOn: '2026-12-31', covers: $covers,
        );

        return $path;
    }

    /** @return array<string, string> */
    protected function install(string $path, bool $isApproved = false): array
    {
        return app(DirectoryReleases::class)->install(releaseId: app(PackageShelf::class)->enter($path), isApproved: $isApproved);
    }

    protected function numberOf(string $ref, string $source = 'invented'): ?int
    {
        $id = DB::table('geo_place_refs as r')->join('geo_sources as s', 's.id', '=', 'r.source_id')->where('s.code', $source)->where('r.ref', $ref)->value('r.place_id');

        return $id === null ? null : (int) $id;
    }

    /** @return array<int, string> */
    protected function statuses(string $country): array
    {
        return DB::table('geo_places')->where('country_code', $country)->orderBy('id')->pluck('status', 'id')->all();
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return array{path: string, rows: int, sha256: string}
     */
    private function write(string $path, array $rows): array
    {
        $text = implode('', array_map(static fn (array $row): string => json_encode($row, JSON_UNESCAPED_UNICODE) . "\n", $rows));
        file_put_contents($path, $text);

        return ['path' => $path, 'rows' => count($rows), 'sha256' => hash('sha256', $text)];
    }
}
