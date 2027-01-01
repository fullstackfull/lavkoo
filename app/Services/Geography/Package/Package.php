<?php

namespace App\Services\Geography\Package;

use Generator;
use InvalidArgumentException;
use ZipArchive;

/** Reads a package from a file of the server, line by line, and never trusts it: what its manifest promises is counted and measured while it is read. */
final class Package
{
    private const MAX_MANIFEST = 20 * 1024 ** 2;

    /** @param array<string, mixed> $manifest */
    private function __construct(public readonly string $path, public readonly array $manifest)
    {
    }

    public static function open(string $path): self
    {
        $zip = new ZipArchive();
        if (!is_file($path) || $zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new InvalidArgumentException('The file is not a package of places.');
        }
        $size = $zip->statName('manifest.json')['size'] ?? 0;
        $manifest = $size > 0 && $size <= self::MAX_MANIFEST ? json_decode((string) $zip->getFromName('manifest.json'), true) : null;
        $zip->close();

        if (!self::isSound($manifest)) {
            throw new InvalidArgumentException('The manifest of the package is missing, of another format, or does not fit what it lists.');
        }

        return new self(path: $path, manifest: $manifest);
    }

    /** @return list<string> */
    public function countries(): array
    {
        return array_keys($this->manifest['countries']);
    }

    /** @return array{rows: int, sha256: string}|null */
    public function file(string $country, string $what): ?array
    {
        return $this->manifest['countries'][$country]['files'][$what] ?? null;
    }

    /** One mark for all that the package says of a country. */
    public function fingerprintOf(string $country): string
    {
        return hash('sha256', json_encode($this->manifest['countries'][$country], JSON_THROW_ON_ERROR));
    }

    /**
     * The lines of one file. Throws at the end where there were fewer or others than promised: whoever reads keeps nothing before that.
     *
     * @return Generator<int, string>
     */
    public function lines(string $country, string $what): Generator
    {
        $promised = $this->file($country, $what);
        if ($promised === null) {
            return;
        }

        $stream = @fopen("zip://{$this->path}#countries/{$country}.{$what}.ndjson", 'rb');
        if ($stream === false) {
            throw new CutPackageException("The package lacks {$what} of {$country}.");
        }
        $hash = hash_init('sha256');
        $read = 0;
        try {
            while (($line = fgets($stream)) !== false) {
                hash_update($hash, $line);
                if (++$read > $promised['rows']) {
                    break;
                }
                yield $read => rtrim($line, "\n");
            }
        } finally {
            fclose($stream);
        }

        if ($read !== $promised['rows'] || !hash_equals($promised['sha256'], hash_final($hash))) {
            throw new CutPackageException("{$what} of {$country}: {$read} lines read and {$promised['rows']} promised, or their content is another one.");
        }
    }

    private static function isSound(mixed $manifest): bool
    {
        if (!is_array($manifest) || ($manifest['format'] ?? null) !== PackageWriter::FORMAT || !is_array($manifest['countries'] ?? null)) {
            return false;
        }
        if (preg_match('/^[\w.\-]{1,60}$/', (string) ($manifest['version'] ?? '')) !== 1 || preg_match('/^[\w\-:]{1,40}$/', (string) ($manifest['source'] ?? '')) !== 1) {
            return false;
        }
        foreach ($manifest['countries'] as $code => $country) {
            if (preg_match('/^[A-Z]{2}$/', (string) $code) !== 1 || !isset($country['files']['places']['rows'], $country['files']['places']['sha256'])) {
                return false;
            }
        }

        return hash_equals((string) ($manifest['fingerprint'] ?? ''), PackageWriter::fingerprint($manifest));
    }
}
