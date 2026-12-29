<?php

namespace Tests\Feature\Storefront;

use Illuminate\Support\Facades\Blade;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * THE TWO SETTINGS THE STOREFRONT HEADER COUNTS AND ITERATES, EITHER OF WHICH CAN BE NULL.
 *
 * Both themes' headers are in the shell of every page, so a raise in either is a 500 on the whole storefront rather than a
 * missing menu. Each reads a `$web_config` entry the provider can leave null, and neither read asks.
 *
 * `language` IS NULL WHEN ITS ROW IS NOT THERE. `AppServiceProvider` builds it `'language' => getWebConfig(name:
 * 'language')` with no default, and `getWebConfig()` ends `$config = isset($data) ? shapeWebConfigValue($name, $data) :
 * null`. `foreach (null as ...)` raises, which this application's handler turns into an ErrorException. There is a SECOND
 * failure mode on the same lines: `shapeWebConfigValue()` json_decodes the value and, when that answers null, falls back to
 * `$data['value']` -- THE RAW STRING -- so a row holding something that is not JSON makes these lines iterate a string.
 * Both are covered below, because a guard that closed only the null would leave the other standing.
 *
 * `publishing_houses_header` IS NULL BY A MISSING TABLE, which is a different mechanism from everything this family has
 * held so far. The provider sets it `$hasPublishingHouses ? Cache::remember(...) : null`, and `$hasPublishingHouses` is
 * `Schema::hasTable('publishing_houses')` -- the SCHEMA. The branch that reads it is guarded by
 * `$web_config['digital_product_setting']`, which is `getWebConfig(name: 'digital_product')` -- a BUSINESS SETTING. The two
 * are independent, so an install with digital products switched on and that table absent reaches `count(null)`, and on PHP
 * 8 that is a TypeError, not the warning the `foreach` behind it raises. The header holds FOUR reads of this key and the
 * one at line 503 is already guarded by `is_array(...) && isset(...)`, which is what shows the other three were an
 * oversight rather than a decision.
 *
 * WHAT IS RENDERED HERE is each of those lines ITSELF, lifted out of the real file by the read's own text. Three of them
 * are Blade directives that cannot compile alone -- an `@if` and an `@elseif` need an `@endif`, a `@foreach` needs an
 * `@endforeach` -- so each is wrapped in the least Blade that makes it compile, and the `@elseif` is preceded by an
 * `@if(false)` so its own expression is the one evaluated. The wrapper's body is a marker this case supplies, because the
 * real bodies read rows this case has no business standing up. What is under test is the subject expression, not the menu.
 *
 * Each line is rendered BOTH ways and the two outputs are required to DIFFER, so a guard that silenced the raise by
 * emptying the menu on an install that HAS languages or publishing houses fails here too.
 */
final class TheHeaderIteratesTwoSettingsThatMayBeNullTest extends TestCase
{
    /**
     * How many times each file COUNTS OR ITERATES each key. Paths are relative to `resources/`.
     *
     * The default header takes its languages out of the setting ONCE, in the `array_filter()` at its head, and draws its lists of them from what is left.
     *
     * The default header reads `publishing_houses_header` four times and only THREE are counted here, because the fourth
     * (line 503) is neither a `count()` nor a `foreach` subject -- it is the `is_array(...) && isset(...) ? ... : ...` that
     * reads one element, which raises nothing on null and needs no guard. Only a subject can raise.
     */
    private const READS = [
        'themes/default/layouts/front-end/partials/_header.blade.php' => ['language' => 1, 'publishing_houses_header' => 3],
        'themes/default/auction/layouts/partials/_header.blade.php' => ['language' => 2, 'publishing_houses_header' => 0],
    ];

    /**
     * What a configured install hands each key, as CANDIDATES rather than one value.
     *
     * The three publishing-house lines are branches of ONE another -- 502 is the `== 1` arm, 509 and 516 are the `> 1` arm
     * -- so no single list can make all three render, and a case that demanded one would be asserting that a branch fires
     * for a shop its condition excludes. Each line is required to render for SOME configured value, which is the property
     * that catches a guard that silenced the raise by hard-coding an empty list.
     *
     * The publishing-house candidates are COLLECTIONS, not arrays, because a collection is what reaches the view:
     * `ProductManager::getPublishingHouseList()` ends `->get()->sortByDesc(...)` and hands back the Eloquent collection
     * whatever its `$type`. That is also why the three publishing-house reads are guarded with `??` while the four language
     * reads are guarded with `is_array()`. `is_array()` is FALSE for every real publishing-house list, so the guard that is
     * right for a decoded JSON array would empty this menu on every install that HAS publishing houses; and `??` alone is
     * not enough for the languages, whose row can reach the view as a raw string.
     *
     * @return list<mixed>
     */
    private static function configured(string $key): array
    {
        return match ($key) {
            'language' => [
                [['code' => 'en', 'name' => 'english', 'status' => 1], ['code' => 'ar', 'name' => 'arabic', 'status' => 1]],
            ],
            'publishing_houses_header' => [
                collect([['id' => 7, 'name' => 'A House']]),
                collect([['id' => 7, 'name' => 'A House'], ['id' => 8, 'name' => 'Another House']]),
            ],
        };
    }

