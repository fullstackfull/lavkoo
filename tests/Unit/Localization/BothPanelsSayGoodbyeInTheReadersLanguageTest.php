<?php

namespace Tests\Unit\Localization;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Both panels' logout names one key, and that key has a text in every locale this programme ships.
 *
 * A row of `docs/gcc/tools/which_refusals_one_side_makes_alone.php` for `Auth/LoginController::logout`: `logged out successfully` on the
 * admin's side, `logged_out_successfully` on the vendor's. It reads as the smallest kind of wording difference and it was not one -- the
 * two spellings are two different keys, and only one of them is translated:
 *
 *   - `resources/lang/sa/messages.php:4437` holds `logged_out_successfully => تم تسجيل الخروج بنجاح`, and the pilot market's files hold
 *     no spaced spelling anywhere. So an operator reading Saudi Arabic saw the humanised key where a seller of the same market, logging
 *     out of the other panel, saw Arabic.
 *   - `resources/lang/ae/new-messages.php` holds BOTH: `logged_out_successfully` at 4218 with Arabic, and `logged out successfully` at
 *     5247 whose text is the English sentence. The gap is the same one step further on -- the key resolves, and what it resolves to is
 *     English.
 *   - `resources/lang/en/messages.php:5245` holds the spaced spelling, which is why no English reader ever saw anything wrong.
 *
 * And `translate()` WRITES a key it cannot find into the active locale's `new-messages.php` with a humanised form of the key as its text,
 * so the admin panel's logout was also rewriting a language file on every logout in any locale missing that spelling -- the behaviour
 * `EveryPermissionLabelHasATextTest` states, and the one `CiLanguageFilesStayUnchangedTest` gates in CI.
 *
 * `Admin/Auth/LoginController::logout` now names the key its own twin names. This test is what keeps it there: it reads the two methods'
 * source for the key each passes to `translate()`, asserts they are the same key, and asserts that key has a text in each locale of the
 * six approved markets plus English. It does not assert the text is Arabic -- `ae`'s English entry for the OTHER spelling shows that a
 * locale can hold an English sentence legitimately while a market's wording is settled, and this programme's reader's list
 * (`ARABIC_TEXT_FOR_REVIEW.md`) is where that question is answered, not here.
 */
class BothPanelsSayGoodbyeInTheReadersLanguageTest extends TestCase
{
    private const PANELS = [
        'the admin panel' => 'app/Http/Controllers/Admin/Auth/LoginController.php',
        'the vendor panel' => 'app/Http/Controllers/Vendor/Auth/LoginController.php',
    ];

    /**
     * The locales a key must have a text in: the six approved markets and English.
     *
     * `translate()` has no fallback, so a locale that is missing the key shows the humanised key itself to every reader of that market.
     */
    private const LOCALES = ['en', 'sa', 'ae', 'bd', 'in', 'ks', 'es'];

    public function test_both_panels_name_the_same_key_when_they_say_goodbye(): void
    {
        $keys = [];
        foreach (self::PANELS as $panel => $file) {
            $keys[$panel] = $this->keyTheLogoutNames($file);
        }

        $this->assertCount(1, array_unique($keys), implode("\n", [
            'The two panels flash different keys when a session ends: ' . json_encode($keys),
            'They are two keys, not one sentence spelled twice, and only the key a language file holds is translated.',
        ]));
    }

    #[DataProvider('locales')]
    public function test_the_key_both_panels_name_has_a_text_in_this_locale(string $locale): void
    {
        $key = $this->keyTheLogoutNames(self::PANELS['the admin panel']);

        $this->assertTrue($this->localeHasAText($locale, $key), implode("\n", [
            "`{$key}` has no text in `resources/lang/{$locale}`, so a reader of that market is shown the humanised key,",
            'and `translate()` writes the key into that locale\'s new-messages.php the first time anybody logs out.',
        ]));
    }

    /** @return array<string, array{0: string}> */
    public static function locales(): array
    {
        $cases = [];
        foreach (self::LOCALES as $locale) {
            $cases[$locale] = [$locale];
        }

        return $cases;
    }

    private function keyTheLogoutNames(string $file): string
    {
        $source = file_get_contents(base_path($file));
        $this->assertNotFalse($source, "{$file} could not be read");

        $logout = $this->bodyOf($source, 'logout');
        $this->assertMatchesRegularExpression("/translate\(\s*'/", $logout, "the logout of {$file} flashes no translated sentence at all");

        preg_match("/translate\(\s*'([^']+)'/", $logout, $matches);

        return $matches[1];
    }

    /**
     * The body of one method, read from the source rather than by calling it: the point is which key the CODE names, and the handler
     * itself logs a guard out and redirects through a business setting.
     */
    private function bodyOf(string $source, string $method): string
    {
        $start = strpos($source, "function {$method}(");
        $this->assertNotFalse($start, "there is no {$method}() here");

        $open = strpos($source, '{', $start);
        $depth = 0;
        for ($i = $open; $i < strlen($source); $i++) {
            $depth += (int) ($source[$i] === '{') - (int) ($source[$i] === '}');
            if ($depth === 0) {
                return substr($source, $open, $i - $open + 1);
            }
        }

        $this->fail("{$method}() is never closed");
    }

    private function localeHasAText(string $locale, string $key): bool
    {
        foreach (['messages', 'new-messages'] as $file) {
            $path = base_path("resources/lang/{$locale}/{$file}.php");
            if (!is_file($path)) {
                continue;
            }

            $texts = require $path;
            if (is_array($texts) && array_key_exists($key, $texts) && trim((string) $texts[$key]) !== '') {
                return true;
            }
        }

        return false;
    }
}
