<?php

namespace Tests\Feature\Storefront;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * THE LANGUAGE TABS OF EVERY PANEL FORM, EACH INDEXING A SETTING WHOSE ROW MAY NOT BE THERE.
 *
 * Every form in both panels that is filled in once per language -- a product, a category, a brand, an attribute, a flash deal, a
 * featured deal, a blog post, the app-download card -- opens on the first of the languages the shop presents, and reads that list
 * out of the `pnc_language` business setting. Thirty-one sites read it; twenty-eight then index `[0]` or walk the answer.
 *
 * `getWebConfig()` answers NULL for a row an installation has not saved yet, and `pnc_language` is written only by the Languages
 * screen, so a shop that has never opened that screen has no row. `$languages[0]` on null raises E_WARNING -- "Trying to access
 * array offset on value of type null" on PHP 8.2, shortened to "on null" in 8.3, and this repository is tested on both -- which
 * the framework's error handler turns into an ErrorException: a 500 on the first form an administrator opens, and on every one
 * of the twenty-eight.
 *
 * Three shapes were written, and none of them is a guard:
 *   - `?? null` at twenty-two sites, which READS as one and is a no-op: the accessor already answers null.
 *   - no fallback at all at the six blade sites, which also `@foreach` the same null.
 *   - `?? []` with `[0]` at `BrandController:52`, where the fallback does not reach the index: an empty list has no key 0 either,
 *     so that one is "Undefined array key 0" rather than the null read, and a 500 just the same.
 *
 * The reader already exists. `webConfigList()` was added for this family -- its own docblock says it serves every reader that goes
 * through `getWebConfig()`, and names `pnc_language` as the key that keeps bare codes -- and these sites had simply not been
 * pointed at it. What it cannot do is answer the INDEX: `[]` has no key 0. So the first language is read as `[0] ?? ` the shop's own
 * default language, which is what an install with no list should open a form on.
 *
 * The censuses are what keep the family shut: one says no file outside the helper may call the accessor for this key, the other
 * says an index of the list must carry its own fallback. A twenty-ninth form added next month is caught here, not by a reader
 * of a 500.
 */
final class TheLanguageTabsOfEveryFormIndexASettingThatMayHaveNoRowTest extends TestCase
{
    private const SETTING = 'pnc_language';

    /** The one file allowed to call the accessor for this key: the list reader is built on it. */
    private const THE_READER = 'app/Utils/settings.php';

