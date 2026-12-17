<?php

namespace Tests\Unit\Architecture;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

/**
 * EVERY SERVICE CLASS THIS APPLICATION DECLARES IS REACHED BY SOMETHING.
 *
 * A service nothing calls is not harmless. `Modules/Blog/app/Services/BlogService::getBlogSeoData()` read
 * `$blog['meta_image']`, `$blog['meta_title']` and `$blog['meta_description']` -- three columns the `blogs` table has
 * never had -- and it read as correct for as long as nobody checked, because both `$this->getBlogSeoData(...)` call
 * sites in `BlogController` resolve to that controller's OWN private copy, which reads the `blog_seos` row through
 * `$blog->seoInfo`. Two methods of one name, one of them wrong, and no run could tell: that is what a class nothing
 * reaches costs.
 *
 * WHAT REACHED MEANS HERE. Another file imports the class's fully-qualified name, or mentions its short name. Both
 * arms are needed: a class used from its own namespace needs no import, and a class resolved out of the container is
 * named by `X::class` after an import. The scan reads PHP, JSON, YAML and Markdown across `app`, `Modules`, `routes`,
 * `config`, `bootstrap`, `resources`, `tests`, `database`, `docs` and `scripts`, so a class named only by a config
 * string, a test, or one of this programme's own tools still counts as reached.
 *
 * WHERE TWO SERVICES SHARE A SHORT NAME the mention arm says nothing -- a file naming `ReconciliationService` tells you
 * nothing about which of the four it meant -- so for those only an import of the full name, or a mention from a file in
 * the same namespace, counts. Five short names are shared, over twelve files.
 *
 * THIS FILE IS NOT PART OF THE HAYSTACK. It names `BlogService` in the paragraph above, and a scan that counted its own
 * prose would have reported that class as reached and left it in the tree -- a guard naming the thing it is about must
 * not thereby satisfy itself. Describing a class is not calling it. No other file is excluded.
 *
 * WHAT THIS IS NOT. It does not ask whether a service is USEFUL, only whether anything in the repository names it. A
 * class kept deliberately for a reader, a register or a document is named by whatever reads it and passes. Nothing here
 * needs an allow-list, and nothing should be added to one: the answer to a service nothing reaches is to delete it or to
 * call it, and both of those make this test green by themselves.
 */
class EveryServiceClassIsReachedBySomethingTest extends TestCase
{
    /** Where this application keeps its services. */
    private const SERVICE_DIRECTORIES = [
        'app/Services',
        'Modules/*/app/Services',
    ];

    /** Everything that could name one. */
    private const SEARCHED_TREES = [
        'app', 'Modules', 'routes', 'config', 'bootstrap', 'resources', 'tests', 'database', 'docs', 'scripts',
    ];

    private const SEARCHED_EXTENSIONS = ['php', 'json', 'yml', 'yaml', 'md'];

    public function test_no_service_class_is_reached_by_nothing_at_all(): void
    {
        $services = $this->serviceClasses();
        $this->assertGreaterThan(
            1000,
            count($services),
            'the scan found almost no services, so it is reading the wrong tree and its silence proves nothing',
        );

        $sharedShortNames = array_count_values(array_column($services, 'short'));
        [$mentionedBy, $importedBy] = $this->whatNamesWhat(array_flip(array_keys($sharedShortNames)));

        $unreached = [];
        foreach ($services as $path => $service) {
            if (!$this->isReached($path, $service, $sharedShortNames, $mentionedBy, $importedBy)) {
                $unreached[] = $this->relative($path);
            }
        }

        $this->assertSame(
            [],
            $unreached,
            "no file in this repository names these, so nothing runs them and no test can be wrong about them:\n  "
            . implode("\n  ", $unreached)
            . "\nDelete one, or call it. Do not add it to a list of exceptions -- there is no list.",
        );
    }

    /**
     * @param array<string, int> $sharedShortNames
     * @param array<string, array<string, string>> $mentionedBy
     * @param array<string, array<string, true>> $importedBy
     */
    private function isReached(
        string $path,
        array $service,
        array $sharedShortNames,
        array $mentionedBy,
        array $importedBy,
    ): bool {
        if (array_diff_key($importedBy[$service['fqn']] ?? [], [$path => true]) !== []) {
            return true;
        }

        $mentions = array_diff_key($mentionedBy[$service['short']] ?? [], [$path => true]);
        if ($mentions === []) {
            return false;
        }

        if ($sharedShortNames[$service['short']] === 1) {
            return true;
        }

        return in_array($service['namespace'], $mentions, strict: true);
    }

    /** @return array<string, array{namespace: string, short: string, fqn: string}> */
    private function serviceClasses(): array
    {
        $directories = [];
        foreach (self::SERVICE_DIRECTORIES as $pattern) {
            foreach ((array) glob($this->repositoryRoot() . '/' . $pattern, GLOB_ONLYDIR) as $directory) {
                $directories[] = $directory;
            }
        }

        $services = [];
        foreach ($this->filesUnder($directories, ['php']) as $path) {
            $text = (string) file_get_contents($path);
            if (
                preg_match('/^\s*namespace\s+([A-Za-z0-9_\\\\]+)\s*;/m', $text, $namespace)
                && preg_match(
                    '/^\s*(?:final\s+|abstract\s+|readonly\s+)*(?:class|interface|trait|enum)\s+([A-Za-z0-9_]+)/m',
                    $text,
                    $class,
                )
            ) {
                $services[$path] = [
                    'namespace' => $namespace[1],
                    'short' => $class[1],
                    'fqn' => $namespace[1] . '\\' . $class[1],
                ];
            }
        }

        return $services;
    }

    /**
     * @param array<string, int> $candidates
     * @return array{0: array<string, array<string, string>>, 1: array<string, array<string, true>>}
     */
    private function whatNamesWhat(array $candidates): array
    {
        $trees = array_map(fn (string $tree): string => $this->repositoryRoot() . '/' . $tree, self::SEARCHED_TREES);

        $mentionedBy = [];
        $importedBy = [];
        foreach ($this->filesUnder($trees, self::SEARCHED_EXTENSIONS) as $file) {
            if ($file === __FILE__) {
                continue;
            }

            $text = (string) file_get_contents($file);

            preg_match('/^\s*namespace\s+([A-Za-z0-9_\\\\]+)\s*;/m', $text, $namespace);

            preg_match_all('/[A-Za-z_][A-Za-z0-9_]*/', $text, $tokens);
            foreach (array_unique($tokens[0]) as $token) {
                if (isset($candidates[$token])) {
                    $mentionedBy[$token][$file] = $namespace[1] ?? '';
                }
            }

            preg_match_all('/^\s*use\s+([A-Za-z0-9_\\\\]+)/m', $text, $imports);
            foreach ($imports[1] as $imported) {
                $importedBy[ltrim($imported, '\\')][$file] = true;
            }
        }

        return [$mentionedBy, $importedBy];
    }

    /**
     * @param list<string> $directories
     * @param list<string> $extensions
     * @return list<string>
     */
    private function filesUnder(array $directories, array $extensions): array
    {
        $found = [];
        foreach ($directories as $directory) {
            if (!is_dir($directory)) {
                continue;
            }
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory)) as $file) {
                if ($file->isFile() && in_array($file->getExtension(), $extensions, true)) {
                    $found[] = $file->getPathname();
                }
            }
        }
        sort($found);

        return $found;
    }

    private function repositoryRoot(): string
    {
        return dirname(__DIR__, 3);
    }

    private function relative(string $path): string
    {
        return substr($path, strlen($this->repositoryRoot()) + 1);
    }
}