    // ---- the provider still hands over what this case renders ----------------------------------------------------------

    public function test_the_provider_still_leaves_the_language_setting_without_a_default(): void
    {
        $provider = (string) file_get_contents(app_path('Providers/AppServiceProvider.php'));

        $this->assertStringContainsString(
            "'language' => getWebConfig(name: 'language')",
            $provider,
            'the language setting is no longer read without a default, so the null fixture below is the wrong state',
        );
    }

    public function test_the_publishing_houses_header_is_still_null_when_its_table_is_absent(): void
    {
        $provider = (string) file_get_contents(app_path('Providers/AppServiceProvider.php'));

        $this->assertStringContainsString(
            "Schema::hasTable('publishing_houses')",
            $provider,
            'the publishing-houses entry is no longer keyed to the schema, so the mechanism this case rests on has changed',
        );
        $this->assertMatchesRegularExpression(
            '/\$headerPublishingHouses = \$hasPublishingHouses \? Cache::remember\(.*\) : null;/s',
            $provider,
            'the publishing-houses entry no longer falls back to null when its table is absent',
        );
    }

    // ---- the census ---------------------------------------------------------------------------------------------------

    public function test_every_count_and_foreach_of_either_setting_guards_it(): void
    {
        $bare = [];

        foreach (self::everyRead() as $read) {
            if (!$read['guarded']) {
                $bare[] = $read['file'] . ':' . $read['line'] . '  ' . trim($read['what']);
            }
        }

        $this->assertSame(
            [],
            $bare,
            "these count() and foreach() subjects can be null -- `language` when its row is absent, `publishing_houses_header`"
            . " when its table is -- and count(null) is a TypeError, not a warning:\n  " . implode("\n  ", $bare),
        );
    }

    public function test_the_census_still_finds_every_read_of_either_setting(): void
    {
        $found = [];

        foreach (self::everyRead() as $read) {
            $found[$read['file']][$read['key']] = ($found[$read['file']][$read['key']] ?? 0) + 1;
        }

        foreach (self::READS as $file => $expected) {
            foreach ($expected as $key => $count) {
                $this->assertSame(
                    $count,
                    $found[$file][$key] ?? 0,
                    "{$file} no longer counts or iterates `{$key}` the number of times this case renders. A read that is"
                    . ' RENAMED rather than guarded is not an unguarded read, it is no read at all, so the counts are what'
                    . ' make one a failure.',
                );
            }
        }
    }

    // ---- every one of those lines, rendered both ways ------------------------------------------------------------------

    #[DataProvider('everyLineThatCountsOrIterates')]
    public function test_each_line_renders_rather_than_raising_whether_the_setting_is_there_or_not(
        string $file,
        int $line,
        string $key,
    ): void {
        $source = $this->compilableLine($file, $line);

        $absent = trim(Blade::render($source, $this->world($key, null)));

        $this->assertSame(
            '',
            $absent,
            "{$file}:{$line} showed a menu for a `{$key}` that is not configured: " . $absent,
        );

        $rendered = [];

        foreach (self::configured($key) as $candidate) {
            $rendered[] = trim(Blade::render($source, $this->world($key, $candidate)));
        }

        $this->assertNotEmpty(
            array_filter($rendered, static fn (string $output): bool => $output !== ''),
            "{$file}:{$line} renders nothing for ANY configured `{$key}`, so its guard swallowed what the line is for rather"
            . ' than guarding it',
        );
    }

    #[DataProvider('everyLineThatIteratesTheLanguages')]
    public function test_a_language_row_that_is_not_json_is_iterated_as_a_string_unless_the_line_asks(
        string $file,
        int $line,
    ): void {
        // `shapeWebConfigValue()` falls back to `$data['value']` when json_decode answers null, so this is the shape a row
        // holding a plain word actually reaches the view as.
        $source = $this->compilableLine($file, $line);

        $rendered = Blade::render($source, $this->world('language', 'english'));

        $this->assertSame(
            '',
            trim($rendered),
            "{$file}:{$line} iterated a language setting that is a plain string rather than a list",
        );
    }

