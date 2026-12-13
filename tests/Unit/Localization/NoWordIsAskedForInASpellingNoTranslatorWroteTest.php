<?php

namespace Tests\Unit\Localization;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

/**
 * A word this application asks for is asked for in the spelling the translators wrote it in (I2-03, M1-09).
 *
 * `translate()` (`app/Utils/language.php`) looks a key up with `array_key_exists`, which matches EXACTLY -- case included -- in only the
 * ACTIVE locale's `messages.php` and `new-messages.php`. There is no fallback to another locale and no second, looser look. A key it does
 * not find it WRITES into that locale's `new-messages.php`, with `ucfirst(str_replace('_', ' ', removeSpecialCharacters($key)))` of the key
 * itself as the text, and returns that. So a key in the wrong spelling does not fail loudly: it manufactures English, files it in the
 * Arabic language file as though a translator had written it, and serves it. The criterion beside this one -- every key EXISTS in en, sa
 * and ae with Arabic in the Arabic locales -- is about the FILES, and the files can satisfy it while the CALL asks for something else.
 *
 * Two spellings are asked about here, because both were measured on this tree and both were wrong in quantity:
 *
 *  - **Case.** 117 keys were asked for in a case no file held while another case of the same key was held by one; for 95 the sibling
 *    carried real Arabic. `ProductAddRequest` asked for `color_images_is_required` and `ProductUpdateRequest` for
 *    `Color_images_is_required`, so the add screen showed an Arabic seller English and the edit screen showed them the Arabic, for one
 *    rule. No condition is put on this clause: two cases of one key are the same words, so the translated one is always the right one.
 *  - **Punctuation and spacing.** 1,485 keys were in no language file at all; 266 of those differed from a held key only by punctuation or
 *    spacing AND the held key's English said the same words -- `Out of stock` against `out_of_stock`, `order_is_already_delivered.`
 *    against `order_is_already_delivered`, `Already_registered ` (a trailing space) against `Already_registered`. 205 had Arabic. This
 *    clause carries the condition, because punctuation CAN change a sentence: a sibling whose English says something else is left alone
 *    and reported by neither clause -- 21 such keys are on this tree, read one by one and deliberately not touched.
 *
 * **Only a literal that is the WHOLE argument is asked about.** `translate('cost_component_' . $value)` builds its key at runtime from a
 * prefix, and pointing the prefix at `cost_component` would build `cost_componentshipping` -- a key nothing holds. 13 such prefixes are on
 * this tree. This is also the one mistake a first draft of the rewrite made, caught by reading its own diff, so the rule is stated in the
 * instrument rather than remembered.
 *
 * What this cannot see, and does not claim to: a key built at runtime from a value, and a key that is in NO language file in any spelling
 * -- 1,198 of those remain, and they need WORDING, which is the native reader's MISSING criterion and not a branch's to invent.
 */
class NoWordIsAskedForInASpellingNoTranslatorWroteTest extends TestCase
{
    /** @var list<string> every directory whose PHP asks for words */
    private const DIRECTORIES_THAT_ASK_FOR_WORDS = ['app', 'resources/views', 'Modules', 'tests'];

    public function test_no_key_is_asked_for_in_a_case_no_language_file_holds_while_another_case_is_held(): void
    {
        $mismatched = $this->keysWhoseSpellingNobodyWrote(
            asked: $this->keysTheSourceAsksFor(),
            held: $this->keysTheLanguageFilesHold(),
            byCaseAlone: true,
        );

        $this->assertSame([], $mismatched, $this->report($mismatched, 'are asked for in a case no language file holds, while the same key'
            . ' in another case is translated'));
    }

    public function test_no_key_is_asked_for_in_a_punctuation_no_language_file_holds_while_the_same_words_are_held(): void
    {
        $mismatched = $this->keysWhoseSpellingNobodyWrote(
            asked: $this->keysTheSourceAsksFor(),
            held: $this->keysTheLanguageFilesHold(),
            byCaseAlone: false,
        );

        $this->assertSame([], $mismatched, $this->report($mismatched, 'differ from a translated key only by punctuation or spacing, and'
            . ' that key\'s English says the same words'));
    }

