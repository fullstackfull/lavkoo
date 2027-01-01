<?php

namespace App\Services\Geography\Releases;

use App\Services\Geography\Package\Package;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

/** Keeps the packages a country was published from, outside every public folder, as long as a country stands on one or could go back to it. */
final class PackageShelf
{
    /** Enters a package as a release. The same package entered twice is the same release, so what was cut goes on. */
    public function enter(string $path, string $kind = 'package', ?int $by = null): int
    {
        $package = Package::open($path);
        $version = $package->manifest['version'];
        $fingerprint = $package->manifest['fingerprint'];
        $standing = DB::table('geo_releases')->where('version', $version)->first(['id', 'fingerprint']);
        if ($standing !== null && $standing->fingerprint !== $fingerprint) {
            throw new InvalidArgumentException("Version {$version} was entered before with another content.");
        }

        $this->keep($path, $version);
        if ($standing !== null) {
            return (int) $standing->id;
        }

        return DB::transaction(static function () use ($package, $version, $fingerprint, $kind, $by): int {
            $manifest = $package->manifest;
            $releaseId = (int) DB::table('geo_releases')->insertGetId([
                'version' => $version, 'kind' => $kind, 'source_code' => $manifest['source'], 'file' => "{$version}.zip", 'fingerprint' => $fingerprint,
                'manifest' => json_encode(array_diff_key($manifest, ['countries' => true]), JSON_UNESCAPED_UNICODE), 'state' => 'open', 'started_by' => $by, 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('geo_release_countries')->insert(array_map(static fn (string $country): array => [
                'release_id' => $releaseId, 'country_code' => $country, 'state' => CountryState::Waiting->value, 'fingerprint' => $package->fingerprintOf($country), 'created_at' => now(), 'updated_at' => now(),
            ], $package->countries()));

            return $releaseId;
        });
    }

    public function open(int $releaseId): Package
    {
        $release = DB::table('geo_releases')->where('id', $releaseId)->first(['version', 'fingerprint', 'file']);
        $path = $release === null || $release->file === null ? null : $this->path($release->file);
        if ($path === null || !is_file($path)) {
            throw new InvalidArgumentException('The package of this release is no longer on this server. Enter the same file again.');
        }
        $package = Package::open($path);
        if ($package->manifest['fingerprint'] !== $release->fingerprint) {
            throw new InvalidArgumentException('The package on this server is not the one this release was entered with.');
        }

        return $package;
    }

    public function has(?string $file): bool
    {
        return $file !== null && is_file($this->path($file));
    }

    /** Puts away the packages no country stands on or could go back to. @return list<string> */
    public function clear(): array
    {
        $standing = DB::table('geo_release_countries')->where('state', CountryState::Published->value)->get(['release_id', 'previous_id']);
        $needed = $standing->pluck('release_id')->merge($standing->pluck('previous_id'))->filter()->unique();
        $gone = [];
        foreach (DB::table('geo_releases')->where('state', 'finished')->whereNotNull('file')->whereNotIn('id', $needed->all())->get(['id', 'file']) as $release) {
            if ($this->has($release->file)) {
                unlink($this->path($release->file));
                $gone[] = $release->file;
            }
            DB::table('geo_releases')->where('id', $release->id)->update(['file' => null]);
        }

        return $gone;
    }

    private function keep(string $path, string $version): void
    {
        $kept = $this->path("{$version}.zip");
        if (is_file($kept) && realpath($kept) === realpath($path)) {
            return;
        }
        $directory = dirname($kept);
        if (!is_dir($directory) && !@mkdir($directory, 0750, true) && !is_dir($directory)) {
            throw new RuntimeException('The folder of the packages cannot be made.');
        }
        if (is_file($kept) && filesize($kept) === filesize($path) && hash_file('sha256', $kept) === hash_file('sha256', $path)) {
            return;
        }
        $part = "{$kept}.part";
        if (!copy($path, $part) || !rename($part, $kept)) {
            throw new RuntimeException('The package could not be kept on this server.');
        }
        DB::table('geo_releases')->where('version', $version)->update(['file' => "{$version}.zip"]);
    }

    private function path(string $file): string
    {
        return config('geography.directory') . '/packages/' . basename($file);
    }
}
