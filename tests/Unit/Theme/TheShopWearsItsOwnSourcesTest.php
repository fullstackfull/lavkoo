<?php

namespace Tests\Unit\Theme;

use Illuminate\Support\Facades\Blade;
use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

/** The look of the shop is built once and committed, one sheet for every page and one for each family of pages. A change of a source without a build, or of a built file by hand, is found here. */
class TheShopWearsItsOwnSourcesTest extends TestCase
{
    private const HOW = 'run: scripts/build-look.sh';

    /** What a sheet of a family may weigh before it is written, so that a page never waits for the look of all the others. */
    private const MOST = 40 * 1024;

    public function test_every_family_of_pages_has_its_sheet_and_its_script_built(): void
    {
        $sheets = $this->namesOf(files: resource_path('assets/lavkoo/areas/*.scss'), ending: '.scss');
        $scripts = $this->namesOf(files: resource_path('assets/lavkoo/areas/*.js'), ending: '.js');

        $this->assertNotEmpty($sheets);
        $this->assertSame([], array_values(array_diff($scripts, $sheets)), 'a script of a family stands beside a sheet of the same name');
        $this->assertSame($sheets, $this->namesOf(files: public_path('assets/lavkoo/css/areas/*.css'), ending: '.css'), self::HOW);
        foreach ($scripts as $script) {
            $this->assertFileEquals(resource_path("assets/lavkoo/areas/{$script}.js"), public_path("assets/lavkoo/js/areas/{$script}.js"), self::HOW . " ({$script}.js)");
        }
        foreach ($sheets as $sheet) {
            $this->assertLessThan(self::MOST, filesize(public_path("assets/lavkoo/css/areas/{$sheet}.css")), $sheet);
        }
    }

