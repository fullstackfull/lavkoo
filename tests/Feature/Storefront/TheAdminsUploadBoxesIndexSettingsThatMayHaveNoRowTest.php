<?php

namespace Tests\Feature\Storefront;

use Illuminate\Support\Facades\Blade;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * THE FIVE UPLOAD BOXES OF THE WEBSITE-SETUP FORM, EACH INDEXING A SETTING WHOSE ROW MAY NOT BE THERE.
 *
 * `WebsiteSetupController::getView()` builds one `$businessSetting` entry per box, each of them
 * `getWebConfig(name: '<row>') ?? ''`. That `?? ''` turns the null a missing `business_settings` row gives into an empty STRING,
 * which moves the failure rather than closing it: on PHP 8 `''['path']` is `TypeError: Cannot access offset of type string on
 * string` -- not the E_WARNING the storefront's own reads of the same settings raise, not catchable by a `??` placed after the
 * index, and a 500 on the one page an administrator opens to upload the image that is missing.
 *
 * The form holds NINETEEN reads of a box's path and FIVE of them indexed the string straight away. The other fourteen show the five
 * were an oversight rather than a decision, because this one form already contains all three guards the application uses:
 * `!empty(...) ? ... : ...` on four of the five preview lines, `isset(...) && ...` on the loader box's own visibility line, and the
 * `?? ''` that `52e528f9` and the two commits before this one put on the storefront's reads of these same settings.
 *
 * The five are not one shape. Four are the `d-none` class that decides whether the upload box is shown at all -- the box an install
 * with no logo needs most -- and the fifth is the `required` attribute of the mobile-logo file input, so an install with no mobile
 * logo raised while rendering the attribute that would have insisted on one. Line 72's is a third shape again, the preview `src`,
 * which is why this case locates its lines by the read itself and not by any one marker.
 *
 * WHAT IS RENDERED HERE is each of those lines ITSELF, lifted out of the real file by the read's own text, once with the `''` the
 * controller actually hands over and once with a path, with the two outputs required to DIFFER. A guard that silenced the crash by
 * hiding the upload box on an unconfigured install, or by insisting on an upload on a configured one, would be a worse bug than the
 * one it closed, and no single marker assertion would catch both: `d-none` and `required` move in opposite directions.
 *
 * The census is what keeps the family shut. It reads every `$businessSetting[<box>]['path']` in the form rather than the five lines
 * below, so a sixth box, or a sixth read in an existing box, is caught here and not by a reader of a 500.
 */
final class TheAdminsUploadBoxesIndexSettingsThatMayHaveNoRowTest extends TestCase
{
    /** The form, relative to `resources/`. */
    private const FORM = 'views/admin-views/business-settings/website-setup.blade.php';

    /** The controller that builds the array the form reads, relative to `app/`. */
    private const CONTROLLER = 'Http/Controllers/Admin/BusinessSettings/WebsiteSetupController.php';

    /** Each box, as the form's array spells it => the `business_settings` row the controller reads for it. */
    private const BOXES = [
        'web_logo' => 'company_web_logo',
        'mob_logo' => 'company_mobile_logo',
        'fav_icon' => 'company_fav_icon',
        'footer_logo' => 'company_footer_logo',
        'loader_gif' => 'loader_gif',
    ];

    /**
     * How many times the form reads each box's path.
     *
     * Without these, a read that is MISSPELT rather than guarded leaves this case silently smaller: the census matches the read by
     * its own text, so `['pathh']` is not an unguarded read, it is no read at all, and the rendered case for that line stops being
     * generated. That was measured by aiming one of the guards at `['pathh']` and watching eighteen cases become seventeen green
     * ones. The counts are what makes a vanished read a failure.
     */
    private const READS = [
        'web_logo' => 2,
        'mob_logo' => 4,
        'fav_icon' => 2,
        'footer_logo' => 2,
        'loader_gif' => 3,
    ];

    /**
     * What a configured install actually hands the form, for the second half of every rendered case.
     *
     * `shapeWebConfigValue()` passes each of these five settings through `storageLink()`, which returns `key`, `path` and `status`
     * together -- never `path` alone. The shape matters here and not only in the favicon case next door, because these lines hand the
     * whole value to `getStorageImages()`, and one of them (line 259, `type: 'backend-placeholder-8-1'`) names a type that is in no
     * placeholder map, so it falls through to the one `return` in `getStorageImages()` that reads `$path['status']` with no `isset`.
     * That fall-through raises nothing in production -- its own `!empty(...['path'])` guard means it is reached only for an image that
     * exists, and a `storageLink()` row with a path always carries a status -- so the misspelt type is recorded here and left alone.
     */
    private const A_CONFIGURED_SETTING = [
        'key' => 'the-image-that-is-there.png',
        'path' => 'company/the-image-that-is-there.png',
        'status' => 200,
    ];

    // ---- the form's array is still the string this case renders ------------------------------------------------------------

    #[DataProvider('everyBox')]
    public function test_the_controller_still_defaults_each_box_to_a_string(string $box, string $row): void
    {
        $controller = (string) file_get_contents(app_path(self::CONTROLLER));

        $this->assertStringContainsString(
            "'{$box}' => getWebConfig(name: '{$row}') ?? ''",
            $controller,
            "the admin form no longer gets its {$box} as a string-defaulted setting, so the fixtures below are the wrong state",
        );
    }

    public static function everyBox(): array
    {
        $cases = [];

        foreach (self::BOXES as $box => $row) {
            $cases[$box] = [$box, $row];
        }

        return $cases;
    }

