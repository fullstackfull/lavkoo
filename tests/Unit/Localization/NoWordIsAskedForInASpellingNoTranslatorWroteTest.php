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

    /**
     * The backlog of the third clause, measured on this tree with the six spellings below already corrected.
     *
     * A CEILING, never a target: lower it when a family of calls is corrected, and never raise it. The figure is keys, not call sites --
     * 696 sites in 373 files sit behind it.
     */
    private const SPELLINGS_THAT_COST_A_READER_THEIR_LANGUAGE = 358;

    /**
     * Corrected in the increment that wrote the third clause, widest reach first, and pinned so a revert fails by name.
     *
     * `not_configured` is held by all seven locales, but `bd` and `in` hold the ENGLISH `Not configured` under it, where they hold their
     * own languages under `Not_Configured`: 31 call sites, 30 files. `access_denied` is held by `sa`, `ae` and `ks` and by nobody else, so
     * `bd`, `in` and `es` were shown the humanised key, and `access_denied!` is held by `ae` alone, in English: 25 and 4 sites. All three
     * move to a spelling that is each of the five non-Latin locales' own language.
     *
     * @var array<string, string> the spelling that was asked for => the spelling translators wrote for more readers
     */
    private const SPELLINGS_THIS_BRANCH_CORRECTED = [
        'not_configured' => 'Not_Configured',
        'access_denied' => 'access_Denied',
        'access_denied!' => 'access_Denied',
    ];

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

    /**
     * The third spelling, and the one the first two cannot see: a key the language files DO hold, but not in every locale.
     *
     * Clause one asks about a case no file holds and clause two about a key in no file at all. Both stop at "is it held". A key held by
     * four locales and asked for while a sibling spelling is held by seven is held, so neither clause looks at it -- and the three readers
     * whose locale lacks it are shown the humanised English key all the same, which is what `translate()` manufactures and files. 73 of
     * these keys have a sibling that is not merely held more widely but TRANSLATED more widely, and that is the measure used here: a
     * locale "reads its own language" when its text for the key carries a character outside ASCII, which is true of `sa`, `ae`, `bd`, `in`
     * and `ks` and of nothing this tree ships for `en` or `es` (every `es` text measured on this tree is English). 361 keys were in this
     * state when the clause was written, over 785 call sites.
     *
     * A sibling is only reported when it costs no reader anything: its English must say the same words (clause two's condition), it must
     * give MORE locales their own language, and every locale that reads its own language under the asked spelling must still read its own
     * language under the sibling. `access_denied` is why that last condition is written down -- `access_denied!!` is held by all seven
     * where `access_denied` is held by four, but `ae`'s text for it is the English `Access denied!!`, so pointing the call there would take
     * the Arabic away from an Arabic reader. `access_Denied`, also seven, is Arabic in `ae`, so that is the sibling reported.
     *
     * This clause carries a CEILING and not an empty list, in the shape `FixturesKeepProductionsNullabilityTest` uses for the same reason:
     * the backlog is 358 keys over 696 call sites in 373 files, and correcting them is many increments of work, while an inventory naming
     * each would be 358 lines nobody reads. The number may only fall. Three spellings were corrected in the increment that wrote it --
     * `not_configured`, `access_denied` and `access_denied!`, 89 call sites in 51 files -- and they are pinned by name below, so a revert
     * fails loudly rather than being absorbed by the ceiling.
     */
    public function test_no_reader_is_shown_english_where_a_sibling_spelling_would_give_them_their_own_language(): void
    {
        $costly = $this->spellingsThatCostAReaderTheirOwnLanguage(
            asked: $this->keysTheSourceAsksFor(),
            textsByLocale: $this->textsEveryLocaleHolds(),
        );

        foreach (self::SPELLINGS_THIS_BRANCH_CORRECTED as $key => $sibling) {
            $this->assertArrayNotHasKey($key, $costly, "'{$key}' is being asked for again where '{$sibling}' is the spelling translators"
                . ' wrote for more readers; this call was corrected once already');
        }

        $this->assertLessThanOrEqual(self::SPELLINGS_THAT_COST_A_READER_THEIR_LANGUAGE, count($costly), $this->reportOfCostlySpellings($costly));
        $this->assertGreaterThan(300, count($costly), 'the census found almost none of the keys it found when it was written, so it has'
            . ' stopped reading the tree; lower the ceiling deliberately when the family is really closed, and say what closed it');
    }

    public function test_the_census_reports_a_spelling_that_costs_a_reader_their_own_language(): void
    {
        $costly = $this->spellingsThatCostAReaderTheirOwnLanguage(
            asked: ['a_planted_key' => ['a/planted/file.php']],
            textsByLocale: [
                'en' => ['a_planted_key' => 'A planted key', 'A_Planted_Key' => 'A planted key'],
                'sa' => ['a_planted_key' => 'مفتاح مزروع', 'A_Planted_Key' => 'مفتاح مزروع'],
                'bd' => ['A_Planted_Key' => 'রোপিত কী'],
            ],
        );

        $this->assertSame(['a_planted_key' => 'A_Planted_Key'], array_map(
            static fn (array $finding): string => $finding['sibling'],
            $costly,
        ), 'the census did not report a key whose sibling spelling is translated for one more locale, so it has no teeth');
    }

    public function test_a_sibling_that_would_cost_a_locale_its_own_language_is_left_alone(): void
    {
        $costly = $this->spellingsThatCostAReaderTheirOwnLanguage(
            asked: ['a_planted_key' => ['a/planted/file.php']],
            textsByLocale: [
                // The `access_denied` shape: the sibling reaches one more locale and loses Arabic in the locale that had it.
                'en' => ['a_planted_key' => 'A planted key', 'A_Planted_Key' => 'A planted key'],
                'sa' => ['a_planted_key' => 'مفتاح مزروع', 'A_Planted_Key' => 'A planted key'],
                'bd' => ['A_Planted_Key' => 'রোপিত কী'],
                'in' => ['A_Planted_Key' => 'रोपित कुंजी'],
            ],
        );

        $this->assertSame([], $costly, 'the census reported a sibling that would take Arabic away from the one locale that reads it');
    }

    public function test_a_sibling_whose_english_says_something_else_is_left_alone(): void
    {
        $costly = $this->spellingsThatCostAReaderTheirOwnLanguage(
            asked: ['a_planted_key' => ['a/planted/file.php']],
            textsByLocale: [
                'en' => ['a_planted_key' => 'A planted key', 'A_Planted_Key' => 'Something else entirely'],
                'sa' => ['a_planted_key' => 'مفتاح مزروع', 'A_Planted_Key' => 'شيء آخر تماما'],
                'bd' => ['A_Planted_Key' => 'সম্পূর্ণ অন্য কিছু'],
            ],
        );

        $this->assertSame([], $costly, 'the census reported a sibling whose English says something else, which is a different sentence and'
            . ' not a spelling of this one');
    }

    public function test_the_census_reads_every_locale_this_platform_ships(): void
    {
        $texts = $this->textsEveryLocaleHolds();

        $this->assertSame(['en', 'sa', 'ae', 'bd', 'in', 'ks', 'es'], array_keys($texts), 'the locales this platform ships have changed;'
            . ' the measure of "reads its own language" below was derived for these seven and must be re-derived');
        foreach ($texts as $locale => $words) {
            $this->assertGreaterThan(1000, count($words), "locale {$locale} came back with almost no words, so the reader of the language"
                . ' files has stopped reading and every clause above would pass whatever the source said');
        }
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

    /**
     * The key `translate()` really looks up, which is NOT the literal the call passes.
     *
     * `getOrPutTranslateMessageValueByKey()` strips double quotes and turns every SPACE into an underscore before its two
     * `array_key_exists` calls. So `translate('or drag and drop')` reads the key `or_drag_and_drop`, and a census that compares the literal
     * with the language files reports a key as missing that the application resolves perfectly. That mistake was made here first: a
     * measurement of this family counted 473 keys, of which the three widest -- the two upload-widget labels at 132 call sites and the
     * seller API session sentence at 60 -- were phantoms, resolved all along by the underscored spelling the files hold. Everything else
     * about a key is matched exactly: case, punctuation, a trailing exclamation mark.
     */
    private function theKeyTranslateLooksUp(string $key): string
    {
        return str_replace(' ', '_', str_replace('"', '', $key));
    }

    /**
     * Every key asked for whose sibling spelling gives MORE locales their own language, and costs none of them theirs.
     *
     * @param array<string, list<string>> $asked key => the files that ask for it
     * @param array<string, array<string, string>> $textsByLocale locale => key => the text that locale holds for it
     * @return array<string, array{sibling: string, reads_own_now: list<string>, reads_own_then: list<string>, sites: int}>
     */
    private function spellingsThatCostAReaderTheirOwnLanguage(array $asked, array $textsByLocale): array
    {
        $loosely = static fn (string $text): string => strtolower(preg_replace('/[^a-z0-9]+/i', '', $text));

        // A locale reads its own language when its text carries a character outside ASCII. True of sa, ae, bd, in and ks; nothing this
        // tree ships for en or es is anything but English, so neither can be gained or lost by a spelling and both simply never count.
        $readsOwnLanguage = static function (string $key) use ($textsByLocale): array {
            $locales = [];
            foreach ($textsByLocale as $locale => $words) {
                if (isset($words[$key]) && preg_match('/[^\x00-\x7F]/', $words[$key]) === 1) {
                    $locales[] = $locale;
                }
            }

            return $locales;
        };

        $spellings = [];
        foreach ($textsByLocale as $words) {
            foreach (array_keys($words) as $key) {
                $spellings[$loosely((string) $key)][(string) $key] = true;
            }
        }

        $costly = [];
        foreach ($asked as $key => $files) {
            $lookup = $this->theKeyTranslateLooksUp($key);
            $now = $readsOwnLanguage($lookup);
            $best = null;
            foreach (array_keys($spellings[$loosely($lookup)] ?? []) as $sibling) {
                if ($sibling === $lookup) {
                    continue;
                }
                $english = $textsByLocale['en'][$sibling] ?? null;
                if ($english === null || $loosely($english) !== $loosely($lookup)) {
                    continue;
                }

                $then = $readsOwnLanguage($sibling);
                if (count($then) <= count($now) || array_diff($now, $then)) {
                    continue;
                }
                if ($best === null || count($then) > count($best['reads_own_then']) || (count($then) === count($best['reads_own_then'])
                        && $sibling < $best['sibling'])) {
                    $best = ['sibling' => $sibling, 'reads_own_now' => $now, 'reads_own_then' => $then, 'sites' => count($files)];
                }
            }

            if ($best !== null) {
                $costly[$key] = $best;
            }
        }

        ksort($costly);

        return $costly;
    }

    /** @return array<string, array<string, string>> locale => key => text, empty texts left out because `translate()` returns them */
    private function textsEveryLocaleHolds(): array
    {
        $texts = [];
        foreach (['en', 'sa', 'ae', 'bd', 'in', 'ks', 'es'] as $locale) {
            $texts[$locale] = [];
            foreach (['messages', 'new-messages'] as $file) {
                $path = base_path("resources/lang/{$locale}/{$file}.php");
                $words = file_exists($path) ? include $path : [];
                if (!is_array($words)) {
                    continue;
                }
                foreach ($words as $key => $text) {
                    if (is_scalar($text) && trim((string) $text) !== '') {
                        $texts[$locale][(string) $key] = (string) $text;
                    }
                }
            }
        }

        return $texts;
    }

    /** @param array<string, array{sibling: string, reads_own_now: list<string>, reads_own_then: list<string>, sites: int}> $costly */
    private function reportOfCostlySpellings(array $costly): string
    {
        uasort($costly, static fn (array $left, array $right): int => $right['sites'] <=> $left['sites']);
        $worst = array_slice($costly, 0, 12, preserve_keys: true);

        return count($costly) . ' key(s) are asked for in a spelling that gives fewer readers their own language than a sibling spelling'
            . ' translators wrote. The ceiling may only fall, so correct the calls -- never add the asked spelling to resources/lang to'
            . ' make it resolve. Widest reach first:' . PHP_EOL . implode(PHP_EOL, array_map(
                static fn (string $key, array $finding): string => sprintf("  %-46s own %d/7 -> %-46s own %d/7  (%d site(s))", "'{$key}'",
                    count($finding['reads_own_now']), "'{$finding['sibling']}'", count($finding['reads_own_then']), $finding['sites']),
                array_keys($worst),
                $worst,
            ));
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
