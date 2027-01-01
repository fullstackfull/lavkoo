<?php

namespace App\Services\Geography\Sources;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use ZipArchive;

/** Fetches the published files of GeoNames once and keeps them. A cut download goes on where it stopped, where the server still has the same file. */
class GeoNamesFiles
{
    /** @return array<string, array{bytes: int, sha256: string, modified: string|null}> by name, for the record of the release */
    public function fetch(string $directory, ?string $country = null): array
    {
        if (!is_dir($directory) && !mkdir($directory, 0750, true) && !is_dir($directory)) {
            throw new RuntimeException('The folder for the files of the source cannot be made.');
        }

        $known = [];
        foreach ($this->wanted($country) as $name => $address) {
            try {
                $known[$name] = $this->one(address: $address, path: "{$directory}/{$name}");
            } catch (NotPublishedException $missing) {
                if ($country === null || $name !== 'postal.zip') {
                    throw $missing;
                }
            }
        }

        return $known;
    }

    /** @return array<string, string> name => address */
    public function wanted(?string $country = null): array
    {
        $files = config('geography.geonames.files');
        if ($country !== null) {
            foreach (config('geography.geonames.files_of_one_country') as $name => $address) {
                $files[$name] = sprintf($address, strtoupper($country));
            }
        }

        return $files;
    }

    /** @return array{bytes: int, sha256: string, modified: string|null} */
    private function one(string $address, string $path): array
    {
        $note = $path . '.json';
        if (is_file($path) && is_file($note)) {
            return json_decode((string) file_get_contents($note), true);
        }

        $tries = (int) config('geography.download.tries');
        for ($try = 1; ; $try++) {
            try {
                $modified = $this->pull(address: $address, partial: $path . '.part');
                break;
            } catch (ConnectionException|CutDownloadException $exception) {
                if ($try >= $tries) {
                    throw new RuntimeException('The download of ' . basename($path) . ' was cut ' . $tries . ' times. What arrived is kept; the next run goes on from there.', previous: $exception);
                }
                sleep(2 ** $try);
            }
        }

        if (str_ends_with($path, '.zip') && (new ZipArchive())->open($path . '.part', ZipArchive::RDONLY | ZipArchive::CHECKCONS) !== true) {
            unlink($path . '.part');
            throw new RuntimeException(basename($path) . ' arrived and is not a sound archive. Run it again.');
        }
        rename($path . '.part', $path);
        $known = ['bytes' => filesize($path), 'sha256' => hash_file('sha256', $path), 'modified' => $modified];
        file_put_contents($note, json_encode($known));

        return $known;
    }

    /** @return string|null when the server says the file was last changed */
    private function pull(string $address, string $partial): ?string
    {
        $mark = $partial . '.mark';
        $there = is_file($partial) && is_file($mark) ? (int) filesize($partial) : 0;
        $headers = ['User-Agent' => config('geography.download.client')];
        if ($there > 0) {
            $headers += ['Range' => "bytes={$there}-", 'If-Range' => trim((string) file_get_contents($mark))];
        }

        $response = Http::withHeaders($headers)->withOptions(['stream' => true])->timeout((int) config('geography.download.seconds'))->connectTimeout(20)->get($address);
        if ($response->status() === 404) {
            throw new NotPublishedException(basename($address) . ' is not published by the source.');
        }
        if (!in_array($response->status(), [200, 206], true)) {
            throw new RuntimeException('The source answered ' . $response->status() . ' for ' . basename($address) . '.');
        }
        $there = $response->status() === 206 ? $there : 0;
        $expected = $response->header('Content-Length') === '' ? null : $there + (int) $response->header('Content-Length');
        if ($expected !== null && $expected > (int) config('geography.download.max_bytes')) {
            throw new RuntimeException(basename($address) . ' is larger than any file this source gives.');
        }
        file_put_contents($mark, $response->header('ETag') ?: $response->header('Last-Modified'));

        $file = fopen($partial, $there > 0 ? 'ab' : 'wb');
        $body = $response->toPsrResponse()->getBody();
        try {
            while (!$body->eof()) {
                $there += fwrite($file, $body->read(1 << 20));
                if ($there > (int) config('geography.download.max_bytes')) {
                    throw new RuntimeException(basename($address) . ' does not end.');
                }
            }
        } finally {
            fclose($file);
        }
        if ($expected !== null && $there !== $expected) {
            throw new CutDownloadException(basename($address));
        }
        unlink($mark);

        return $response->header('Last-Modified') ?: null;
    }
}
