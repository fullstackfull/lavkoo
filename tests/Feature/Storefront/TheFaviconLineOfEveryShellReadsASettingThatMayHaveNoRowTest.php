<?php

namespace Tests\Feature\Storefront;

use Illuminate\Support\Facades\Blade;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * THE FAVICON EVERY PAGE ASKS FOR, READ OUT OF A SETTING THAT ANSWERS NULL WHEN ITS ROW IS NOT THERE.
 *
 * `AppServiceProvider::boot()` builds the `$web_config` every view is handed, and its favicon entry is
 * `getWebConfig(name: 'company_fav_icon')` with no default. `getWebConfig()` is declared `string|object|array|null` and its own body
 * ends `$config = isset($data) ? shapeWebConfigValue($name, $data) : null`, so a `business_settings` table without that row -- a fresh
 * or partly configured install -- gives every view a null there. Indexing null raises E_WARNING, which this application's error
 * handler turns into an ErrorException, so `['path']` on it is a 500 and not a blank favicon. `52e528f9` closed nine reads of exactly
 * this shape in `app/` and never looked at the views.
 *
 * TWELVE of the FIFTEEN reads in `resources/` were unguarded, and one of the three that were guarded is what shows the twelve were an
 * oversight rather than a decision: `resources/views/layouts/admin/partials/_firebase-script.blade.php` and
 * `resources/themes/default/layouts/front-end/partials/_firebase-script.blade.php` are the same partial for two shells, `diff` of them
 * reports exactly one differing line, and that line is this read -- `?? ''` in the admin copy, bare in the storefront copy.
 *
 * Two of the twelve are worse than the rest. `resources/views/errors/503.blade.php` and
 * `resources/themes/default/web-views/maintenance-mode.blade.php` are the pages whose whole job is to be the one that still answers
 * when nothing else does, and each would have raised while rendering itself.
 *
 * WHAT IS RENDERED HERE is each of those lines ITSELF, located in the real file by the read's own text and handed to Blade with a
 * `$web_config` whose favicon is null -- the state the setting is actually in. A string match on the source would pass a line that
 * Blade cannot compile and would say nothing about what reaches a reader; `test_the_favicon_still_reaches_a_page_when_its_row_is_there`
 * is the other half, because a guard that swallowed the favicon on a configured install would be a worse bug than the one it fixed.
 *
 * THE ADMIN FORM holds the other two. `resources/views/admin-views/business-settings/website-setup.blade.php` reads the same setting
 * out of `$businessSetting`, an array `WebsiteSetupController::getView()` builds with `'fav_icon' => getWebConfig(name:
 * 'company_fav_icon') ?? ''`. That `?? ''` moves the failure rather than closing it: line 215 is guarded by `!empty(...)`, line 207
 * indexed the `''` straight away, and `''['path']` on PHP 8 is `TypeError: Cannot access offset of type string on string` -- not the
 * warning the storefront lines raise, and not catchable by the `??` that was missing, but still a 500 on the one page an administrator
 * opens to upload the favicon that is absent. `?? ''` closes it there too, because `??` fetches quietly and answers its own default for
 * an illegal string offset; both halves of that are measured, not assumed.
 *
 * The census is the case that keeps the family shut: it reads every `.blade.php` under `resources/` rather than the list below, and it
 * matches the read on ANY variable rather than one name, so a sixteenth read added later is caught by the test and not by a reader of a
 * 500. A read counts as guarded when `??` follows it or `empty(`/`isset(` opens immediately before it -- `!empty(...)` is as good a
 * guard as `?? ''`, and line 215 has always had one.
 */
final class TheFaviconLineOfEveryShellReadsASettingThatMayHaveNoRowTest extends TestCase
{
    /** The read itself, as every shell spells it. */
    private const THE_READ = "\$web_config['fav_icon']['path']";

    /** The same read on any variable at all, for the census. */
    private const ANY_READ = "/(\\\$[A-Za-z_]\\w*)\\['fav_icon'\\]\\['path'\\]/";

