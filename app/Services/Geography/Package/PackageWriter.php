<?php

namespace App\Services\Geography\Package;

use RuntimeException;
use ZipArchive;

/**
 * Puts the files of the countries into one package: a zip with `manifest.json`, `SOURCES.txt` and for each country `countries/XX.places.ndjson` and
 * `countries/XX.postcodes.ndjson`. The manifest has the fingerprint and the number of lines of each, and the fingerprint of the package is made of those, so the
 * same content has the same one whenever it was packed.
 */
final class PackageWriter
{
    public const FORMAT = 1;

    /**
     * @param array<string, array<string, mixed>> $countries by code: what is known of the country, with `files` as [what => ['path', 'rows', 'sha256']]
     * @param array<string, array<string, mixed>> $sources
     * @param string $covers `whole` where what is not in it is no longer there, `part` where it only adds
     * @return array<string, mixed> the manifest
     */
    public function write(string $path, string $version, string $sourceCode, array $countries, array $sources, string $takenOn, string $covers = 'whole'): array
    {
        ksort($countries);
        $manifest = [
            'format' => self::FORMAT, 'version' => $version, 'source' => $sourceCode, 'taken_on' => $takenOn, 'covers' => $covers, 'sources' => $sources, 'fingerprint' => '', 'countries' => [],
        ];
        $zip = new ZipArchive();
        $partial = $path . '.part';
        if ($zip->open($partial, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException("The package {$path} cannot be written.");
        }
        foreach ($countries as $code => $country) {
            foreach ($country['files'] as $what => $file) {
                $zip->addFile($file['path'], "countries/{$code}.{$what}.ndjson");
                unset($country['files'][$what]['path']);
            }
            $manifest['countries'][$code] = $country;
        }
        $manifest['fingerprint'] = self::fingerprint($manifest);
        $zip->addFromString('SOURCES.txt', $this->sourcesText($sources));
        $zip->addFromString('manifest.json', json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
        if (!$zip->close() || !rename($partial, $path)) {
            throw new RuntimeException("The package {$path} cannot be written.");
        }
        file_put_contents($path . '.sha256', hash_file('sha256', $path) . '  ' . basename($path) . "\n");

        return $manifest;
    }

    /** @param array<string, mixed> $manifest */
    public static function fingerprint(array $manifest): string
    {
        $countries = $manifest['countries'];
        ksort($countries);
        $parts = [];
        foreach ($countries as $code => $country) {
            foreach ($country['files'] as $what => $file) {
                $parts[] = "{$code}.{$what}:{$file['rows']}:{$file['sha256']}";
            }
        }

        return hash('sha256', implode("\n", $parts));
    }

    /** @param array<string, array<string, mixed>> $sources */
    private function sourcesText(array $sources): string
    {
        $text = "What this package is made of\n";
        foreach ($sources as $source) {
            $text .= "\n{$source['name']}\n  {$source['url']}\n  {$source['licence']}: {$source['licence_url']}\n  {$source['attribution']}\n";
            $text .= ($source['terms_note'] ?? null) === null ? '' : "  {$source['terms_note']}\n";
        }

        return $text;
    }
}
