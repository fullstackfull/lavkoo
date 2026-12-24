<?php

namespace Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;

/**
 * How many rows one page holds is read from `business_settings` in ONE place, and every screen asks that place.
 *
 * Measured 2026-12-14, starting from card #245, which fixed three seller API lists that handed `getWebConfig(name:
 * 'pagination_limit')` straight to a paging parameter and built `PagedList::sizeOrTheShopsDefault()` to own the answer. The
 * census that card never took found the same line in another **68** places, in four shapes, each failing differently on a
 * shop whose `pagination_limit` row has never been written -- which is every installation until an operator opens Business
 * Settings and saves the page, because nothing seeds it:
 *
 * | shape | sites | what the absent setting did |
 * | --- | --- | --- |
 * | `dataLimit: getWebConfig(name: 'pagination_limit')` and its positional twin | 61 | handed `null` to `int\|string
 *   $dataLimit`, which is not nullable: a TypeError, so a 500. Both panels' product pages were among them |
 * | `->paginate(getWebConfig(name: 'pagination_limit'))` | 5 | Eloquent reads `?int $perPage = null` as "use the model's
 *   own", so the list silently answered 15 rows instead of the shop's size -- no refusal, no error, a different page |
 * | `->paginate(perPage: getWebConfig(...))` in the blog's category list | 1 | the same silent 15 |
 * | `(int)(getWebConfig(...) ? getWebConfig(...) : 20)` | 1 | floored at TWENTY, while the read three lines BELOW it in the
 *   same method of the same controller floored at nothing at all, and read the setting a second time to do it |
 *
 * A second reader, `Helpers::pagination_limit()`, queried `business_settings` directly and floored at a 25 written into its
 * own body. Its answer was right, so its twelve `->paginate()` callers were never broken -- but it meant the application
 * held three different answers to one question, two of which disagreed with the third. It now delegates, so the setting is
 * read in one place and the floor is written in one place.
 *
 * The reader here walks PHP TOKENS rather than lines, so a mention inside a comment or a docblock is not a read -- this
 * file's own prose names the call several times, and `PagedList`'s docblock names it too. It reads its own reader first
 * ({@see self::test_the_reader_finds_a_read_in_each_shape_the_tree_held()}): a census whose reader has gone blind reads as
 * green.
 */
class EveryPageSizeComesFromTheOneOwnerTest extends TestCase
{
    /** The setting, by the name `business_settings.type` holds it under. */
    private const THE_SETTING = 'pagination_limit';

    /**
     * The same setting, by the name `WebConfigKey` holds it under: `WebConfigKey::PAGINATION_LIMIT`.
     *
     * Every read this census missed was written this way. The reader matched the first argument only as a quoted literal,
     * and the four shapes its own self-check listed were all quoted literals too, so the self-check was blind in exactly the
     * same way as the reader.
     *
     * A word of this spelling inside the call's brackets is a read whether it is reached through a class or stands as a
     * global constant: being the argument is what makes it one, and a reader that insisted on the double colon would be
     * blind to the bare form in the same way it was blind to this one. Outside a call of `getWebConfig()` the word is not
     * read at all, which is what keeps `WebConfigKey`'s own declaration of it from counting.
     */
    private const THE_SETTINGS_CONSTANT = 'PAGINATION_LIMIT';

    /**
     * The two files that may read it, and why each one may.
     *
     * `PagedList` is the owner: it reads the setting, casts it, and answers `DEFAULT_DATA_LIMIT` where the row is absent or
     * holds a figure that is not a page. `BusinessSettingsController::getPaginationView` reads it to SHOW an operator the
     * figure currently stored in the box they are about to edit, which is not a paging decision at all.
     */
    private const THE_FILES_THAT_MAY_READ_IT = [
        'app/Enums/PagedList.php',
        'app/Http/Controllers/Admin/Settings/BusinessSettingsController.php',
    ];

    private function repositoryRoot(): string
    {
        return dirname(__DIR__, 3);
    }