    public function test_the_census_reads_the_words_this_application_really_asks_for(): void
    {
        $asked = $this->keysTheSourceAsksFor();

        $this->assertGreaterThan(10000, count($asked), 'the census found almost no keys, so it is reading the tree wrongly and would pass'
            . ' whatever the source said');
        $this->assertArrayHasKey('Color_images_is_required', $asked, 'the key the first measurement turned on is no longer asked for'
            . ' anywhere; if the product forms were rewritten, name the new key here');
    }

    public function test_a_key_built_from_a_prefix_is_not_asked_about(): void
    {
        $asked = $this->keysTheSourceAsksFor();

        $this->assertArrayNotHasKey('cost_component_', $asked, 'a prefix concatenated with a value is being read as a key; pointing it at'
            . ' the translated spelling would build a key nothing holds');
        $this->assertArrayHasKey('cost_component_shipping', $asked, 'the whole key the prefix builds is written out somewhere too, and the'
            . ' census should see that one');
    }

    public function test_the_census_reports_a_key_asked_for_in_the_wrong_case(): void
    {
        $held = $this->keysTheLanguageFilesHold();
        $translated = array_key_first($held);
        $planted = strtoupper($translated) === $translated ? strtolower($translated) : strtoupper($translated);

        $this->assertArrayNotHasKey($planted, $held, 'the planted spelling is itself in a language file, so this test proves nothing;'
            . ' pick another key');
        $this->assertSame(
            [$planted => $translated],
            $this->keysWhoseSpellingNobodyWrote(asked: [$planted => ['a/planted/file.php']], held: $held, byCaseAlone: true),
            'the census did not report a key that is asked for in a case no language file holds, so it has no teeth',
        );
    }

    public function test_the_census_reports_a_key_asked_for_with_punctuation_nobody_wrote(): void
    {
        $held = $this->keysTheLanguageFilesHold();
        $planted = 'Color_images_is_required!!';

        $this->assertArrayNotHasKey($planted, $held);
        $this->assertSame(
            [$planted => 'Color_images_is_required'],
            $this->keysWhoseSpellingNobodyWrote(asked: [$planted => ['a/planted/file.php']], held: $held, byCaseAlone: false),
            'the census did not report a key that differs from a translated key only by punctuation, so it has no teeth',
        );
    }

    public function test_the_census_accepts_a_key_that_is_asked_for_as_it_was_written(): void
    {
        $held = $this->keysTheLanguageFilesHold();
        $asked = [array_key_first($held) => ['a/planted/file.php']];

        $this->assertSame([], $this->keysWhoseSpellingNobodyWrote(asked: $asked, held: $held, byCaseAlone: true));
        $this->assertSame([], $this->keysWhoseSpellingNobodyWrote(asked: $asked, held: $held, byCaseAlone: false));
    }

    /** @param array<string, string> $mismatched */
    private function report(array $mismatched, string $what): string
    {
        return count($mismatched) . " key(s) {$what}. `translate()` matches exactly, so each of these returns the humanised English key to"
            . ' every reader and writes itself into the locale\'s new-messages.php. Ask for the spelling on the right:' . PHP_EOL
            . implode(PHP_EOL, array_map(static fn (string $askedFor, string $translated): string => "  {$askedFor} -> {$translated}",
                array_keys($mismatched), $mismatched));
    }

    /**
     * @param array<string, list<string>> $asked key => the files that ask for it
     * @param array<string, list<string>> $held key => the language files that hold it
     * @return array<string, string> key asked for => the translated spelling it should be asked for by
     */
    private function keysWhoseSpellingNobodyWrote(array $asked, array $held, bool $byCaseAlone): array
    {
        $loosely = static fn (string $text): string => strtolower(preg_replace('/[^a-z0-9]+/i', '', $text));
        $same = $byCaseAlone ? static fn (string $key): string => strtolower($key) : $loosely;

        $index = [];
        foreach (array_keys($held) as $key) {
            $index[$same($key)][] = $key;
        }

        $mismatched = [];
        foreach (array_keys($asked) as $key) {
            if (isset($held[$key])) {
                continue;
            }
            $siblings = array_values(array_diff($index[$same($key)] ?? [], [$key]));
            if (!$siblings) {
                continue;
            }
            usort($siblings, static fn (string $left, string $right): int => count($held[$right]) <=> count($held[$left]));

            if (!$byCaseAlone) {
                $english = $this->englishOf($siblings[0]);
                if ($english === null || $loosely($english) !== $loosely($key)) {
                    continue;
                }
            }

            $mismatched[$key] = $siblings[0];
        }

        ksort($mismatched);

        return $mismatched;
    }

