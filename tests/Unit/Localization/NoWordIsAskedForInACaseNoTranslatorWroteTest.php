<?php

namespace Tests\Unit\Localization;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

/**
 * A word this application asks for is asked for in the case the translators wrote it in (I2-03, M1-09).
 *
 * `translate()` (`app/Utils/language.php`) looks a key up with `array_key_exists`, which is case-SENSITIVE, in only the ACTIVE locale's
 * `messages.php` and `new-messages.php`. There is no fallback to another locale and no case-insensitive second look. A key it does not find
 * it WRITES into that locale's `new-messages.php`, with `ucfirst(str_replace('_', ' ', ...))` of the key itself as the text, and returns
 * that. So `translate('color_images_is_required')` returns the English words "Color images is required" to an Arabic seller, while
 * `translate('Color_images_is_required')` -- the same words, one letter in a different case -- returns the Arabic sentence a translator
 * wrote, because that is the spelling the language files hold.
 *
 * Measured, and the reason this file exists: the duplicate-code net (`docs/gcc/tools/which_figures_are_worked_out_twice.php`) put
 * `ProductAddRequest::after()` and `ProductUpdateRequest::after()` together, and the only difference between their refusals was the case of
 * that one key: the update form showed Arabic and the add form showed English. Sweeping the whole tree for the same mistake found 117 keys,
 * 95 of them with a sibling a translator had rendered into Arabic. They were rewritten onto the translated spelling in round 19. This test
 * states the invariant so the 118th cannot ship: no key is asked for in a case that no language file holds while another case of the same
 * key is held by one.
 *
 * It is a census over the source, not a list, because a list of 117 keys would be a document that rots. What it cannot see, and does not
 * claim to see: a key built at runtime from a variable, and a key that is in no language file in any case at all -- that is the separate
 * gap `Tests\Unit\Localization\EveryPermissionLabelHasATextTest` and the Arabic reader's list cover.
 */
class NoWordIsAskedForInACaseNoTranslatorWroteTest extends TestCase
{
    /** @var list<string> every directory whose PHP asks for words */
    private const DIRECTORIES_THAT_ASK_FOR_WORDS = ['app', 'resources/views', 'Modules', 'tests'];

    public function test_no_key_is_asked_for_in_a_case_no_language_file_holds_while_another_case_is_held(): void
    {
        $held = $this->keysTheLanguageFilesHold();
        $mismatched = $this->keysAskedForInACaseNobodyWrote(asked: $this->keysTheSourceAsksFor(), held: $held);

        $this->assertSame([], $mismatched, count($mismatched) . ' key(s) are asked for in a case no language file holds, while the same'
            . ' key in another case is translated. `translate()` matches case-sensitively, so each of these returns the humanised English'
            . ' key to every reader and writes itself into the locale\'s new-messages.php. Ask for the spelling on the right:' . PHP_EOL
            . implode(PHP_EOL, array_map(static fn (string $askedFor, string $translated): string => "  {$askedFor} -> {$translated}",
                array_keys($mismatched), $mismatched)));
    }

    public function test_the_census_reads_the_words_this_application_really_asks_for(): void
    {
        $asked = $this->keysTheSourceAsksFor();

        $this->assertGreaterThan(10000, count($asked), 'the census found almost no keys, so it is reading the tree wrongly and would pass'
            . ' whatever the source said');
        $this->assertArrayHasKey('Color_images_is_required', $asked, 'the key the first measurement turned on is no longer asked for'
            . ' anywhere; if the product forms were rewritten, name the new key here');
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
            $this->keysAskedForInACaseNobodyWrote(asked: [$planted => ['a/planted/file.php']], held: $held),
            'the census did not report a key that is asked for in a case no language file holds, so it has no teeth',
        );
    }

    public function test_the_census_accepts_a_key_that_is_asked_for_as_it_was_written(): void
    {
        $held = $this->keysTheLanguageFilesHold();
        $translated = array_key_first($held);

        $this->assertSame([], $this->keysAskedForInACaseNobodyWrote(asked: [$translated => ['a/planted/file.php']], held: $held));
    }

    /**
     * @param array<string, list<string>> $asked key => the files that ask for it
     * @param array<string, list<string>> $held key => the language files that hold it
     * @return array<string, string> key asked for => the translated spelling it should be asked for by
     */
    private function keysAskedForInACaseNobodyWrote(array $asked, array $held): array
    {
        $byCase = [];
        foreach (array_keys($held) as $key) {
            $byCase[strtolower($key)][] = $key;
        }

        $mismatched = [];
        foreach (array_keys($asked) as $key) {
            if (isset($held[$key])) {
                continue;
            }
            $siblings = $byCase[strtolower($key)] ?? [];
            if (!$siblings) {
                continue;
            }
            usort($siblings, static fn (string $left, string $right): int => count($held[$right]) <=> count($held[$left]));
            $mismatched[$key] = $siblings[0];
        }

        ksort($mismatched);

        return $mismatched;
    }

    /**
     * Every key `translate()` is asked for with a literal, and the files that ask.
     *
     * A plain text search over the source cannot do this: it reads a key out of a comment that EXPLAINS the mistake, and out of the string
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
        foreach (["/translate\(\s*'([^'\\\\]+)'/", '/translate\(\s*"([^"\\\\$]+)"/'] as $pattern) {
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