    /**
     * Every `getWebConfig()` call in this source whose first argument is the setting, by line.
     *
     * @return array<int, int>
     */
    private function readsOfTheSetting(string $source): array
    {
        $tokens = token_get_all($source);
        $lines = [];

        foreach ($tokens as $index => $token) {
            if (!is_array($token) || $token[0] !== T_STRING || $token[1] !== 'getWebConfig') {
                continue;
            }

            $depth = 0;
            $open = false;

            for ($i = $index + 1, $count = count($tokens); $i < $count; $i++) {
                $next = $tokens[$i];

                if ($next === '(') {
                    $depth++;
                    $open = true;
                    continue;
                }

                if ($next === ')') {
                    $depth--;
                    if ($depth === 0) {
                        break;
                    }
                    continue;
                }

                if (!$open) {
                    // Anything but whitespace between the name and its bracket means this is not a call of it.
                    if (is_array($next) && in_array($next[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                        continue;
                    }
                    break;
                }

                if (is_array($next) && $next[0] === T_CONSTANT_ENCAPSED_STRING && trim($next[1], "'\"") === self::THE_SETTING) {
                    $lines[] = $token[2];
                    break;
                }

                if (is_array($next) && $next[0] === T_STRING && $next[1] === self::THE_SETTINGS_CONSTANT) {
                    $lines[] = $token[2];
                    break;
                }
            }
        }

        return $lines;
    }

    /**
     * A file's PHP, with a Blade template's expressions turned into statements first.
     *
     * `token_get_all()` reads a `.blade.php` file as one lump of `T_INLINE_HTML`, because `{{ ... }}` is not PHP, so a read
     * inside a Blade expression was invisible to this census however widely it walked. Comments go first, so a call named in
     * `{{-- ... --}}` does not become a statement; then `{{ }}`, `{!! !!}` and `@php`/`@endphp` become PHP tags.
     */
    private function asPhp(string $source, string $file): string
    {
        if (!str_ends_with($file, '.blade.php')) {
            return $source;
        }

        $source = (string) preg_replace('/\{\{--.*?--\}\}/s', '', $source);
        $source = (string) preg_replace('/\{!!(.*?)!!\}/s', '<?php $1; ?>', $source);
        $source = (string) preg_replace('/\{\{(.*?)\}\}/s', '<?php $1; ?>', $source);
        $source = str_replace(['@php', '@endphp'], ['<?php', '?>'], $source);

        return $source;
    }

    /**
     * Every file that could hold a read, by repository-relative path.
     *
     * `resources/views` and `resources/themes` are walked as well as `app` and `Modules`, because a screen reads the setting
     * from a Blade template as readily as from a controller, and one did. `resources/lang` is not: it holds the refusal
     * sentences about the field, which name it and call nothing.
     *
     * @return array<int, string>
     */
    private function everyPhpFile(): array
    {
        $found = [];

        foreach (['app', 'Modules', 'resources/views', 'resources/themes'] as $directory) {
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($this->repositoryRoot() . '/' . $directory, \FilesystemIterator::SKIP_DOTS),
            );

            foreach ($iterator as $file) {
                if ($file->isFile() && $file->getExtension() === 'php') {
                    $found[] = str_replace($this->repositoryRoot() . '/', '', $file->getPathname());
                }
            }
        }

        sort($found);

        return $found;
    }

    public function test_only_the_owner_and_the_screen_that_stores_it_read_the_shops_page_size(): void
    {
        $readers = [];

        foreach ($this->everyPhpFile() as $file) {
            $lines = $this->readsOfTheSetting(
                $this->asPhp((string) file_get_contents($this->repositoryRoot() . '/' . $file), $file),
            );

            if ($lines !== []) {
                $readers[$file] = $lines;
            }
        }

        $strangers = array_diff_key($readers, array_flip(self::THE_FILES_THAT_MAY_READ_IT));

        $this->assertSame(
            [],
            $strangers,
            "these files read `pagination_limit` themselves instead of asking PagedList::sizeOrTheShopsDefault():\n" .
            implode("\n", array_map(
                static fn (string $file, array $lines): string => "  {$file}:" . implode(',', $lines),
                array_keys($strangers),
                $strangers,
            )),
        );

        $this->assertSame(
            self::THE_FILES_THAT_MAY_READ_IT,
            array_keys($readers),
            'one of the two files that may read the setting has stopped reading it, so this census now proves less than it says',
        );
    }

    /** The owner answers with no argument at all, which is what a site that names no size of its own asks. */
    public function test_the_owner_can_be_asked_without_naming_a_size(): void
    {
        $source = (string) file_get_contents($this->repositoryRoot() . '/app/Enums/PagedList.php');

        $this->assertStringContainsString(
            'public static function sizeOrTheShopsDefault(mixed $asked = null): int',
            $source,
            'the owner no longer answers a caller that names no size, so the 68 sites that name none cannot ask it',
        );
    }

    /**
     * The second reader delegates rather than querying `business_settings` and writing its own floor.
     *
     * Its twelve callers are left asking by the name they already ask by; only the answer moved.
     */
    public function test_the_reports_page_size_helper_asks_the_owner(): void
    {
        $source = (string) file_get_contents($this->repositoryRoot() . '/app/Utils/Helpers.php');
        $start = strpos($source, 'public static function pagination_limit(');
        $this->assertNotFalse($start, 'Helpers::pagination_limit() has been renamed or removed, and twelve callers ask for it by name');

        $body = substr($source, $start, (int) strpos($source, 'public static function ', $start + 1) - $start);

        $this->assertStringContainsString('PagedList::sizeOrTheShopsDefault()', $body, 'the second reader no longer asks the owner');
        $this->assertStringNotContainsString('BusinessSetting::', $body, 'the second reader queries business_settings again');
        $this->assertStringNotContainsString('25', $body, 'the second reader writes a floor of its own again, beside the owner\'s');
    }

    /** Every file that asks the owner imports it, so no mechanical edit leaves a call that cannot resolve. */
    public function test_every_file_that_asks_the_owner_imports_it(): void
    {
        $missing = [];

        foreach ($this->everyPhpFile() as $file) {
            if ($file === 'app/Enums/PagedList.php' || str_ends_with($file, '.blade.php')) {
                continue;
            }

            $source = (string) file_get_contents($this->repositoryRoot() . '/' . $file);

            if (str_contains($source, 'PagedList::sizeOrTheShopsDefault')
                && preg_match('/^use App\\\\Enums\\\\PagedList;$/m', $source) !== 1) {
                $missing[] = $file;
            }
        }

        $this->assertSame([], $missing, 'these files call PagedList without importing it: ' . implode(', ', $missing));
    }

    /**
     * The reader's own check: it finds a read in each of the four shapes the tree held, and is not fooled by prose.
     *
     * Written as source rather than as a list of files so it keeps checking the reader after the tree has none of them left.
     */
    public function test_the_reader_finds_a_read_in_each_shape_the_tree_held(): void
    {
        $shapes = [
            'the named argument' => "<?php \$a = f(dataLimit: getWebConfig(name: 'pagination_limit'));",
            'the positional argument' => "<?php \$a = f(dataLimit: getWebConfig('pagination_limit'));",
            'inside paginate' => "<?php \$a = \$q->paginate(getWebConfig(name: 'pagination_limit'));",
            'the ternary floor' => "<?php \$a = (int)(getWebConfig(name: 'pagination_limit') ? getWebConfig(name: 'pagination_limit') : 20);",
            'the named class constant' => '<?php $a = f(dataLimit: getWebConfig(name: WebConfigKey::PAGINATION_LIMIT));',
            'the positional class constant' => '<?php $a = f(dataLimit: getWebConfig(WebConfigKey::PAGINATION_LIMIT));',
            'the constant with no class at all' => '<?php $a = f(dataLimit: getWebConfig(PAGINATION_LIMIT));',
        ];

        foreach ($shapes as $name => $source) {
            $this->assertNotSame([], $this->readsOfTheSetting($source), "the reader no longer sees {$name}");
        }

        $this->assertCount(2, $this->readsOfTheSetting($shapes['the ternary floor']), 'the reader counts a doubled read once');

        $blind = [
            'a line comment' => "<?php // getWebConfig(name: 'pagination_limit') is what this used to do\n\$a = 1;",
            'a docblock' => "<?php /** Was `getWebConfig(name: 'pagination_limit')`. */\n\$a = 1;",
            'another setting' => "<?php \$a = getWebConfig(name: 'pagination_type');",
            'the name without a call' => "<?php \$a = ['pagination_limit' => 25];",
            'the constant declared rather than read' => "<?php class K { const PAGINATION_LIMIT = 'pagination_limit'; }",
            'the constant of another setting' => '<?php $a = getWebConfig(WebConfigKey::PAGINATION_TYPE);',
        ];

        foreach ($blind as $name => $source) {
            $this->assertSame([], $this->readsOfTheSetting($source), "the reader reads {$name} as a read of the setting");
        }
    }

    /**
     * A read inside a Blade expression is seen, and one inside a Blade comment is not.
     *
     * `token_get_all()` reads a template as one lump of inline HTML, so before this the reader could walk
     * `resources/views` all day and see nothing. The template this found -- the translation screen's `data-page-length`
     * attribute -- wrote the setting as the quoted literal the reader had always matched; only the file it was in was
     * out of reach.
     */
    public function test_the_reader_sees_a_read_inside_a_blade_expression(): void
    {
        $seen = [
            'an echo' => "<span data-page-length=\"{{ getWebConfig(name:'pagination_limit') }}\"></span>",
            'an unescaped echo' => '<span>{!! getWebConfig(name: WebConfigKey::PAGINATION_LIMIT) !!}</span>',
            'a php block' => "@php \$size = getWebConfig(name: 'pagination_limit'); @endphp",
        ];

        foreach ($seen as $name => $source) {
            $this->assertNotSame(
                [],
                $this->readsOfTheSetting($this->asPhp($source, 'x.blade.php')),
                "the reader no longer sees {$name} in a template",
            );
        }

        $this->assertSame(
            [],
            $this->readsOfTheSetting($this->asPhp("{{-- getWebConfig(name:'pagination_limit') is what this used to do --}}", 'x.blade.php')),
            'the reader reads a Blade comment as a read of the setting',
        );

        $this->assertSame(
            "<span data-page-length=\"{{ getWebConfig(name:'pagination_limit') }}\"></span>",
            $this->asPhp("<span data-page-length=\"{{ getWebConfig(name:'pagination_limit') }}\"></span>", 'Controller.php'),
            'a file that is not a template is rewritten before it is read',
        );
    }
}