    private function englishOf(string $key): ?string
    {
        foreach (['resources/lang/en/messages.php', 'resources/lang/en/new-messages.php'] as $file) {
            $words = file_exists(base_path($file)) ? include base_path($file) : [];
            if (is_array($words) && array_key_exists($key, $words) && is_scalar($words[$key])) {
                return (string) $words[$key];
            }
        }

        return null;
    }

    /**
     * Every key `translate()` is asked for with a literal that is the whole argument, and the files that ask.
     *
     * A plain text search cannot do this: it reads a key out of a comment that EXPLAINS the mistake, and out of the string
     * `"translate('the_minimum_purchase_amount_must_be_greater_than_discount_amount')"` that
     * `Tests\Feature\Coupon\AdminCouponMinimumMessageTest` searches a controller for. Both were reported when this test was first run. So
     * ordinary PHP is read by the tokeniser, which sees a call and not the words around it, and only Blade -- whose `{{ ... }}` the
     * tokeniser hands back as inline HTML -- is read by pattern, with its own comments taken out first.
     *
     * @return array<string, list<string>> key => the files that ask for it
     */
    private function keysTheSourceAsksFor(): array
    {
        $asked = [];
        foreach (self::DIRECTORIES_THAT_ASK_FOR_WORDS as $directory) {
            foreach ($this->phpFilesUnder(directory: base_path($directory)) as $path) {
                $keys = str_ends_with($path, '.blade.php')
                    ? $this->keysABladeTemplateAsksFor(template: file_get_contents($path))
                    : $this->keysPhpAsksFor(source: file_get_contents($path));
                foreach ($keys as $key) {
                    $asked[$key][] = str_replace(base_path() . '/', '', $path);
                }
            }
        }

        return $asked;
    }

    /** @return list<string> */
    private function keysPhpAsksFor(string $source): array
    {
        $tokens = array_values(array_filter(
            token_get_all($source),
            static fn (array|string $token): bool => !is_array($token) || !in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true),
        ));

        $keys = [];
        foreach ($tokens as $position => $token) {
            if (!is_array($token) || $token[0] !== T_STRING || strtolower($token[1]) !== 'translate') {
                continue;
            }
            if (($tokens[$position + 1] ?? null) !== '(' || !is_array($tokens[$position + 2] ?? null)) {
                continue;
            }
            $argument = $tokens[$position + 2];
            if ($argument[0] !== T_CONSTANT_ENCAPSED_STRING || !in_array($tokens[$position + 3] ?? null, [')', ','], true)) {
                continue;
            }
            $key = substr($argument[1], 1, -1);
            if (!str_contains($key, '\\')) {
                $keys[] = $key;
            }
        }

        return $keys;
    }

    /** @return list<string> */
    private function keysABladeTemplateAsksFor(string $template): array
    {
        $withoutComments = preg_replace('/\{\{--.*?--\}\}/s', '', $template);

        $keys = [];
        foreach (["/translate\(\s*'([^'\\\\]+)'\s*[),]/", '/translate\(\s*"([^"\\\\$]+)"\s*[),]/'] as $pattern) {
            if (preg_match_all($pattern, $withoutComments, $matches)) {
                $keys = array_merge($keys, $matches[1]);
            }
        }

        return $keys;
    }

    /** @return array<string, list<string>> every key the language files hold, and the files that hold it */
    private function keysTheLanguageFilesHold(): array
    {
        $held = [];
        foreach (glob(base_path('resources/lang/*/*.php')) as $path) {
            $words = include $path;
            if (!is_array($words)) {
                continue;
            }
            foreach (array_keys($words) as $key) {
                $held[(string) $key][] = str_replace(base_path() . '/', '', $path);
            }
        }

        return $held;
    }

    /** @return list<string> */
    private function phpFilesUnder(string $directory): array
    {
        if (!is_dir($directory)) {
            return [];
        }

        $paths = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $paths[] = $file->getPathname();
            }
        }

        return $paths;
    }
}