    public static function everyLineThatCountsOrIterates(): array
    {
        $cases = [];

        foreach (self::everyRead() as $read) {
            $cases[$read['key'] . ' at ' . basename($read['file']) . ':' . $read['line']]
                = [$read['file'], $read['line'], $read['key']];
        }

        return $cases;
    }

    public static function everyLineThatIteratesTheLanguages(): array
    {
        $cases = [];

        foreach (self::everyRead() as $read) {
            if ($read['key'] === 'language') {
                $cases[basename($read['file']) . ':' . $read['line']] = [$read['file'], $read['line']];
            }
        }

        return $cases;
    }

    // ---- what the census and the rendered cases both read ----------------------------------------------------------------

    /**
     * Every `count()` or `foreach` whose subject is one of the two keys, with whether a guard stands over it.
     *
     * A read counts as guarded when `??` follows it inside the same brackets, when `is_array(`, `empty(` or `isset(` opens
     * immediately before it, or when the same read is tested earlier in the expression -- the `is_array($x) && isset($x[..])
     * ? ... : ...` of line 503, which is this file's own example of the guard the other three lack.
     *
     * @return list<array{file: string, line: int, key: string, what: string, guarded: bool}>
     */
    private static function everyRead(): array
    {
        $reads = [];

        foreach (array_keys(self::READS) as $file) {
            $lines = file(self::resource($file));

            if ($lines === false) {
                continue;
            }

            foreach ($lines as $index => $text) {
                foreach (['language', 'publishing_houses_header'] as $key) {
                    $read = "\$web_config['{$key}']";
                    $offset = 0;

                    while (($at = strpos($text, $read, $offset)) !== false) {
                        $before = substr($text, 0, $at);
                        $after = substr($text, $at + strlen($read));
                        $offset = $at + strlen($read);

                        // Only the subjects of a count(), an array_filter() or a foreach raise; a plain echo of either key does not. The
                        // class excludes the CLOSING paren alone, not both, because a shape guard is itself a call:
                        // `@foreach((is_array($web_config['language']) ? ...` leaves an unclosed `(` between the directive
                        // and the read, and a census that stopped counting a read the moment it was guarded would report a
                        // FIXED line as no read at all. A closed paren still ends the match, so a read that merely follows
                        // a finished call -- `@foreach($other as $x)` and then this key -- is still not a subject.
                        if (!preg_match('/(count\(|@foreach\s*\(|foreach\s*\(|array_filter\()[^)]*$/', $before)) {
                            continue;
                        }

                        $reads[] = [
                            'file' => $file,
                            'line' => $index + 1,
                            'key' => $key,
                            'what' => $read . substr($after, 0, 20),
                            'guarded' => str_starts_with(ltrim($after), '??')
                                || (bool) preg_match('/\b(is_array|empty|isset)\($/', rtrim($before))
                                || str_contains($before, $read),
                        ];
                    }
                }
            }
        }

        return $reads;
    }

    /** The real line, wrapped in the least Blade that lets it compile on its own. */
    private function compilableLine(string $file, int $line): string
    {
        $path = self::resource($file);

        $this->assertFileExists($path, $file . ' is what this case renders, and it is no longer in the tree');

        $lines = file($path);

        $this->assertIsArray($lines, $file . ' could not be read');
        $this->assertArrayHasKey($line - 1, $lines, $file . " has no line {$line} any more");

        $source = trim($lines[$line - 1]);

        if (str_starts_with($source, '@elseif')) {
            return "@if(false)\n" . $source . "\n[reached]\n@endif";
        }

        if (str_starts_with($source, '@if')) {
            return $source . "\n[reached]\n@endif";
        }

        if (str_starts_with($source, '@php($languages = ')) {
            return $source . "\n@foreach(\$languages as \$language)\n[item]\n@endforeach";
        }

        if (str_starts_with($source, '@foreach')) {
            return $source . "\n[item]\n@endforeach";
        }

        $this->fail($file . ":{$line} is not a directive this case knows how to compile on its own: " . $source);
    }

    /** A `$web_config` holding the value under test, and the switch the publishing-houses branch is behind. */
    private function world(string $key, mixed $value): array
    {
        return [
            'web_config' => [
                $key => $value,
                'digital_product_setting' => 1,
            ],
        ];
    }

    private static function resource(string $file): string
    {
        return dirname(__DIR__, 3) . '/resources/' . $file;
    }
}
