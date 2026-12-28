<?php

namespace Tests\Unit\Theme;

use Tests\TestCase;

/**
 * The look of the panels is built once and committed. A change of a source without a build, or of a built file by hand, is found here.
 */
class ThePanelsWearTheirOwnSourcesTest extends TestCase
{
    private const HOW = 'run: scripts/build-panels.sh';

    public function test_the_scripts_and_the_seller_centre_are_copies_of_their_sources(): void
    {
        foreach (['lavkoo-panels/panels.js' => 'lavkoo-panels/js/panels.js', 'lavkoo-panels/motion.js' => 'lavkoo-panels/js/motion.js', 'lavkoo-panels/charts.js' => 'lavkoo-panels/js/charts.js', 'lavkoo-panels/side.js' => 'lavkoo-panels/js/side.js', 'lavkoo-panels/dashboard.js' => 'lavkoo-panels/js/dashboard.js', 'lavkoo-panels/media-guide.js' => 'lavkoo-panels/js/media-guide.js', 'lavkoo-panels/media-guide.css' => 'lavkoo-panels/css/media-guide.css', 'seller-center/css/sc.css' => 'seller-center/css/sc.css', 'seller-center/js/sc.js' => 'seller-center/js/sc.js'] as $source => $built) {
            $this->assertFileEquals(resource_path("assets/{$source}"), public_path("assets/{$built}"), self::HOW . " ({$built})");
        }
    }

    public function test_every_part_and_every_token_of_the_sources_is_in_the_built_stylesheets(): void
    {
        $sources = $this->read(files: resource_path('assets/lavkoo-panels/*.scss'));
        $built = $this->read(files: public_path('assets/lavkoo-panels/css/*.css'));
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
