<?php

namespace Tests\Unit\Localization;

use Lavkoo\Localization\GulfTexts;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../../scripts/localization/src/GulfTexts.php';

/**
 * A shopper of the Emirates or of Kuwait reads no English on an Arabic page where a Saudi shopper reads Arabic.
 *
 * What it finds, `php scripts/localization/give-gulf-readers-the-arabic-text.php --write` puts right. A text that belongs in Latin letters is named with its
 * reason in `scripts/localization/gulf-texts.php`.
 */
final class AGulfReaderReadsArabicWhereASaudiDoesTest extends TestCase
{
    private GulfTexts $gulf;

    protected function setUp(): void
    {
        parent::setUp();
        $this->gulf = new GulfTexts(languageFolder: dirname(__DIR__, 3) . '/resources/lang');
    }

    /** @return array<string, array{0: string}> */
    public static function readers(): array
    {
        return ['the Emirates' => ['ae'], 'Kuwait' => ['ks']];
    }

    #[DataProvider('readers')]
    public function test_nothing_a_saudi_reads_in_arabic_is_english_or_absent(string $reader): void
    {
        $unsaid = array_keys($this->gulf->unsaidFor(language: $reader));

        $this->assertSame([], array_slice($unsaid, 0, 20), count($unsaid) . " texts; run the script named above, or give the text a reason to stay");
    }

    #[DataProvider('readers')]
    public function test_a_wording_improved_for_a_saudi_is_improved_for_every_arabic_reader(string $reader): void
    {
        $older = array_keys($this->gulf->olderFor(language: $reader));

        $this->assertSame([], array_slice($older, 0, 20), count($older) . ' texts; run the script named above, or give the text words of its own');
    }

    #[DataProvider('readers')]
    public function test_a_text_fills_in_the_same_figures_as_the_saudi_one(string $reader): void
    {
        $theirs = $this->gulf->textsOf(language: $reader);
        $different = [];
        foreach ($this->gulf->textsOf(language: 'sa') as $key => $text) {
            if (isset($theirs[$key]) && self::placeholders($theirs[$key]) !== self::placeholders($text)) {
                $different[] = $key;
            }
        }

        $this->assertSame([], $different);
    }

    public function test_every_decision_is_about_a_text_that_exists_and_names_saudi_arabia_or_is_latin(): void
    {
        $saudi = $this->gulf->textsOf(language: 'sa');

        foreach (require dirname(__DIR__, 3) . '/scripts/localization/gulf-texts.php' as $decisions) {
            foreach ($decisions as $key => $why) {
                $this->assertArrayHasKey($key, $saudi);
                $this->assertNotSame('', trim($why), $key);
            }
        }
    }

    /** @return list<string> */
    private static function placeholders(string $text): array
    {
        preg_match_all('/(?<![\w:\/]):[a-z][a-z_]*/', $text, $found);
        sort($found[0]);

        return $found[0];
    }
}
