<?php

namespace Tests\Unit\Localization;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * A word is asked for in several spellings of its key ("Details", "details"), and a reader must not see which one a page happened to use.
 * The tanwin stands before its alif, as in most of the texts: a search for a word finds it only when it is written one way.
 */
class TheArabicTextsSpellAWordOneWayTest extends TestCase
{
    private const TANWIN_BEHIND_ITS_ALIF = "\u{0627}\u{064B}";

    /** Spellings of one key that carry two meanings. */
    private const TWO_MEANINGS = [
        'items' => 'what a folder holds, and the products of an order',
        'support_ticket' => 'the name of the page with all of them, and one of them',
        'withdrawn' => 'money taken out, and a bidder who stepped back from an auction',
        'section' => 'a kind of thing, and the beginning of "the section 2"',
    ];

    /** What the shop was built from is told to nobody who reads a page. */
    private const FORMER_NAME = '/\b(6|six) ?vall?e?y\b|6 ?amtech/i';

    public static function arabicLanguages(): array
    {
        return [['sa'], ['ae'], ['ks']];
    }

    #[DataProvider('arabicLanguages')]
    public function test_the_tanwin_stands_before_its_alif(string $language): void
    {
        $texts = $this->texts(language: $language);

        $this->assertSame([], array_keys(array_filter($texts, static fn (string $text): bool => str_contains($text, self::TANWIN_BEHIND_ITS_ALIF))));
    }

    public function test_two_spellings_of_a_key_say_the_same(): void
    {
        $texts = $this->texts(language: 'sa');
        $said = [];
        foreach ($this->keysAskedFor() as $key) {
            if (isset($texts[$key])) {
                $said[strtolower(rtrim($key, '.!?_ '))][$key] = preg_replace('~[ .!؟?]+$~u', '', trim($texts[$key]));
            }
        }
        $different = array_filter($said, static fn (array $spellings): bool => count(array_unique($spellings)) > 1);

        $this->assertSame([], array_diff_key($different, self::TWO_MEANINGS));
    }

    #[DataProvider('arabicLanguages')]
    public function test_the_former_name_is_said_in_no_text(string $language): void
    {
        foreach ([$language, 'en', 'bd', 'es', 'in'] as $read) {
            $this->assertSame([], array_filter($this->texts(language: $read), static fn (string $text): bool => preg_match(self::FORMER_NAME, $text) === 1), $read);
        }
    }

    public function test_the_name_of_the_platform_is_shown_without_the_former_one_and_without_the_time_behind_it(): void
    {
        $shown = static function (string $written): string {
            $before = $_ENV['APP_NAME'] ?? null;
            $_ENV['APP_NAME'] = $_SERVER['APP_NAME'] = $written;
            putenv("APP_NAME=$written");
            try {
                return (require base_path('config/app.php'))['name'];
            } finally {
                $_ENV['APP_NAME'] = $_SERVER['APP_NAME'] = (string) $before;
                putenv("APP_NAME=$before");
            }
        };

        $this->assertSame(['LAVKOO', 'LAVKOO', 'My shop 24'], [$shown('6valley1766900000'), $shown('LAVKOO1766900000'), $shown('My shop 24')]);
    }

    /** @return array<string, string> */
    private function texts(string $language): array
    {
        return array_filter([...require base_path("resources/lang/$language/messages.php"), ...require base_path("resources/lang/$language/new-messages.php")], is_string(...));
    }

    /** @return list<string> */
    private function keysAskedFor(): array
    {
        $keys = [];
        foreach ((new Finder)->files()->in([base_path('app'), base_path('Modules'), base_path('resources/views'), base_path('resources/themes')])->name('*.php') as $file) {
            preg_match_all('/translate\((?:key: *)?[\'"]([^\'"]+)[\'"]/', $file->getContents(), $found);
            $keys = [...$keys, ...$found[1]];
        }

        return array_values(array_unique($keys));
    }
}
