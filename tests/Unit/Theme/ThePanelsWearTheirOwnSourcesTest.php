<?php

namespace Tests\Unit\Theme;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

/**
 * The look of the panels is built once and committed. A change of a source without a build, or of a built file by hand, is found here.
 */
class ThePanelsWearTheirOwnSourcesTest extends TestCase
{
    private const HOW = 'run: scripts/build-panels.sh';

    public function test_the_scripts_are_copies_of_their_sources(): void
    {
        foreach (['lavkoo-panels/panels.js' => 'lavkoo-panels/js/panels.js', 'lavkoo-panels/motion.js' => 'lavkoo-panels/js/motion.js', 'lavkoo-panels/charts.js' => 'lavkoo-panels/js/charts.js', 'lavkoo-panels/forms.js' => 'lavkoo-panels/js/forms.js', 'lavkoo-panels/side.js' => 'lavkoo-panels/js/side.js', 'lavkoo-panels/dashboard.js' => 'lavkoo-panels/js/dashboard.js', 'lavkoo-panels/media-guide.js' => 'lavkoo-panels/js/media-guide.js', 'lavkoo-panels/media-guide.css' => 'lavkoo-panels/css/media-guide.css'] as $source => $built) {
            $this->assertFileEquals(resource_path("assets/{$source}"), public_path("assets/{$built}"), self::HOW . " ({$built})");
        }
    }

    /** What is not built from resources/assets lies there as a copy of the served file. Somebody who reads the copy reads what the browser gets. */
    public function test_a_kept_copy_is_the_file_that_is_served(): void
    {
        $others = [];
        $compared = 0;
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(resource_path('assets'), RecursiveDirectoryIterator::SKIP_DOTS)) as $copy) {
            $name = str_replace(resource_path('assets') . '/', '', $copy->getPathname());
            $served = public_path("assets/$name");
            if (str_starts_with($name, 'lavkoo') || !is_file($served)) {
                continue;
            }
            $compared++;
            if (filesize($served) !== $copy->getSize() || md5_file($served) !== md5_file($copy->getPathname())) {
                $others[] = $name;
            }
        }

        $this->assertGreaterThan(1000, $compared);
        $this->assertSame([], $others, 'change the served file, then run: scripts/level-kept-copies.sh');
    }

    /** A family of pages has its own sheet and, where it needs one, its own script; both are loaded by the page itself through x-k.area. */
    public function test_every_family_of_pages_has_its_sheet_and_its_script_built(): void
    {
        $sheets = array_map(static fn (string $file): string => basename($file, '.scss'), glob(resource_path('assets/lavkoo-panels/areas/*.scss')));
        $scripts = array_map(static fn (string $file): string => basename($file, '.js'), glob(resource_path('assets/lavkoo-panels/areas/*.js')));

        $this->assertNotEmpty($sheets);
        $this->assertSame([], array_values(array_diff($scripts, $sheets)), 'a script of a family stands beside a sheet of the same name');
        $this->assertSame($sheets, array_map(static fn (string $file): string => basename($file, '.css'), glob(public_path('assets/lavkoo-panels/css/areas/*.css'))), self::HOW);
        foreach ($scripts as $script) {
            $this->assertFileEquals(resource_path("assets/lavkoo-panels/areas/{$script}.js"), public_path("assets/lavkoo-panels/js/areas/{$script}.js"), self::HOW . " ({$script}.js)");
        }
    }

    /** A page that asks for a family nobody wrote would stand there without its look, and nothing else would say so. */
    public function test_every_family_a_page_asks_for_is_there(): void
    {
        $asked = [];
        foreach ([resource_path('views'), base_path('Modules')] as $folder) {
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
                if (str_ends_with($file->getFilename(), '.blade.php') && preg_match_all('~<x-k\.area\s([^>]*)>~', file_get_contents($file->getPathname()), $found)) {
                    foreach ($found[1] as $asks) {
                        preg_match('~\bname="([a-z-]+)"~', $asks, $name);
                        $asked[$name[1] ?? 'a name that is not written out'] = true;
                        if (preg_match('~\sscript\b~', ' ' . $asks)) {
                            $this->assertFileExists(resource_path("assets/lavkoo-panels/areas/{$name[1]}.js"), $file->getPathname());
                        }
                    }
                }
            }
        }

        foreach (array_keys($asked) as $name) {
            $this->assertFileExists(resource_path("assets/lavkoo-panels/areas/{$name}.scss"));
        }
        $this->assertNotEmpty($asked);
    }

    public function test_every_part_and_every_token_of_the_sources_is_in_the_built_stylesheets(): void
    {
        $sources = $this->read(files: resource_path('assets/lavkoo-panels/*.scss')) . $this->read(files: resource_path('assets/lavkoo-panels/areas/*.scss'));
        $built = $this->read(files: public_path('assets/lavkoo-panels/css/*.css')) . $this->read(files: public_path('assets/lavkoo-panels/css/areas/*.css'));
        $sources = preg_replace(['~/\*.*?\*/~s', '~(?<!:)//.*$~m'], '', $sources);

        preg_match_all('~\.k-[a-z][a-z0-9_-]*[a-z0-9]|--p-[a-z0-9-]*[a-z0-9]~', $sources, $names);
        $names = array_unique($names[0]);

        $this->assertGreaterThan(100, count($names));
        $this->assertSame([], array_values(array_filter($names, static fn (string $name): bool => !str_contains($built, $name))), self::HOW);
    }

    public function test_both_layouts_load_the_built_stylesheet(): void
    {
        foreach (['layouts/admin/app.blade.php', 'layouts/vendor/app.blade.php'] as $layout) {
            $this->assertStringContainsString('lavkoo-panels/css/panels.css', file_get_contents(resource_path("views/{$layout}")), $layout);
        }
    }

    private function read(string $files): string
    {
        return implode("\n", array_map('file_get_contents', glob($files)));
    }
}
