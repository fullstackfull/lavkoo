<?php

namespace App\Services\Seo;

use Carbon\Carbon;
use Illuminate\Support\Facades\File;

/**
 * The map search engines read, kept where a release does not reach.
 *
 * The files at the root of the shop come with the program, empty, and every release lays them over the written ones. The same map is therefore kept with
 * the uploads of the shop: the web server hands an empty file on to the application (`.htaccess`), which answers with the newest copy that holds something. Beside it stands when it was last written, by
 * whom, and whether that worked.
 */
final class PublishedSitemap
{
    public const FILE = 'sitemap.xml';

    public const BY_HAND = 'by_hand';

    public const OF_THE_DAY = 'of_the_day';

    public const UPLOADED = 'uploaded';

    private const DIRECTORY = 'app/published-sitemap';

    private const LAST_TIME = 'last-time.json';

    private const DIRECTORY_MODE = 0755;

    private const FILE_MODE = 0644;

    public function keep(string $name, string $xml): void
    {
        $this->put(name: $name, content: $xml);
    }

    /** The file a search engine is given for one name, or null when no copy of it holds anything. */
    public function newest(string $name): ?string
    {
        clearstatcache();

        return collect([$this->pathOf($name), public_path($name), base_path($name)])
            ->filter(static fn (string $path): bool => is_file($path) && filesize($path) > 0)
            ->sortByDesc(static fn (string $path): int => (int) filemtime($path))
            ->first();
    }

    /** @param string $address the root of the shop the addresses in the map were made with, which a run without a request has no other way to know */
    public function rememberWritten(string $by, string $address): void
    {
        $now = Carbon::now()->toAtomString();
        $this->remember(['by' => $by, 'address' => $address, 'written_at' => $now, 'tried_at' => $now, 'is_written' => true]);
    }

    /** The map before stays, and so does what is known of it. */
    public function rememberFailed(): void
    {
        $this->remember(['tried_at' => Carbon::now()->toAtomString(), 'is_written' => false] + $this->lastTime());
    }

    /** @return array{by?: string, address?: string, written_at?: string, tried_at?: string, is_written?: bool} empty for a map nobody has written since this is kept */
    public function lastTime(): array
    {
        $path = $this->pathOf(self::LAST_TIME);
        $known = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;

        return is_array($known) ? $known : [];
    }

    /** @param array<string, string|bool> $known */
    private function remember(array $known): void
    {
        $this->put(name: self::LAST_TIME, content: (string) json_encode($known));
    }

    private function put(string $name, string $content): void
    {
        File::ensureDirectoryExists(storage_path(self::DIRECTORY), self::DIRECTORY_MODE);
        File::put($this->pathOf($name), $content);
        @chmod($this->pathOf($name), self::FILE_MODE);
    }

    private function pathOf(string $name): string
    {
        return storage_path(self::DIRECTORY . '/' . $name);
    }
}
