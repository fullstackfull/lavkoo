<?php

namespace Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;

/**
 * A PHP extension the code calls into must be named in `composer.json`, or a host without it installs cleanly and dies at runtime.
 *
 * This was found by a local run, not by reasoning: seven tests of `CrossBorderRouteRateTest` errored with
 * `Call to undefined function App\Services\Shipping\bccomp()`. CI installs `bcmath` through the workflow's `PHP_EXTENSIONS`, so every
 * job was green and `composer.json` named nine extensions and not that one. The shipping money code uses bcmath for every amount it
 * computes -- deliberately, because a shipping rate added up in floats is wrong by a fraction of a halala and then wrong in a ledger --
 * so on a host without the extension `composer install` SUCCEEDS and the first cross-border rate computed is a fatal error.
 *
 * Declaring it moves that failure from runtime to install time, which is the whole purpose of the `ext-` requirements: composer refuses
 * the install and names the extension. The nine already declared show the project's own convention; this guard is what keeps the tenth
 * from being forgotten the same way.
 *
 * **Why the map is written out by hand** rather than read from `get_extension_funcs()`: that function needs the extension to be LOADED,
 * so on the machine that is missing one it returns false and the guard would pass vacuously -- silent exactly where the problem is. A
 * hand-written map is correct on a host that lacks the extension, which is the only host where this test matters.
 *
 * The map holds the extensions whose absence is fatal rather than cosmetic, with enough of each one's functions to catch a real use. It
 * does not have to be complete to be useful: every entry is a function that cannot run without its extension.
 *
 * **The question asked is "would composer refuse this install", not "does the root name it".** A dependency's own `ext-` requirement
 * protects us just as well: `composer.lock` shows `ext-mbstring` required by twenty packages, so a host without it is refused already and
 * declaring it in the root would be a convention nicety rather than a fix. `ext-bcmath` appears nowhere in the lock -- no package asks for
 * it -- which is why it alone was unprotected. So the root `require` and every locked package's are read together, and the first draft of
 * this test, which read only the root, is the reason this paragraph exists: it reported mbstring as a finding and it was wrong.
 */
class EveryExtensionTheCodeNeedsIsDeclaredTest extends TestCase
{
    /**
     * extension => functions that only exist while it is loaded.
     *
     * @var array<string, list<string>>
     */
    private const FUNCTIONS_OF = [
        'bcmath' => ['bcadd', 'bccomp', 'bcdiv', 'bcmod', 'bcmul', 'bcpow', 'bcscale', 'bcsqrt', 'bcsub'],
        'intl' => ['numfmt_create', 'collator_create', 'datefmt_create', 'transliterator_transliterate'],
        'gd' => ['imagecreatetruecolor', 'imagejpeg', 'imagepng', 'imagewebp', 'imagecreatefromstring'],
        'curl' => ['curl_init', 'curl_exec', 'curl_setopt', 'curl_multi_init'],
        'zip' => ['zip_open', 'zip_entry_read'],
        'exif' => ['exif_read_data', 'exif_imagetype'],
        'fileinfo' => ['finfo_open', 'finfo_file', 'mime_content_type'],
        'openssl' => ['openssl_encrypt', 'openssl_decrypt', 'openssl_sign', 'openssl_verify', 'openssl_pkey_new'],
        'mbstring' => ['mb_strlen', 'mb_substr', 'mb_convert_encoding', 'mb_str_split'],
    ];

    public function test_every_extension_whose_functions_the_code_calls_is_required_by_composer(): void
    {
        $declared = $this->extensionsAnInstallWouldDemand();
        $sources = $this->sourceFiles();

        $undeclared = [];
        foreach (self::FUNCTIONS_OF as $extension => $functions) {
            if (in_array($extension, $declared, true)) {
                continue;
            }

            $where = $this->firstCallOf($functions, $sources);
            if ($where !== null) {
                $undeclared[$extension] = $where;
            }
        }

        $this->assertSame(
            [],
            $undeclared,
            "These extensions are called by the code and not required in composer.json. Add \"ext-<name>\": \"*\" so a host without one is "
            . "refused at install instead of dying at runtime:\n" . $this->explain($undeclared),
        );
    }

