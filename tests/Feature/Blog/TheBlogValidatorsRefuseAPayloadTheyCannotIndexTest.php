<?php

namespace Tests\Feature\Blog;

use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Schema;
use Modules\Blog\app\Http\Requests\BlogAddRequest;
use Modules\Blog\app\Http\Requests\BlogCategoryAddRequest;
use Modules\Blog\app\Http\Requests\BlogCategoryUpdateRequest;
use Modules\Blog\app\Http\Requests\BlogUpdateRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsBlogSchema;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;
use Throwable;

/**
 * THE FOUR BLOG VALIDATORS, GIVEN A PAYLOAD THAT LEAVES OUT A FIELD THEY INDEX RATHER THAN READ.
 *
 * Each of the four declares the field it needs -- `title => required|array`, `name => required|array` -- and then, before
 * those rules can answer, indexes the payload as though the field were already there:
 *
 *   BlogAddRequest:78 / BlogUpdateRequest:78      $this['title'][array_search('en', $this['lang'])]
 *   BlogCategoryAddRequest:77                     BlogCategory::where('name', $this['name']['en'])
 *   BlogCategoryUpdateRequest:77                  the same, with `where('id', '!=', $this['id'])`
 *   all four, in `messages()`                     foreach (array_keys($this['lang']) as $locale)
 *   the two category `rules()`                    array_combine(array_keys($this['lang']), array_keys($this['lang']))
 *
 * `lang` is validated by no rule in any of the four, and `$this['absent']` is null, so `array_keys(null)` is a TypeError
 * and `null['en']` is "Trying to access array offset on null". This application's handler turns either into a 500. The
 * caller gets no refusal at all -- not the declared one, not any -- for a payload that is simply short of a field.
 *
 * `7adf75df` set `$stopOnFirstFailure = false` on all four, which does NOT help: Laravel runs the after-callbacks
 * whatever the rules found, and `messages()` is read while the refusal is being built, so the 500 lands on the refusal
 * path specifically. That is the same shape as the defect
 * `TheBlogValidatorsNameTheLanguageOfEveryRefusalTest` pins one layer down: a validator that breaks only when it is
 * refusing, which every well-formed submission goes straight past.
 *
 * WHAT THIS TEST FIXES AND WHAT IT DOES NOT. It drives the refusal, not the wording: each case asserts that the caller
 * is answered by `failedValidation()` -- a `HttpResponseException` carrying `errors` -- and that the errors name the
 * field that is missing. The sentences themselves are the reader's, and this test invents none.
 */
class TheBlogValidatorsRefuseAPayloadTheyCannotIndexTest extends TestCase
{
    use BuildsBlogSchema;
    use RestoresLanguageFiles;

    /** @var array<string, class-string> the field each validator declares as required, by request */
    private const REQUIRED_FIELD = [
        BlogAddRequest::class => 'title',
        BlogUpdateRequest::class => 'title',
        BlogCategoryAddRequest::class => 'name',
        BlogCategoryUpdateRequest::class => 'name',
    ];

    private bool $madeBusinessSettings = false;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();

        if (!Schema::hasTable('business_settings')) {
            Schema::create('business_settings', function ($table): void {
                $table->id();
                $table->string('type')->nullable();
                $table->longText('value')->nullable();
                $table->timestamps();
            });
            $this->madeBusinessSettings = true;
        }