    // ---- the census ---------------------------------------------------------------------------------------------------------

    public function test_every_read_of_a_boxs_path_in_the_form_guards_the_setting_that_may_have_no_row(): void
    {
        $bare = [];

        foreach (self::everyReadInTheForm() as $read) {
            if (!$read['guarded']) {
                $bare[] = self::FORM . ':' . $read['line'] . "  \$businessSetting['" . $read['box'] . "']['path']";
            }
        }

        $this->assertSame(
            [],
            $bare,
            "these reads index a setting whose `business_settings` row may be absent, where the controller's `?? ''` leaves a string,"
            . " so each is a TypeError rather than a missing image:\n  " . implode("\n  ", $bare),
        );
    }

    public function test_the_census_still_finds_every_read_of_every_box(): void
    {
        $found = array_count_values(array_column(self::everyReadInTheForm(), 'box'));

        ksort($found);
        $expected = self::READS;
        ksort($expected);

        $this->assertSame(
            $expected,
            $found,
            'the form no longer reads each box its path the number of times this case renders, so either a read was added -- and is'
            . ' not covered below -- or one was renamed away, which the census cannot tell from a read that was never there',
        );
    }

    // ---- every one of those lines, rendered both ways ------------------------------------------------------------------------

    #[DataProvider('everyLineThatIndexesABoxsPath')]
    public function test_each_line_renders_rather_than_raising_whether_the_row_is_there_or_not(string $box, int $line): void
    {
        $source = $this->theFormsLine($box, $line);

        $absent = Blade::render($source, ['businessSetting' => [$box => '']]);
        $present = Blade::render($source, ['businessSetting' => [$box => self::A_CONFIGURED_SETTING]]);

        $this->assertNotSame(
            trim($absent),
            trim($present),
            self::FORM . ":{$line} renders the same whether the {$box} row is there or not, so its guard swallowed what the line is"
            . ' for: ' . trim($absent),
        );

        if (str_contains($source, 'd-none')) {
            $this->assertStringNotContainsString(
                'd-none',
                $absent,
                self::FORM . ":{$line} hid the {$box} upload box on an install that has no {$box}, which is the install that needs it",
            );
            $this->assertStringContainsString(
                'd-none',
                $present,
                self::FORM . ":{$line} no longer hides the {$box} upload box on an install that has one",
            );
        }

        if (str_contains($source, "'required'")) {
            $this->assertStringContainsString(
                'required',
                $absent,
                self::FORM . ":{$line} stopped asking for a {$box} on an install that has none",
            );
            $this->assertStringNotContainsString(
                'required',
                $present,
                self::FORM . ":{$line} insists on a {$box} upload on an install that already has one",
            );
        }
    }

    public static function everyLineThatIndexesABoxsPath(): array
    {
        $cases = [];

        foreach (self::everyReadInTheForm() as $read) {
            $cases[$read['box'] . ' at line ' . $read['line']] = [$read['box'], $read['line']];
        }

        return $cases;
    }

    // ---- what the census and the rendered cases both read --------------------------------------------------------------------

    /**
     * Every `$businessSetting[<box>]['path']` in the form, with whether a guard stands over it.
     *
     * Three guards count, and all three are already in this one file: `??` after the read, `empty(`/`isset(` opening immediately
     * before it, and the same read tested earlier in the expression -- the `isset($x['a']['b']) && $x['a']['b']` the loader box's
     * visibility line has always used. None of these lines sits inside a Blade condition that names a box, so the wider forms the
     * storefront census has to carry are not needed here.
     *
     * @return list<array{box: string, line: int, guarded: bool}>
     */
    private static function everyReadInTheForm(): array
    {
        $lines = file(self::formPath());

        if ($lines === false) {
            return [];
        }

        $reads = [];

        foreach ($lines as $index => $text) {
            foreach (array_keys(self::BOXES) as $box) {
                $read = "\$businessSetting['{$box}']['path']";
                $offset = 0;

                while (($at = strpos($text, $read, $offset)) !== false) {
                    $before = substr($text, 0, $at);
                    $after = substr($text, $at + strlen($read));

                    $reads[] = [
                        'box' => $box,
                        'line' => $index + 1,
                        'guarded' => str_starts_with(ltrim($after), '??')
                            || (bool) preg_match('/\b(empty|isset)\($/', rtrim($before))
                            || str_contains($before, $read),
                    ];

                    $offset = $at + strlen($read);
                }
            }
        }

        return $reads;
    }

    /**
     * The form on disk, without asking the container for it: the data providers below run before the application is booted, so
     * `resource_path()` is not available to them.
     */
    private static function formPath(): string
    {
        return dirname(__DIR__, 3) . '/resources/' . self::FORM;
    }

    /** One line of the real form, by the box it reads and the line it is on. */
    private function theFormsLine(string $box, int $line): string
    {
        $path = self::formPath();

        $this->assertFileExists($path, self::FORM . ' is what this case renders, and it is no longer in the tree');

        $lines = file($path);

        $this->assertIsArray($lines, self::FORM . ' could not be read');
        $this->assertArrayHasKey($line - 1, $lines, self::FORM . " has no line {$line} any more");

        $source = $lines[$line - 1];

        $this->assertStringContainsString(
            "\$businessSetting['{$box}']['path']",
            $source,
            self::FORM . ":{$line} no longer reads the {$box} path, so this case is aimed at the wrong line",
        );

        return $source;
    }
}
