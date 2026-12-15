<?php

namespace Tests\Unit\Localization;

use Illuminate\Support\Facades\Session;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * The three refusals this branch respelled are answered in the reader's own language, in every locale that has one.
 *
 * `translate()` matches a key with `array_key_exists` in the ACTIVE locale's two files and nothing else: no fallback to another locale, no
 * looser second look. What it does with a key it cannot find is the part that hides the defect -- it writes the key into that locale's
 * `new-messages.php` with `ucfirst(str_replace('_', ' ', ...))` of the key itself as the text, and serves that. So a Bengali operator who
 * was refused with `access_denied` read "Access denied" in English, and the next reader read the same English out of the Bengali file as
 * though a translator had put it there.
 *
 * Three spellings were corrected, measured key by key and locale by locale before any call was touched:
 *
 *  - `access_denied` is held by `sa`, `ae` and `ks` only -- `bd`, `in` and `es` manufactured the English. 25 call sites.
 *  - `access_denied!` is held by `ae` alone, and in English even there. 4 sites.
 *  - `not_configured` is held by all seven, but `bd` and `in` hold the ENGLISH `Not configured` under it. 31 sites.
 *
 * All three move to a spelling the files already hold in each of the five non-Latin locales' own script: `access_Denied` and
 * `Not_Configured`. `access_denied!!`, also held by all seven, was REJECTED as the target because `ae`'s text for it is the English
 * `Access denied!!`, so the move would have taken Arabic away from an Arabic reader to give Bengali to a Bengali one.
 *
 * Round 21's ninth pass closed that from the other side: `Web/ShopViewController`'s two `translate('access_denied!!')` calls now ask for
 * `access_Denied`, where `ae` holds `تم رفض الوصول`. The reader this note identified as the one with something to lose is the reader who
 * gains, because the calls moved AWAY from the spelling rather than towards it. Pinned in
 * `NoWordIsAskedForInASpellingNoTranslatorWroteTest::SPELLINGS_THE_FOUR_SEVENTH_FAMILY_CORRECTED`.
 *
 * What this class does NOT do is ask `translate()` for a key the files do not hold: that WRITES, and a test that writes into
 * `resources/lang` is the thing `ATestRunLeavesTheLanguageFilesAloneTest` exists to forbid. The old state is read out of the files instead.
 */
class ARefusalRespelledAnswersInTheReadersOwnLanguageTest extends TestCase
{
    use RestoresLanguageFiles;

    /** The locales whose own script is not Latin, so "answered in their own language" is a question a machine can settle. */
    private const READERS_OF_ANOTHER_SCRIPT = ['sa', 'ae', 'bd', 'in', 'ks'];

    /** @var array<string, string> the spelling the calls used => the spelling they use now */
    private const RESPELLED = [
        'access_denied' => 'access_Denied',
        'access_denied!' => 'access_Denied',
        'not_configured' => 'Not_Configured',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    public function test_each_respelled_key_is_answered_in_the_readers_own_script(): void
    {
        foreach (array_unique(array_values(self::RESPELLED)) as $key) {
            foreach (self::READERS_OF_ANOTHER_SCRIPT as $locale) {
                Session::put('local', $locale);

                $answer = translate($key);

                $this->assertNotSame(ucfirst(str_replace('_', ' ', $key)), $answer, "'{$key}' answers the humanised English key in"
                    . " {$locale}, which is what translate() manufactures for a key the locale does not hold");
                $this->assertMatchesRegularExpression('/[^\x00-\x7F]/', (string) $answer, "'{$key}' answers Latin text in {$locale}, so"
                    . ' that reader is still being shown English');
            }
        }
    }

    public function test_the_spelling_the_calls_used_left_readers_with_english(): void
    {
        $englishSpeakingLocales = [];
        foreach (self::RESPELLED as $asked => $used) {
            foreach (self::READERS_OF_ANOTHER_SCRIPT as $locale) {
                $text = $this->whatTheFilesHold($locale, $asked);
                if ($text === null || preg_match('/[^\x00-\x7F]/', $text) !== 1) {
                    $englishSpeakingLocales[$asked][] = $locale;
                }
            }
        }

        $this->assertSame([
            'access_denied' => ['bd', 'in'],
            'access_denied!' => ['sa', 'ae', 'bd', 'in', 'ks'],
            'not_configured' => ['bd', 'in'],
        ], $englishSpeakingLocales, 'the spellings the calls used are no longer in the state that made this a defect; if a translator has'
            . ' since filled them in, say so here and lower the census rather than leaving a measurement nobody re-took');
    }

    public function test_no_call_asks_for_the_old_spelling_any_more(): void
    {
        foreach (self::RESPELLED as $asked => $used) {
            $this->assertSame([], $this->filesAskingFor($asked), "a call asks for '{$asked}' again; it should ask for '{$used}', which is"
                . ' the spelling translators wrote for every reader');
        }
    }

    public function test_the_replacement_says_the_same_sentence_in_english(): void
    {
        foreach (self::RESPELLED as $asked => $used) {
            $before = $this->whatTheFilesHold('en', $asked);
            $after = $this->whatTheFilesHold('en', $used);

            $this->assertNotNull($before, "en no longer holds '{$asked}', so the comparison below proves nothing");
            $this->assertNotNull($after, "en does not hold '{$used}' at all, so an English reader would be shown the humanised key");
            $this->assertSame($this->asWords($before), $this->asWords($after), "'{$used}' says something else in English than '{$asked}'"
                . ' did, which makes this a wording change and not a spelling correction');
        }
    }

    private function whatTheFilesHold(string $locale, string $key): ?string
    {
        foreach (['messages', 'new-messages'] as $file) {
            $path = base_path("resources/lang/{$locale}/{$file}.php");
            $words = file_exists($path) ? include $path : [];
            if (is_array($words) && array_key_exists($key, $words) && is_scalar($words[$key]) && trim((string) $words[$key]) !== '') {
                return (string) $words[$key];
            }
        }

        return null;
    }

    /** @return list<string> */
    private function filesAskingFor(string $key): array
    {
        $asking = [];
        foreach (['app', 'resources/views', 'Modules', 'tests'] as $directory) {
            $found = [];
            exec(sprintf('grep -rl --include=%s -F %s %s 2>/dev/null', escapeshellarg('*.php'),
                escapeshellarg("translate('{$key}')"), escapeshellarg(base_path($directory))), $found);
            foreach ($found as $path) {
                $asking[] = str_replace(base_path() . '/', '', $path);
            }
        }
        sort($asking);

        return $asking;
    }

    private function asWords(string $text): string
    {
        return strtolower(preg_replace('/[^a-z0-9]+/i', '', $text));
    }
}