    /** A page that asks for a family nobody wrote would stand there without its look, and nothing else would say so. */
    public function test_every_family_a_page_asks_for_is_there_and_every_family_is_asked_for(): void
    {
        $asked = [];
        foreach ([resource_path('views'), resource_path('themes'), base_path('Modules')] as $folder) {
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS)) as $file) {
                if (str_ends_with($file->getFilename(), '.blade.php') && preg_match_all('~<x-lk\.area\s([^>]*)>~', (string) file_get_contents($file->getPathname()), $found)) {
                    foreach ($found[1] as $asks) {
                        preg_match('~\bname="([a-z-]+)"~', $asks, $name);
                        $asked[$name[1] ?? 'a name that is not written out'] = true;
                        if (preg_match('~\sscript\b~', ' ' . $asks)) {
                            $this->assertFileExists(resource_path("assets/lavkoo/areas/{$name[1]}.js"), $file->getPathname());
                        }
                    }
                }
            }
        }

        $this->assertEqualsCanonicalizing($this->namesOf(files: resource_path('assets/lavkoo/areas/*.scss'), ending: '.scss'), array_keys($asked));
    }

    /** The window that asks "are you sure" once shared its name with a form of the order pages: it lay unseen over all of them and took every click. */
    public function test_what_every_page_wears_is_laid_out_by_no_family_under_the_same_name(): void
    {
        $laidOut = static function (string $source): array {
            preg_match_all('~^body\.lk (\.lk-[a-z][\w-]*) \{(?=[^{}]*\bdisplay:)~m', $source, $names);

            return $names[1];
        };
        $everywhere = [];
        preg_match_all('~^body\.lk (\.lk-[a-z][\w-]*) \{~m', $this->read(files: resource_path('assets/lavkoo/_*.scss')), $everywhere);
        $taken = [];

        foreach ($this->namesOf(files: resource_path('assets/lavkoo/areas/*.scss'), ending: '.scss') as $family) {
            foreach (array_intersect($laidOut($this->read(files: resource_path("assets/lavkoo/areas/{$family}.scss"))), $everywhere[1]) as $name) {
                $taken[] = "{$family}.scss lays out {$name}, which every page wears already";
            }
        }

        $this->assertSame([], $taken);
    }

    public function test_every_part_and_every_token_of_the_sources_is_in_the_built_stylesheets(): void
    {
        foreach ([['_*.scss', 'signature.css'], ...array_map(static fn (string $area): array => ["areas/{$area}.scss", "areas/{$area}.css"], $this->namesOf(files: resource_path('assets/lavkoo/areas/*.scss'), ending: '.scss'))] as [$source, $built]) {
            $written = (string) preg_replace(['~/\*.*?\*/~s', '~(?<!:)//.*$~m'], '', $this->read(files: resource_path("assets/lavkoo/{$source}")));
            preg_match_all('~(?<![\w-])\.lk-[a-z][a-z0-9_-]*[a-z0-9](?![\w#-])|--lk-[a-z0-9-]*[a-z0-9](?=:)~', $written, $names);
            $sheet = $this->read(files: public_path("assets/lavkoo/css/{$built}"));

            $this->assertSame([], array_values(array_filter(array_unique($names[0]), static fn (string $name): bool => !str_contains($sheet, $name))), self::HOW . " ({$built})");
        }
    }

    /** A family stands one folder deeper than the look, so a picture named as the look names it is not found. */
    public function test_every_picture_a_sheet_names_is_there(): void
    {
        foreach (glob(public_path('assets/lavkoo/css/{,areas/}*.css'), GLOB_BRACE) as $sheet) {
            preg_match_all('~url\(["\']?(?!data:|https?:|#|%23)([^"\')?#]+)~', (string) file_get_contents($sheet), $named);
            foreach (array_unique($named[1]) as $picture) {
                $this->assertFileExists(dirname($sheet) . '/' . $picture, basename($sheet));
            }
        }
    }

    /** `&__part` behind another word of a rule writes `body.lk` a second time, and such a rule meets nothing: the mark of a choice stayed empty that way. */
    public function test_no_rule_looks_for_a_page_inside_a_page(): void
    {
        foreach (glob(public_path('assets/lavkoo/css/{,areas/}*.css'), GLOB_BRACE) as $sheet) {
            preg_match_all('~(?:body\.lk[^{},]*[\s>+\~]|[>+\~]\s*)body\.lk[^{},]*~', (string) file_get_contents($sheet), $lost);
            $this->assertSame([], $lost[0], basename($sheet));
        }
    }

    /** A colour scheme is worn by a part inside the page. Written before `body.lk` it is looked for around the page, where none ever stands: the sign of the shop stayed dark on the night that way. */
    public function test_no_rule_looks_for_a_scheme_around_the_page(): void
    {
        foreach (glob(public_path('assets/lavkoo/css/{,areas/}*.css'), GLOB_BRACE) as $sheet) {
            preg_match_all('~\[data-lk-scheme[^{},]*[\s>+\~]body\.lk[^{},]*~', (string) file_get_contents($sheet), $lost);
            $this->assertSame([], $lost[0], basename($sheet));
        }
    }

    /** The round doors of a composed footer stood empty: their marks were named and no sheet of the shop drew them. */
    public function test_the_marks_of_a_composed_footer_are_drawn(): void
    {
        preg_match_all('~fi (fi-brands-[a-z-]+)~', (string) file_get_contents(resource_path('views/theme-sections/footer.blade.php')), $named);
        $this->assertNotSame([], $named[1]);
        foreach ($named[1] as $mark) {
            $this->assertStringContainsString(".{$mark}::before", (string) file_get_contents(public_path('assets/lavkoo/css/signature.css')), $mark);
        }
    }

    /** What the merchant sets for a phone or a tablet is a number of the section, and the redrawn sheets had numbers of their own in its place. */
    public function test_what_a_section_sets_for_a_phone_is_read_by_the_drawing_of_a_phone(): void
    {
        $this->assertSame(
            '@media (max-width:767.98px){#one{--tb-cols:2;--tb-cols-sm:2;--tb-h:300px;--tb-h-sm:300px;}}',
            theme_section_breakpoint_css(settings: ['columns_mobile' => 2, 'height_mobile' => 300], selector: '#one'),
        );
        foreach (['.ml-split__media' => '--tb-h-sm', '.ml-branches' => '--tb-cols-sm', '.ml-quotes' => '--tb-cols-sm', '.ml-interest--rail' => '--tb-h', '.is-counted-on-a-tablet' => '--tb-cols'] as $part => $number) {
            $this->assertMatchesRegularExpression('~' . preg_quote($part, '~') . '[^{}]*\{[^{}]*var\(' . $number . '\b~', $this->read(public_path('assets/lavkoo/css/{signature,areas/*}.css')), $part);
        }
    }

    /** The menu of a phone is a drawer and may wait for the first touch. On a wide page it stands in the head, and held back it was an empty band there until somebody clicked. */
    public function test_the_menu_is_held_back_only_where_it_is_a_drawer(): void
    {
        $held = preg_grep('~#navbarCollapse[^{}]*\{[^{}]*content-visibility:\s*hidden~', explode('@media', $this->read(public_path('assets/lavkoo/css/signature.css'))));

        $this->assertNotSame([], $held);
        foreach ($held as $rules) {
            $this->assertMatchesRegularExpression('~^\s*\(max-width:\s*991\.98px\)~', $rules);
        }
    }

    /** The families are written after the look, or a page would draw itself with the look alone. */
    public function test_the_frame_writes_the_sheet_of_the_page_last(): void
    {
        foreach (['layouts/front-end/app', 'web-views/blogs/blog-layouts'] as $layout) {
            $head = strstr((string) file_get_contents(resource_path("themes/default/{$layout}.blade.php")), '</head>', true);
            $this->assertGreaterThan(strpos($head, 'partials.experience.head'), strpos($head, "@stack('look')"), $layout);
        }
    }

    /** @return list<string> */
    private function namesOf(string $files, string $ending): array
    {
        return array_map(static fn (string $file): string => basename($file, $ending), glob($files));
    }

    private function read(string $files): string
    {
        return implode("\n", array_map('file_get_contents', glob($files, GLOB_BRACE)));
    }

    public function test_only_what_stands_below_the_first_screen_comes_after_the_first_paint(): void
    {
        $head = static fn (string $asked): string => Blade::render("<x-lk.area name=\"words\" {$asked} />@stack('look')");

        $this->assertStringNotContainsString('media="print"', $head(''), 'what is seen first is never seen without its sheet');
        $this->assertMatchesRegularExpression('~<link media="print" onload="this\.media=\'all\'" rel="stylesheet" href="[^"]+words\.css[^"]*"><noscript><link rel="stylesheet"~', $head(':later="true"'));
    }
}
