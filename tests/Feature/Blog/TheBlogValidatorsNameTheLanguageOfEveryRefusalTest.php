<?php

namespace Tests\Feature\Blog;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Blog\app\Http\Requests\BlogAddRequest;
use Modules\Blog\app\Http\Requests\BlogCategoryAddRequest;
use Modules\Blog\app\Http\Requests\BlogCategoryUpdateRequest;
use Modules\Blog\app\Http\Requests\BlogUpdateRequest;
use Modules\Blog\app\Traits\BlogLocalePayloadTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use ReflectionMethod;
use Tests\TestCase;

/**
 * THE FOUR BLOG VALIDATORS THAT NAME A LANGUAGE IN EVERY REFUSAL THEY MAKE.
 *
 * Each of the four carried the same nine-line `getLanguageName()` -- byte for byte, md5
 * a3d53fd4268612555e2b06fd162b5ac1 on every copy -- and each walked `getWebConfig('language')` with nothing
 * asking what that is. The four copies are now one, in `BlogLocalePayloadTrait`, and this file follows the declaration
 * rather than counting reads per class: a guard that counts in four files is a guard that goes red when the four become
 * one, which is the opposite of what it is for. The setting is null when its `business_settings` row is not there, and `shapeWebConfigValue()` hands
 * back the RAW STRING for a row it cannot decode, so a malformed one reaches the same loop as a word. `foreach (null)` and
 * `foreach ('english')` both raise, and this application's handler turns either into an ErrorException.
 *
 * WHERE THAT LANDS IS THE REFUSAL PATH. `messages()` is read when validation has already failed, so on an install whose
 * language row is missing the author does not see "the title is required" -- they get a 500, and the post they typed is
 * gone. A validator that breaks only when it is refusing is the hardest kind to notice, because every well-formed
 * submission goes through.
 *
 * THE GUARD IS NOT NEW CODE. `webConfigList(name: ...)` was written for exactly this and its docblock says so: it is
 * `is_array($value) ? $value : []` over the same accessor, so a missing row is a shorter list and a raw string is no list
 * at all. The global `getLanguageName()` helper in `app/Utils/language.php` already reads the setting that way, which is
 * what shows these four as the copies that were left behind rather than a decision.
 *
 * WHAT IS NOT ASSERTED HERE: `messages()` itself is driven on the two blog requests and not on the two category ones.
 * The category messages ask for `The_name_in_english_is_required`, which has no English text yet, so rendering it would
 * have this test invent a translation key -- and a key invented by a test is indistinguishable from one a feature added.
 * That gap predates this change and its wording is not this test's to choose, so the category pair is driven through
 * `getLanguageName()`, which is where the whole defect is, and no further.
 */
class TheBlogValidatorsNameTheLanguageOfEveryRefusalTest extends TestCase
{
    /** @var list<class-string> */
    private const REQUESTS = [
        BlogAddRequest::class,
        BlogUpdateRequest::class,
        BlogCategoryAddRequest::class,
        BlogCategoryUpdateRequest::class,
    ];

    /** The two whose message keys have English text, so driving them invents nothing. */
    private const RENDERABLE = [
        BlogAddRequest::class,
        BlogUpdateRequest::class,
    ];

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

    // ---- the guard, as a census over the four copies ---------------------------------------------------------------

    public function test_no_copy_walks_the_language_setting_without_asking_what_it_is(): void
    {
        $bare = [];

        foreach (self::everyFileThatCouldRead() as $label => $lines) {
            foreach ($lines as $number => $line) {
                if (preg_match("/getWebConfig\(\s*(name:\s*)?'language'\s*\)/", $line)) {
                    $bare[] = $label . ':' . $number . '  ' . trim($line);
                }
            }
        }

        $this->assertSame(
            [],
            $bare,
            "these walk the language setting through the accessor that answers null for a missing row, and a raw string for a"
            . " row that is not JSON -- `webConfigList(name: 'language')` is the same read as a list:\n  "
            . implode("\n  ", $bare),
        );
    }

    public function test_the_language_name_is_declared_once_for_all_four(): void
    {
        // `getDeclaringClass()` is no use here: PHP flattens a trait's methods onto the class that uses them, so it
        // answers the request itself whether the body lives in the request or in the trait. The FILE is what moves.
        $theTrait = (string) (new ReflectionClass(BlogLocalePayloadTrait::class))->getFileName();

        $declaring = [];
        foreach (self::REQUESTS as $class) {
            $declaring[self::shortName($class)] = (string) (new ReflectionMethod($class, 'getLanguageName'))->getFileName();
        }

        $this->assertSame(
            array_fill_keys(array_map(static fn (string $class) => self::shortName($class), self::REQUESTS), $theTrait),
            $declaring,
            'the four requests no longer answer `getLanguageName()` out of one declaration. Four byte-identical copies is'
            . ' what this file was written over: each had to be found and guarded separately, and a fifth request would'
            . ' have needed a fifth.',
        );

        $ownCopies = [];
        foreach (self::REQUESTS as $class) {
            foreach (self::linesOf($class) as $number => $line) {
                if (str_contains($line, 'function getLanguageName')) {
                    $ownCopies[] = self::shortName($class) . ':' . $number;
                }
            }
        }

        $this->assertSame(
            [],
            $ownCopies,
            "these declare a copy of their own again, beside the trait's:\n  " . implode("\n  ", $ownCopies),
        );
    }