    /** The admin form that reads the setting out of its own array, and how many times. Relative to `resources/`. */
    private const ADMIN_FORM = 'views/admin-views/business-settings/website-setup.blade.php';

    /** Every shell that reads the favicon's path, and how many times it reads it. Relative to `resources/`. */
    private const SHELLS = [
        'themes/default/layouts/front-end/app.blade.php' => 2,
        'themes/default/layouts/front-end/partials/_firebase-script.blade.php' => 1,
        'themes/default/auction/layouts/auction-app.blade.php' => 2,
        'themes/default/web-views/blogs/blog-layouts.blade.php' => 2,
        'themes/default/web-views/maintenance-mode.blade.php' => 2,
        'views/errors/503.blade.php' => 2,
        'views/vendor-views/auth/forgot-password/index.blade.php' => 1,
        'views/layouts/admin/partials/_firebase-script.blade.php' => 1,
    ];

    /** @return array<string, array{0: string}> */
    public static function everyShellThatReadsTheFavicon(): array
    {
        $cases = [];

        foreach (array_keys(self::SHELLS) as $shell) {
            $cases[$shell] = [$shell];
        }

        return $cases;
    }

    /** @return list<array{file: string, line: int, source: string, before: string, after: string}> every read of the favicon's path */
    private function everyReadInTheTree(): array
    {
        $found = [];
        $root = resource_path();
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));

        foreach ($files as $file) {
            if (!str_ends_with((string) $file, '.blade.php')) {
                continue;
            }

            foreach (file((string) $file) ?: [] as $index => $source) {
                if (!preg_match_all(self::ANY_READ, $source, $matches, PREG_OFFSET_CAPTURE)) {
                    continue;
                }

                foreach ($matches[0] as [$read, $offset]) {
                    $found[] = [
                        'file' => ltrim(str_replace($root, '', (string) $file), '/'),
                        'line' => $index + 1,
                        'source' => $source,
                        'before' => substr($source, 0, $offset),
                        'after' => substr($source, $offset + strlen($read)),
                    ];
                }
            }
        }

        return $found;
    }

    /** The lines of one shell that read the favicon's path. */
    private function readsOf(string $shell): array
    {
        $path = resource_path($shell);

        $this->assertFileExists($path, $shell . ' is one of the shells this class renders, and it is no longer in the tree');

        $reads = array_values(array_filter(file($path) ?: [], static fn(string $line): bool => str_contains($line, self::THE_READ)));

        $this->assertCount(
            self::SHELLS[$shell],
            $reads,
            $shell . ' no longer reads the favicon ' . self::SHELLS[$shell] . ' time(s): re-count this class\'s list before trusting it',
        );

        return $reads;
    }

    // ---- the census that keeps the family shut -----------------------------------------------------------------------------------

    public function test_every_read_of_the_favicons_path_under_resources_guards_the_setting_that_may_have_no_row(): void
    {
        $unguarded = [];

        foreach ($this->everyReadInTheTree() as $read) {
            $coalesced = str_starts_with(ltrim($read['after']), '??');
            $wrapped = (bool) preg_match('/\b(empty|isset)\($/', rtrim($read['before']));

            if (!$coalesced && !$wrapped) {
                $unguarded[] = $read['file'] . ':' . $read['line'];
            }
        }

        $this->assertSame(
            [],
            $unguarded,
            "these reads index ['fav_icon'] with neither ?? after them nor empty()/isset() around them, and the setting answers null "
            . "(or '' through the admin controller) when its row is absent, so each is a 500 and not a blank favicon: "
            . implode(', ', $unguarded),
        );
    }

    public function test_the_census_reads_every_shell_this_class_renders(): void
    {
        $counted = [];

        foreach ($this->everyReadInTheTree() as $read) {
            $counted[$read['file']] = ($counted[$read['file']] ?? 0) + 1;
        }

        foreach (self::SHELLS + [self::ADMIN_FORM => 2] as $shell => $reads) {
            $this->assertSame(
                $reads,
                $counted[$shell] ?? 0,
                $shell . ' reads the favicon a different number of times than this class says, so one of the two is stale',
            );
        }
    }

    // ---- the lines themselves, rendered ------------------------------------------------------------------------------------------

    #[DataProvider('everyShellThatReadsTheFavicon')]
    public function test_each_real_line_renders_rather_than_raising_when_the_setting_has_no_row(string $shell): void
    {
        foreach ($this->readsOf($shell) as $line) {
            $rendered = Blade::render($line, ['web_config' => ['fav_icon' => null]]);

            $this->assertStringNotContainsString(
                'fav_icon',
                $rendered,
                $shell . ' rendered its own source rather than the value, so this case proved nothing',
            );
            $this->assertStringContainsString(
                '=""',
                $rendered,
                $shell . ' wrote something other than an empty attribute for a favicon the install has not got: ' . trim($rendered),
            );
        }
    }

    #[DataProvider('everyShellThatReadsTheFavicon')]
    public function test_the_favicon_still_reaches_a_page_when_its_row_is_there(string $shell): void
    {
        $path = 'https://example.test/storage/company/favicon.png';

        foreach ($this->readsOf($shell) as $line) {
            $rendered = Blade::render($line, ['web_config' => ['fav_icon' => ['path' => $path]]]);

            $this->assertStringContainsString(
                $path,
                $rendered,
                $shell . ' no longer writes the favicon of an install that has one, so the guard swallowed the feature',
            );
        }
    }

    // ---- the admin form, whose array holds '' rather than null --------------------------------------------------------------------

    public function test_the_admin_form_still_builds_its_array_the_way_this_case_renders_it(): void
    {
        $controller = file_get_contents(app_path('Http/Controllers/Admin/BusinessSettings/WebsiteSetupController.php'));

        $this->assertStringContainsString(
            "'fav_icon' => getWebConfig(name: 'company_fav_icon') ?? ''",
            (string) $controller,
            'the admin form no longer gets its favicon as a string-defaulted setting, so the fixture below is the wrong state',
        );
    }

    public function test_the_admin_forms_own_line_renders_rather_than_raising_when_the_setting_has_no_row(): void
    {
        $line = $this->adminFormsLine();

        $rendered = Blade::render($line, ['businessSetting' => ['fav_icon' => '']]);

        $this->assertStringContainsString(
            'upload-file-textbox',
            $rendered,
            'the admin form line rendered into something unrecognisable, so this case proved nothing: ' . trim($rendered),
        );
        $this->assertStringNotContainsString(
            'd-none',
            $rendered,
            'the admin form hid its upload box on an install with no favicon, which is the one install that needs the box',
        );
    }

    public function test_the_admin_form_still_hides_its_upload_box_when_the_favicon_is_there(): void
    {
        $rendered = Blade::render($this->adminFormsLine(), [
            'businessSetting' => ['fav_icon' => ['path' => 'company/favicon.png']],
        ]);

        $this->assertStringContainsString(
            'd-none',
            $rendered,
            'the admin form no longer hides its upload box for an install that has a favicon, so the guard swallowed the feature',
        );
    }

    /** The admin form's one line that indexes the path outside a guard, taken out of the real file. */
    private function adminFormsLine(): string
    {
        $path = resource_path(self::ADMIN_FORM);

        $this->assertFileExists($path, self::ADMIN_FORM . ' is what this case renders, and it is no longer in the tree');

        $lines = array_values(array_filter(
            file($path) ?: [],
            static fn(string $line): bool => str_contains($line, "\$businessSetting['fav_icon']['path']")
                && str_contains($line, 'd-none'),
        ));

        $this->assertCount(1, $lines, self::ADMIN_FORM . ' no longer holds exactly one d-none line reading the favicon path');

        return $lines[0];
    }
}