        $this->buildBlogSchema();
    }

    protected function tearDown(): void
    {
        $this->dropBlogSchema();

        if ($this->madeBusinessSettings) {
            Schema::dropIfExists('business_settings');
        }

        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    /**
     * `lang` is declared by no rule in any of the four, so a payload that leaves it out has earned no refusal for it.
     * English alone is the answer -- the one locale every rule here treats as required -- and the payload is then judged
     * on its own fields. What it must never be is a 500.
     */
    #[DataProvider('everyRequest')]
    public function test_a_payload_with_no_lang_at_all_is_answered_rather_than_raised(string $class): void
    {
        $field = self::REQUIRED_FIELD[$class];

        $this->assertJudgedOnItsOwnFields(
            $class,
            [$field => ['en' => 'A name no row holds'], 'description' => ['en' => 'Its body.'], 'id' => 1],
            'a payload with no lang',
        );
    }

    #[DataProvider('everyRequest')]
    public function test_a_payload_whose_lang_is_a_word_rather_than_a_list_is_answered_rather_than_raised(string $class): void
    {
        $field = self::REQUIRED_FIELD[$class];

        $this->assertJudgedOnItsOwnFields(
            $class,
            ['lang' => 'en', $field => ['en' => 'A name no row holds'], 'description' => ['en' => 'Its body.'], 'id' => 1],
            'a payload whose lang is a word',
        );
    }

    /** The field each of them declares as `required|array` is the one a short payload must be refused for, by name. */
    #[DataProvider('everyRequest')]
    public function test_a_payload_with_no_required_field_is_refused_by_the_rule_that_declares_it(string $class): void
    {
        $field = self::REQUIRED_FIELD[$class];

        $errors = $this->assertAnswered(
            $class,
            ['lang' => ['en' => 'en'], 'description' => ['en' => 'Its body.'], 'id' => 1],
            "a payload with no {$field}",
        );

        $this->assertNotSame([], $errors, "{$class} accepted a payload with no {$field}");
        $this->assertNotSame(
            [],
            array_filter($errors, static fn (array $error): bool => str_starts_with((string) $error['error_code'], $field)),
            "{$class} refused a payload with no {$field} without naming {$field}: " . json_encode($errors),
        );
    }

    #[DataProvider('everyRequest')]
    public function test_a_well_formed_payload_is_still_accepted(string $class): void
    {
        $field = self::REQUIRED_FIELD[$class];

        if ($class === BlogAddRequest::class) {
            // Its `image` is `required`, which has nothing to do with this change. The two blog requests share the
            // after-callback under test and `BlogUpdateRequest` carries no such rule, so acceptance is driven there.
            $this->expectNotToPerformAssertions();

            return;
        }

        $this->assertSame(
            [],
            $this->assertAnswered(
                $class,
                [
                    'lang' => ['en' => 'en'],
                    $field => ['en' => 'A name no row holds'],
                    'description' => ['en' => 'Its body.'],
                    'id' => 1,
                ],
                'a well-formed payload',
            ),
            "{$class} refused a payload that carries everything it asks for",
        );
    }

    /**
     * The indirection the four were written with, kept.
     *
     * `array_search('en', $this['lang'])` is not a long way of writing `'en'`: the forms post `lang` as a map of
     * locale => locale, where it answers `'en'`, but a caller posting a plain list gets `0` -- and `title`/`name` are
     * keyed to match. A fallback that always read `['en']` would silently read the wrong key for that caller.
     */
    public function test_the_english_value_is_read_from_the_key_lang_gives_it(): void
    {
        $request = BlogUpdateRequest::create('/', 'POST', [
            'lang' => ['en', 'sa'],
            'title' => ['The English title', 'العنوان'],
        ]);

        $this->assertSame('The English title', $request->englishValueOf('title'));
    }

    /** @return array<string, array{class-string}> */
    public static function everyRequest(): array
    {
        $cases = [];
        foreach (array_keys(self::REQUIRED_FIELD) as $class) {
            $cases[substr($class, (int) strrpos($class, '\\') + 1)] = [$class];
        }

        return $cases;
    }

    /**
     * The payload carries everything the rules declare, and a `lang` they do not: it must cost it nothing.
     *
     * `BlogAddRequest` is refused here for its `image`, which these cases say nothing about -- so what is asserted is
     * that no refusal names `lang`, and none names the field the payload does carry.
     *
     * @param class-string $class
     * @param array<string, mixed> $payload
     */
    private function assertJudgedOnItsOwnFields(string $class, array $payload, string $describedAs): void
    {
        $named = array_column($this->assertAnswered($class, $payload, $describedAs), 'error_code');

        $this->assertSame(
            [],
            array_values(array_filter(
                $named,
                fn (string $code): bool => str_starts_with($code, 'lang')
                    || str_starts_with($code, self::REQUIRED_FIELD[$class]),
            )),
            "{$class} refused {$describedAs} for a field it carries, or for a `lang` no rule of its own declares: "
            . implode(', ', $named),
        );
    }

    /**
     * Run the validator and answer its refusals: an empty list when it accepted the payload.
     *
     * Anything other than `failedValidation()`'s own `HttpResponseException` is the defect itself, so it fails here with
     * the raising line quoted rather than being counted as a refusal.
     *
     * @param class-string $class
     * @param array<string, mixed> $payload
     * @return list<array{error_code: string, message: string}>
     */
    private function assertAnswered(string $class, array $payload, string $describedAs): array
    {
        $request = $class::create('/', 'POST', $payload);
        $request->setContainer(app())->setRedirector(app('redirect'));

        try {
            $request->validateResolved();
        } catch (HttpResponseException $refusal) {
            $answer = $refusal->getResponse();

            return method_exists($answer, 'getData') ? ($answer->getData(true)['errors'] ?? []) : [];
        } catch (Throwable $raised) {
            $this->fail(
                "{$class} raised " . $raised::class . ' -- "' . $raised->getMessage() . '" -- rather than answering '
                . "{$describedAs}: " . $raised->getFile() . ':' . $raised->getLine(),
            );
        }

        return [];
    }
}