    /**
     * How many reads of the list the scan must still find, so the census cannot go silently empty.
     *
     * Measured on the tree this case was written against. A read that is renamed or misspelt is not a guarded read, it is no read
     * at all, and without this floor the index census would pass by finding nothing to judge.
     */
    private const READS_OF_THE_LIST = 25;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('business_settings', function (Blueprint $table) {
            $table->id();
            $table->string('type')->nullable();
            $table->longText('value')->nullable();
            $table->timestamps();
        });
        Cache::flush();
    }

    private function theShopSavesItsLanguages(array $codes): void
    {
        DB::table('business_settings')->updateOrInsert(
            ['type' => self::SETTING],
            ['value' => json_encode($codes), 'created_at' => now(), 'updated_at' => now()],
        );
        Cache::flush();
    }

    /** @return array{0: int|null, 1: string} the error number and message the expression raised, or [null, ''] */
    private function whatThisRaises(callable $expression): array
    {
        $raised = [null, ''];
        set_error_handler(function (int $number, string $message) use (&$raised): bool {
            $raised = [$number, $message];

            return true;
        });

        try {
            $expression();
        } finally {
            restore_error_handler();
        }

        return $raised;
    }

    // ---- what the installation without the row actually answers ------------------------------------------------------------

    public function test_the_accessor_answers_null_where_the_row_is_not_there(): void
    {
        $this->assertNull(getWebConfig(name: self::SETTING));
    }

    public function test_indexing_that_answer_raises_the_warning_the_framework_turns_into_a_five_hundred(): void
    {
        [$number, $message] = $this->whatThisRaises(function (): void {
            $languages = getWebConfig(name: self::SETTING);
            $languages[0];
        });

        $this->assertSame(E_WARNING, $number);
        $this->assertMatchesRegularExpression('/^Trying to access array offset on (value of type )?null$/', $message);
    }

    public function test_the_fallback_twenty_two_of_them_wrote_changes_nothing(): void
    {
        $languages = getWebConfig(name: self::SETTING) ?? null;

        $this->assertNull($languages, 'the accessor already answers null, so `?? null` is a no-op and not a guard');
    }

    public function test_the_other_fallback_does_not_reach_the_index(): void
    {
        [$number, $message] = $this->whatThisRaises(function (): void {
            $languages = getWebConfig(name: self::SETTING) ?? [];
            $languages[0];
        });

        $this->assertSame(E_WARNING, $number);
        $this->assertStringContainsString('Undefined array key 0', $message);
    }

    public function test_walking_that_answer_is_the_same_five_hundred(): void
    {
        [$number, $message] = $this->whatThisRaises(function (): void {
            foreach (getWebConfig(name: self::SETTING) as $ignored) {
                // the body is never reached: the foreach itself is what raises
            }
        });

        $this->assertSame(E_WARNING, $number);
        $this->assertStringContainsString('foreach()', $message);
    }

    // ---- what the reader these sites now go through answers -------------------------------------------------------------------

    public function test_the_list_reader_answers_an_empty_list_where_the_row_is_not_there(): void
    {
        $this->assertSame([], webConfigList(name: self::SETTING));
    }

    public function test_walking_the_list_readers_answer_raises_nothing(): void
    {
        [$number] = $this->whatThisRaises(function (): void {
            foreach (webConfigList(name: self::SETTING) as $ignored) {
            }
        });

        $this->assertNull($number);
    }

    public function test_the_first_language_of_an_install_with_no_list_is_the_shops_own_default(): void
    {
        $languages = webConfigList(name: self::SETTING);

        [$number] = $this->whatThisRaises(function () use ($languages): void {
            $languages[0] ?? getDefaultLanguage();
        });

        $this->assertNull($number, 'the index must carry its own fallback: an empty list has no key 0 either');
        $this->assertSame(getDefaultLanguage(), $languages[0] ?? getDefaultLanguage());
    }

    public function test_a_shop_that_has_saved_its_languages_still_opens_on_its_own_first_one(): void
    {
        $this->theShopSavesItsLanguages(['sa', 'en']);

        $languages = webConfigList(name: self::SETTING);

        $this->assertSame(['sa', 'en'], $languages);
        $this->assertSame('sa', $languages[0] ?? getDefaultLanguage());
        $this->assertNotSame(getDefaultLanguage(), $languages[0] ?? getDefaultLanguage());
    }

    public function test_a_row_holding_something_that_is_no_list_is_answered_as_an_empty_one(): void
    {
        DB::table('business_settings')->updateOrInsert(
            ['type' => self::SETTING],
            ['value' => 'not json at all', 'created_at' => now(), 'updated_at' => now()],
        );
        Cache::flush();

        $this->assertSame([], webConfigList(name: self::SETTING));
    }

    // ---- the four forms whose language tabs are written in Blade ----------------------------------------------------------

    /**
     * The four templates that read the list themselves, rather than being handed it by a controller.
     *
     * `php -l` cannot read a Blade file, so each is COMPILED here and the compiler's PHP parsed: a malformed `@php(...)` is a
     * fatal on the one page it is in, and these four are the only sites of this family that no lint would have caught.
     *
     * @return list<string>
     */
    private static function theFormsWrittenInBlade(): array
    {
        return [
            'resources/views/admin-views/deal/day-index.blade.php',
            'resources/views/admin-views/deal/day-update.blade.php',
            'resources/views/admin-views/product/view.blade.php',
            'resources/views/vendor-views/product/view.blade.php',
        ];
    }

    public function test_the_four_blade_forms_still_compile_to_php_that_parses(): void
    {
        foreach (self::theFormsWrittenInBlade() as $relative) {
            $compiled = Blade::compileString((string) file_get_contents(dirname(__DIR__, 3) . '/' . $relative));

            token_get_all($compiled, TOKEN_PARSE);
            $this->assertStringContainsString('?? getDefaultLanguage()', $compiled, $relative);
        }
    }

    // ---- the censuses that keep the family shut ---------------------------------------------------------------------------

    /**
     * Every file of the application that could read a setting.
     *
     * One test scans the whole tree rather than one case per file: the tree holds some four thousand of them, and a case each
     * would boot the framework four thousand times for a scan that takes a second once.
     *
     * @return list<string>
     */
    private static function applicationFiles(): array
    {
        $root = dirname(__DIR__, 3);
        $paths = [];

        foreach (['app', 'Modules', 'resources/views', 'resources/themes', 'routes', 'database'] as $tree) {
            if (!is_dir($root . '/' . $tree)) {
                continue;
            }
            $files = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($root . '/' . $tree, \FilesystemIterator::SKIP_DOTS),
            );
            foreach ($files as $file) {
                if (preg_match('/\.php$/', $file->getFilename())) {
                    $paths[] = $file->getPathname();
                }
            }
        }

        sort($paths);

        return $paths;
    }

    public function test_the_scan_still_reads_the_tree_it_is_meant_to(): void
    {
        $files = self::applicationFiles();

        $this->assertGreaterThan(
            3000,
            count($files),
            sprintf('the scan read %d files of the application and the tree holds thousands: it has stopped reading them', count($files)),
        );
    }

    public function test_no_file_but_the_reader_asks_the_accessor_for_this_key(): void
    {
        $root = dirname(__DIR__, 3);
        $offenders = [];

        foreach (self::applicationFiles() as $file) {
            $relative = substr($file, strlen($root) + 1);
            if ($relative === self::THE_READER) {
                continue;
            }

            foreach (file($file, FILE_IGNORE_NEW_LINES) as $number => $line) {
                if (preg_match('#^\s*(\*|//|/\*)#', $line)) {
                    continue;
                }
                if (preg_match('/getWebConfig\s*\(\s*name:\s*[\'"]' . self::SETTING . '[\'"]/', $line)) {
                    $offenders[] = $relative . ':' . ($number + 1) . '  ' . trim($line);
                }
            }
        }

        $this->assertSame(
            [],
            $offenders,
            "this key is read through webConfigList(), which answers a list for a row that is not there:\n" . implode("\n", $offenders),
        );
    }

    public function test_the_reader_itself_is_where_the_accessor_is_asked(): void
    {
        $reader = (string) file_get_contents(dirname(__DIR__, 3) . '/' . self::THE_READER);

        $this->assertStringContainsString(
            'function webConfigList',
            $reader,
            'the one file allowed to call the accessor for this key is the file that holds the list reader',
        );
    }

    public function test_every_index_of_this_list_carries_its_own_fallback(): void
    {
        $root = dirname(__DIR__, 3);
        $offenders = [];
        $reads = 0;

        foreach (self::applicationFiles() as $file) {
            $relative = substr($file, strlen($root) + 1);
            $lines = file($file, FILE_IGNORE_NEW_LINES);

            foreach ($lines as $number => $line) {
                if (!preg_match('/\$(\w+)\s*=\s*[^;]*webConfigList\s*\(\s*name:\s*[\'"]' . self::SETTING . '[\'"]/', $line, $match)) {
                    continue;
                }
                $reads++;

                for ($ahead = $number + 1; $ahead < min(count($lines), $number + 40); $ahead++) {
                    $next = $lines[$ahead];
                    if (preg_match('/^\s*(public|private|protected)\s+function/', $next)) {
                        break;
                    }
                    if (!preg_match('/\$' . $match[1] . '\s*\[\s*0\s*\]/', $next)) {
                        continue;
                    }
                    if (!preg_match('/\$' . $match[1] . '\s*\[\s*0\s*\]\s*\?\?/', $next)) {
                        $offenders[] = $relative . ':' . ($ahead + 1) . '  ' . trim($next);
                    }
                }
            }
        }

        $this->assertSame(
            [],
            $offenders,
            "an empty list has no key 0 either, so the first language must be read as `[0] ?? getDefaultLanguage()`:\n"
                . implode("\n", $offenders),
        );

        // Without this the census is silently empty the day somebody renames the reader.
        $this->assertGreaterThanOrEqual(
            self::READS_OF_THE_LIST,
            $reads,
            sprintf('the scan found %d reads of this list and the tree holds at least %d', $reads, self::READS_OF_THE_LIST),
        );
    }
}
