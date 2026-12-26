<?php

namespace Tests\Unit\Localization;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Finder\SplFileInfo;
use Tests\TestCase;

/** The sheets a panel exports and the page of one address of the API were read in English on an Arabic panel: their words had no text. */
final class EveryWordOfTheSheetsHasATextTest extends TestCase
{
    /** @return array<string, array{0: string}> */
    public static function languages(): array
    {
        return ['Saudi' => ['sa'], 'Emirati' => ['ae'], 'Kuwaiti' => ['ks']];
    }

    #[DataProvider('languages')]
    public function test_every_word_is_said_in_arabic(string $language): void
    {
        $texts = include(base_path("resources/lang/$language/messages.php"));
        $texts += include(base_path("resources/lang/$language/new-messages.php"));

        $unsaid = array_filter($this->words(), static fn (string $word): bool => !preg_match('/\p{Arabic}/u', $texts[$word] ?? ''));

        $this->assertSame([], array_values($unsaid));
    }

    /** @return list<string> only the words written out in the page; a word put together while it is shown is not found here */
    private function words(): array
    {
        $words = [];
        foreach (Finder::create()->files()->in(resource_path('views/file-exports'))->append([new SplFileInfo(resource_path('views/admin-views/telemetry/developer-endpoint.blade.php'), '', '')]) as $page) {
            preg_match_all("/translate\(\s*'((?:[^'\\\\]|\\\\.)*)'\s*\)/", $page->getContents(), $found);
            $words = [...$words, ...$found[1]];
        }

        return array_values(array_unique(array_map(static fn (string $word): string => str_replace(' ', '_', stripslashes($word)), $words)));
    }
}
