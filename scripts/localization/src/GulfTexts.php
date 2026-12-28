<?php

namespace Lavkoo\Localization;

use RuntimeException;

/** Compares the texts of the other two Arabic readers of the Gulf with the Saudi file, and writes what they lack. */
final class GulfTexts
{
    public const READERS = ['ae', 'ks'];

    /** Words that make a text one about Saudi Arabia, its currency, its law or its address system. */
    private const NAMES_SAUDI_ARABIA = '/سعودي|المملكة|ريال|هلل[ةا]|العنوان الوطني|زكاة|\bZATCA\b|\bSAR\b|\bKSA\b|\bSPL\b|سبل\)|\+?966/u';

    /** @var array{true_for_every_reader: array<string, string>, words_of_their_own: array<string, string>, stays_in_latin: array<string, string>} */
    private array $decided;

    public function __construct(private readonly string $languageFolder)
    {
        $this->decided = require dirname(__DIR__) . '/gulf-texts.php';
    }

    /** @return array<string, string> the texts this reader is given: key => text */
    public function wantedFor(string $language): array
    {
        $wanted = [];
        foreach ($this->unsaidFor($language) as $key => $text) {
            if (!$this->isUndecided(text: $text, key: $key)) {
                $wanted[$key] = $this->decided['words_of_their_own'][$key] ?? $text;
            }
        }

        return $wanted + $this->olderFor($language);
    }

    /**
     * A text these readers read in other words than a Saudi does. The platform is written once in Arabic: a wording that was improved in the Saudi file
     * alone leaves them with the words a machine once chose. A text that names Saudi Arabia is left as theirs stands.
     *
     * @return array<string, string> key => the Saudi text
     */
    public function olderFor(string $language): array
    {
        $theirs = $this->textsOf($language);
        $older = [];
        foreach ($this->textsOf('sa') as $key => $text) {
            $key = (string) $key;
            $isDecided = isset($this->decided['words_of_their_own'][$key]) || isset($this->decided['stays_in_latin'][$key]);
            if (self::isArabic($text) && self::isArabic($theirs[$key] ?? '') && $theirs[$key] !== $text && !$isDecided && !$this->isUndecided(text: $text, key: $key)) {
                $older[$key] = $text;
            }
        }

        return $older;
    }

    /** @return array<string, string> the texts that name Saudi Arabia and about which nothing is decided */
    public function undecidedFor(string $language): array
    {
        return array_filter($this->unsaidFor($language), $this->isUndecided(...), ARRAY_FILTER_USE_BOTH);
    }

    /** @return array<string, string> what is Arabic in the Saudi file, and in English or absent in this reader's: key => the Saudi text */
    public function unsaidFor(string $language): array
    {
        $theirs = $this->textsOf($language);
        $unsaid = [];
        foreach ($this->textsOf('sa') as $key => $text) {
            $key = (string) $key;
            if (self::isArabic($text) && !self::isArabic($key) && !isset($this->decided['stays_in_latin'][$key]) && self::isUnsaid($theirs[$key] ?? '')) {
                $unsaid[$key] = $text;
            }
        }

        return $unsaid;
    }

    /**
     * A key written twice in one file is changed in both places: PHP reads the last.
     *
     * @param array<string, string> $texts
     */
    public function write(string $language, array $texts): void
    {
        $placed = [];
        foreach (['messages', 'new-messages'] as $file) {
            $path = "$this->languageFolder/$language/$file.php";
            $written = preg_replace_callback(
                '/^(\s*)([\'"])((?:[^\\\\]|\\\\.)*?)\2(\s*=>\s*)([\'"])((?:[^\\\\]|\\\\.)*?)\5,[ \t]*$/ms',
                static function (array $entry) use ($texts, &$placed): string {
                    $key = self::read($entry[3], quote: $entry[2]);
                    if (!isset($texts[$key])) {
                        return $entry[0];
                    }
                    $text = self::quoted($texts[$key], quote: $entry[5]);
                    $placed[$key] = true;

                    return $entry[1] . $entry[2] . $entry[3] . $entry[2] . $entry[4] . $text . ',';
                },
                file_get_contents($path),
            ) ?? throw new RuntimeException("$path cannot be read");
            if ($file === 'new-messages') {
                $end = max((int) strrpos($written, ']'), (int) strrpos($written, ')'));
                $lines = '';
                foreach (array_diff_key($texts, $placed) as $key => $text) {
                    $lines .= "\t" . self::quoted($key, quote: "'") . ' => ' . self::quoted($text, quote: "'") . ",\n";
                }
                $before = rtrim(substr($written, 0, $end));
                $written = $before . (preg_match('/[,(\[]$/', $before) ? '' : ',') . "\n" . $lines . substr($written, $end);
            }
            file_put_contents($path, $written);
        }
    }

    /** @return array<string, string> as `translate()` reads them: `messages.php` before `new-messages.php` */
    public function textsOf(string $language): array
    {
        $texts = include "$this->languageFolder/$language/messages.php";

        return array_filter($texts + include "$this->languageFolder/$language/new-messages.php", is_string(...));
    }

    public static function isArabic(string $text): bool
    {
        return preg_match('/\p{Arabic}/u', $text) === 1;
    }

    private static function isUnsaid(string $text): bool
    {
        return !self::isArabic($text) && ($text === '' || preg_match('/[a-z]/i', $text) === 1);
    }

    private function isUndecided(string $text, string $key): bool
    {
        return preg_match(self::NAMES_SAUDI_ARABIA, $text) === 1 && !isset($this->decided['true_for_every_reader'][$key]) && !isset($this->decided['words_of_their_own'][$key]);
    }

    private static function read(string $written, string $quote): string
    {
        return $quote === "'" ? strtr($written, ["\\'" => "'", '\\\\' => '\\']) : stripcslashes($written);
    }

    private static function quoted(string $text, string $quote): string
    {
        return $quote . addcslashes($text, $quote === '"' ? '"\\$' : "'\\") . $quote;
    }
}