    public function test_the_one_declaration_still_reads_the_language_setting(): void
    {
        $reads = 0;

        foreach (self::linesOfFile(self::whereTheLanguageNameIsDeclared()) as $line) {
            $reads += preg_match_all("/(getWebConfig|webConfigList)\(\s*(name:\s*)?'language'\s*\)/", $line);
        }

        $this->assertSame(
            1,
            $reads,
            'the one `getLanguageName()` no longer reads the language setting once. A read that is RENAMED rather than'
            . ' guarded is not a guarded read, it is no read at all, so the count is what makes one a failure.',
        );
    }

    // ---- what each copy answers, in the three states its row can be in ---------------------------------------------

    #[DataProvider('everyRequest')]
    public function test_the_language_name_is_answered_when_the_row_is_not_there(string $class): void
    {
        $this->assertSame(
            'english',
            $this->requestOf($class)->getLanguageName(code: 'en'),
            self::shortName($class) . ' could not name a language on an install whose language row is not there',
        );
    }

    #[DataProvider('everyRequest')]
    public function test_the_language_name_is_answered_when_the_row_is_not_json(string $class): void
    {
        // `shapeWebConfigValue()` falls back to `$data['value']` when json_decode answers null, so this is the shape a row
        // holding a plain word actually reaches the reader as.
        $this->theLanguageRowHolds('english');

        $this->assertSame(
            'english',
            $this->requestOf($class)->getLanguageName(code: 'en'),
            self::shortName($class) . ' could not name a language when the stored row is not a list',
        );
    }

    #[DataProvider('everyRequest')]
    public function test_a_configured_language_is_still_named_by_the_list_and_not_by_its_code(string $class): void
    {
        $this->theLanguageRowHolds([
            ['id' => 1, 'name' => 'english', 'code' => 'en', 'status' => 1],
            ['id' => 2, 'name' => 'arabic', 'code' => 'ar', 'status' => 1],
        ]);

        $this->assertSame(
            'arabic',
            $this->requestOf($class)->getLanguageName(code: 'ar'),
            self::shortName($class) . ' stopped reading the name out of the configured list, so a guard that answers an'
            . ' empty list would pass every other case here',
        );
    }

    // ---- the path the defect is actually on ------------------------------------------------------------------------

    #[DataProvider('everyRenderableRequest')]
    public function test_the_refusal_messages_are_built_when_the_row_is_not_there(string $class): void
    {
        $messages = $this->requestOf($class, ['lang' => ['en' => 1]])->messages();

        $this->assertArrayHasKey(
            'title.en.required',
            $messages,
            self::shortName($class) . ' built no message for a missing title on an install with no language row, which is'
            . ' the request an author who left the title empty makes',
        );
    }

    #[DataProvider('everyRenderableRequest')]
    public function test_the_refusal_messages_are_built_when_the_row_is_not_json(string $class): void
    {
        $this->theLanguageRowHolds('english');

        $this->assertArrayHasKey(
            'title.en.required',
            $this->requestOf($class, ['lang' => ['en' => 1]])->messages(),
            self::shortName($class) . ' built no message for a missing title when the stored language row is not a list',
        );
    }

    public static function everyRequest(): array
    {
        return array_combine(
            array_map(static fn (string $class): string => self::shortName($class), self::REQUESTS),
            array_map(static fn (string $class): array => [$class], self::REQUESTS),
        );
    }

    public static function everyRenderableRequest(): array
    {
        return array_combine(
            array_map(static fn (string $class): string => self::shortName($class), self::RENDERABLE),
            array_map(static fn (string $class): array => [$class], self::RENDERABLE),
        );
    }

    /** @param array<string, mixed> $input */
    private function requestOf(string $class, array $input = []): object
    {
        return $class::create('/', 'POST', $input);
    }

    private function theLanguageRowHolds(array|string $value): void
    {
        DB::table('business_settings')->updateOrInsert(
            ['type' => 'language'],
            ['value' => is_string($value) ? $value : json_encode($value), 'updated_at' => now()],
        );
        Cache::flush();
    }

    /** @return array<int, string> the file's lines, numbered from one */
    private static function linesOf(string $class): array
    {
        return self::linesOfFile((string) (new ReflectionClass($class))->getFileName());
    }

    private static function linesOfFile(string $file): array
    {
        return array_combine(
            range(1, count($lines = file($file))),
            $lines,
        );
    }

    /** The file that declares `getLanguageName()`, wherever the four now inherit it from. */
    private static function whereTheLanguageNameIsDeclared(): string
    {
        return (string) (new ReflectionMethod(BlogAddRequest::class, 'getLanguageName'))->getFileName();
    }

    /**
     * Every file that could hold the unguarded read, keyed by what to call it in a failure.
     *
     * The four request files AND whatever file the method they share is declared in, because moving the read is not
     * guarding it and this census has to follow it wherever it goes.
     *
     * @return array<string, array<int, string>>
     */
    private static function everyFileThatCouldRead(): array
    {
        $files = [];
        foreach (self::REQUESTS as $class) {
            $files[self::shortName($class)] = self::linesOf($class);
        }

        $declaration = self::whereTheLanguageNameIsDeclared();
        $files[basename($declaration, '.php')] = self::linesOfFile($declaration);

        return $files;
    }

    private static function shortName(string $class): string
    {
        return substr($class, (int) strrpos($class, '\\') + 1);
    }
}