    /** The map is only worth what it matches: a function list that no longer names anything real would make the test above vacuous. */
    public function test_the_map_still_names_functions_this_code_actually_calls(): void
    {
        $sources = $this->sourceFiles();

        $this->assertNotEmpty($sources, 'no source file was read, so the scan would find nothing whatever the code did');
        $this->assertNotNull(
            $this->firstCallOf(self::FUNCTIONS_OF['bcmath'], $sources),
            'nothing calls a bcmath function any more: either the money code changed, in which case take bcmath out of the map and out of '
            . 'composer.json, or the scan is broken.',
        );
        $this->assertContains('mbstring', $this->extensionsAnInstallWouldDemand(), 'the lock file is not being read: mbstring is required by twenty packages in it');
    }

    /**
     * Where a function of this list is first called, as `file:line  the line`, or null.
     *
     * Reads a CALL and not a mention: `->bcadd(` is a method of some class and `::bcadd(` is static, so both are excluded, and so is a
     * longer name that happens to end in one of these (`my_bcadd(`).
     *
     * @param list<string> $functions
     * @param list<string> $sources
     */
    private function firstCallOf(array $functions, array $sources): ?string
    {
        $pattern = '/(?<![\$\w>:])(?:\\\\)?(' . implode('|', array_map('preg_quote', $functions)) . ')\s*\(/';

        foreach ($sources as $file) {
            foreach (file($file) ?: [] as $number => $line) {
                if (preg_match($pattern, $line) === 1) {
                    return $this->relative($file) . ':' . ($number + 1) . '  ' . trim($line);
                }
            }
        }

        return null;
    }

    /** @param array<string, string> $undeclared */
    private function explain(array $undeclared): string
    {
        $lines = [];
        foreach ($undeclared as $extension => $where) {
            $lines[] = "  ext-{$extension}  first called at {$where}";
        }

        return implode("\n", $lines);
    }

    /**
     * Every extension a `composer install` of this project would demand: the root's own, and every locked package's.
     *
     * @return list<string> names without the `ext-` prefix
     */
    private function extensionsAnInstallWouldDemand(): array
    {
        $root = $this->basePath() . '/composer.json';
        $lock = $this->basePath() . '/composer.lock';
        $this->assertFileExists($root);
        $this->assertFileExists($lock);

        $composer = json_decode((string) file_get_contents($root), true, 512, JSON_THROW_ON_ERROR);
        $this->assertArrayHasKey('require', $composer);
        $locked = json_decode((string) file_get_contents($lock), true, 512, JSON_THROW_ON_ERROR);

        $requirements = [array_keys($composer['require'])];
        foreach ([...$locked['packages'] ?? [], ...$locked['packages-dev'] ?? []] as $package) {
            $requirements[] = array_keys($package['require'] ?? []);
        }

        $extensions = [];
        foreach (array_merge(...$requirements) as $package) {
            if (str_starts_with((string) $package, 'ext-')) {
                $extensions[] = substr((string) $package, 4);
            }
        }

        return array_values(array_unique($extensions));
    }

    /** @return list<string> the application's own PHP, which is where a call to an extension has to be declared for */
    private function sourceFiles(): array
    {
        $files = [];
        foreach (['/app', '/Modules', '/routes', '/config', '/database'] as $directory) {
            $path = $this->basePath() . $directory;
            if (!is_dir($path)) {
                continue;
            }

            /** @var iterable<\SplFileInfo> $found */
            $found = new \RegexIterator(
                new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS)),
                '/\.php$/',
            );
            foreach ($found as $file) {
                $files[] = $file->getPathname();
            }
        }

        sort($files);

        return $files;
    }

    private function relative(string $file): string
    {
        return ltrim(str_replace($this->basePath(), '', $file), '/');
    }

    private function basePath(): string
    {
        return dirname(__DIR__, 3);
    }
}
