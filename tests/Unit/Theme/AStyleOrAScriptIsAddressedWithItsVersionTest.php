<?php

namespace Tests\Unit\Theme;

use Illuminate\Support\Facades\File;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/** A browser keeps a style or a script for a year, so its address says which version it is, and says another one when a release changes the file. */
final class AStyleOrAScriptIsAddressedWithItsVersionTest extends TestCase
{
    private const SHEET = 'public/assets/front-end/css/style.css';

    public function test_the_address_of_a_style_or_a_script_names_its_version(): void
    {
        $version = '?v=' . filemtime(base_path(self::SHEET));

        $this->assertStringEndsWith('/assets/front-end/css/style.css' . $version, theme_asset(path: self::SHEET));
        $this->assertStringEndsWith('/assets/front-end/css/style.css' . $version, dynamicAsset(path: self::SHEET));
        $this->assertMatchesRegularExpression('/custom\.js\?v=\d{9,}$/', dynamicAsset(path: 'public/assets/front-end/js/custom.js'));
    }

    public function test_a_file_that_changed_has_another_address(): void
    {
        $sheets = [];
        try {
            foreach (['one' => 1700000000, 'two' => 1700000001] as $name => $changedAt) {
                $sheets[$name] = "assets/version-{$name}-" . getmypid() . '.css';
                File::put(public_path($sheets[$name]), 'a{}');
                touch(public_path($sheets[$name]), $changedAt);
                $this->assertStringEndsWith("?v={$changedAt}", dynamicAsset(path: 'public/' . $sheets[$name]));
            }
        } finally {
            File::delete(array_map(public_path(...), $sheets));
        }
    }

    public function test_a_picture_a_folder_and_a_file_that_is_not_there_are_addressed_as_before(): void
    {
        foreach (['public/assets/back-end/img/placeholder/product.png', 'public/assets/front-end/', 'public/assets/not-there.css', 'public/assets/product_bulk_format.xlsx'] as $path) {
            $this->assertSame(asset(str_replace('public/', '', $path)), dynamicAsset(path: $path));
        }
    }

    public function test_no_page_writes_a_version_of_its_own_or_addresses_a_style_or_a_script_past_the_helper(): void
    {
        $past = [];
        foreach (Finder::create()->files()->name('*.blade.php')->in([resource_path('views'), resource_path('themes'), base_path('Modules')]) as $view) {
            preg_match_all('/(?<![a-z_])asset\((?:path: *)?[\'"][^\'"]*\.(?:css|js)[\'"]|\.(?:css|js)[\'"]\s*\)\s*\}\}\?|\.(?:css|js)\?v=/i', preg_replace('/(?:dynamic|theme_)asset\(/i', 'helper(', $view->getContents()), $found);
            foreach ($found[0] as $line) {
                $past[] = $view->getRelativePathname() . ': ' . $line;
            }
        }

        $this->assertSame([], $past);
    }
}
