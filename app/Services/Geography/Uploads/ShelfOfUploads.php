<?php

namespace App\Services\Geography\Uploads;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use ZipArchive;

/**
 * Takes a file of places into a folder no browser reaches, under a name of ours, and unpacks it there. Nothing in it is run or looked up: a formula of a sheet
 * counts as the value the sheet was saved with. How large it may be, packed and unpacked, is measured while it is read and not believed from its own words.
 */
final class ShelfOfUploads
{
    private const FORMATS = ['csv', 'tsv', 'txt', 'json', 'ndjson', 'xlsx'];

    /** @return string the mark the file is asked for again by */
    public function keep(string $path, string $called, int $by): string
    {
        if (!is_file($path) || filesize($path) === 0) {
            throw new UploadRefusedException('the_file_is_empty');
        }
        if (filesize($path) > (int) config('geography.upload.max_bytes')) {
            throw new UploadRefusedException('the_file_is_too_large');
        }

        $mark = Str::lower(Str::random(32));
        $folder = $this->folder($mark);
        File::ensureDirectoryExists($folder, 0750);
        try {
            $extension = strtolower(pathinfo($called, PATHINFO_EXTENSION));
            $format = match ($extension) {
                'zip' => $this->unzip($path, $folder),
                'gz' => $this->ungzip($path, $called, $folder),
                default => $this->lay($path, $extension, $folder),
            };
            if ($format === 'xlsx') {
                $this->measureSheet("{$folder}/table.xlsx");
            }
        } catch (UploadRefusedException $refusal) {
            File::deleteDirectory($folder);

            throw $refusal;
        }
        file_put_contents("{$folder}/about.json", json_encode([
            'called' => mb_substr(preg_replace('/[\p{C}\/\\\\]+/u', ' ', $called) ?? '', 0, 120), 'format' => $format, 'sha256' => hash_file('sha256', $path), 'bytes' => filesize($path), 'by' => $by, 'at' => now()->toIso8601String(),
        ], JSON_UNESCAPED_UNICODE));
        $this->clearOld();

        return $mark;
    }

    /** @return array{path: string, called: string, format: string, sha256: string, bytes: int, by: int, at: string} */
    public function open(string $mark): array
    {
        $about = preg_match('/^[a-z0-9]{32}$/', $mark) === 1 && is_file($this->folder($mark) . '/about.json') ? json_decode((string) file_get_contents($this->folder($mark) . '/about.json'), true) : null;
        if (!is_array($about)) {
            throw new UploadRefusedException('this_file_is_no_longer_here_upload_it_again');
        }

        return $about + ['path' => $this->folder($mark) . '/table.' . $about['format']];
    }

    public function forget(string $mark): void
    {
        $this->open($mark);
        File::deleteDirectory($this->folder($mark));
    }

    /** What this server lets through a browser, which may be less than the shop would take. */
    public static function largest(): int
    {
        $sizes = array_filter([self::bytes((string) ini_get('upload_max_filesize')), self::bytes((string) ini_get('post_max_size')), (int) config('geography.upload.max_bytes')]);

        return min($sizes);
    }

    private function lay(string $path, string $extension, string $folder): string
    {
        $format = $this->format($extension);
        if (!copy($path, "{$folder}/table.{$format}")) {
            throw new UploadRefusedException('the_file_could_not_be_kept');
        }

        return $format;
    }

    private function unzip(string $path, string $folder): string
    {
        $zip = $this->archive($path);
        $found = [];
        for ($index = 0; $index < $zip->numFiles; $index++) {
            $name = (string) $zip->getNameIndex($index);
            if (!str_ends_with($name, '/') && !str_starts_with($name, '__MACOSX/') && in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), self::FORMATS, true)) {
                $found[] = [$index, $this->format(pathinfo($name, PATHINFO_EXTENSION))];
            }
        }
        if (count($found) !== 1) {
            $zip->close();

            throw new UploadRefusedException('the_archive_holds_exactly_one_table');
        }
        [$index, $format] = $found[0];
        $this->pour($zip->getStreamIndex($index), "{$folder}/table.{$format}");
        $zip->close();

        return $format;
    }

    private function ungzip(string $path, string $called, string $folder): string
    {
        $format = $this->format(pathinfo(pathinfo($called, PATHINFO_FILENAME), PATHINFO_EXTENSION));
        $this->pour(gzopen($path, 'rb'), "{$folder}/table.{$format}");

        return $format;
    }

    /** @param resource|false $from */
    private function pour(mixed $from, string $to): void
    {
        if ($from === false) {
            throw new UploadRefusedException('the_archive_cannot_be_read');
        }
        $into = fopen($to, 'wb');
        $written = 0;
        while (!feof($from) && ($piece = fread($from, 1 << 18)) !== false) {
            $written += strlen($piece);
            if ($written > (int) config('geography.upload.max_unpacked_bytes')) {
                throw new UploadRefusedException('the_file_is_too_large_when_it_is_unpacked');
            }
            fwrite($into, $piece);
            if ($piece === '') {
                break;
            }
        }
        fclose($into);
        fclose($from);
        if ($written === 0) {
            throw new UploadRefusedException('the_file_is_empty');
        }
    }

    /** A sheet is an archive too: its parts are unpacked once to nowhere, before any reader of sheets is given it. */
    private function measureSheet(string $path): void
    {
        $zip = $this->archive($path);
        $unpacked = 0;
        for ($index = 0; $index < $zip->numFiles; $index++) {
            $part = $zip->getStreamIndex($index);
            while ($part !== false && !feof($part) && ($piece = fread($part, 1 << 18)) !== false && $piece !== '') {
                $unpacked += strlen($piece);
                if ($unpacked > (int) config('geography.upload.max_unpacked_bytes')) {
                    throw new UploadRefusedException('the_file_is_too_large_when_it_is_unpacked');
                }
            }
        }
        $zip->close();
    }

    private function archive(string $path): ZipArchive
    {
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new UploadRefusedException('the_archive_cannot_be_read');
        }
        if ($zip->numFiles > (int) config('geography.upload.max_entries')) {
            throw new UploadRefusedException('the_archive_holds_too_many_files');
        }

        return $zip;
    }

    private function format(string $extension): string
    {
        $extension = strtolower($extension);
        if (!in_array($extension, self::FORMATS, true)) {
            throw new UploadRefusedException('this_kind_of_file_is_not_read');
        }

        return $extension === 'txt' ? 'tsv' : $extension;
    }

    private function folder(string $mark): string
    {
        return config('geography.directory') . "/uploads/{$mark}";
    }

    /** What lies here longer than a week was only looked at. */
    private function clearOld(): void
    {
        foreach (glob(config('geography.directory') . '/uploads/*', GLOB_ONLYDIR) ?: [] as $folder) {
            if (filemtime($folder) < time() - 7 * 86400) {
                File::deleteDirectory($folder);
            }
        }
    }

    private static function bytes(string $size): int
    {
        return (int) $size * match (strtoupper(substr(trim($size), -1))) {
            'G' => 1024 ** 3, 'M' => 1024 ** 2, 'K' => 1024, default => 1,
        };
    }
}
