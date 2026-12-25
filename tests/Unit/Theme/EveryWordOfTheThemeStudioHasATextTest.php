<?php

namespace Tests\Unit\Theme;

use App\Services\Theme\Experience\ExperienceContract;
use App\Services\Theme\Experience\ExperiencePresets;
use App\Services\Theme\PublishValidator;
use App\Services\Theme\Studio\ThemeStudioWords;
use App\Services\Theme\ThemeCopyToMarket;
use FilesystemIterator;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use Tests\TestCase;

/**
 * Whoever edits a look reads every word of the studio in their own language.
 *
 * The words are keys made from the contract, and `translate()` answers a key it does not know with the key itself, so they are read from the
 * contract and held against the two files of each language.
 */
class EveryWordOfTheThemeStudioHasATextTest extends TestCase
{
    /** @return array<string, array{0: string}> */
    public static function everyLanguage(): array
    {
        $languages = [];
        foreach (new FilesystemIterator(dirname(__DIR__, 3) . '/resources/lang') as $entry) {
            if (is_file($entry->getPathname() . '/new-messages.php')) {
                $languages[$entry->getFilename()] = [$entry->getFilename()];
            }
        }
        ksort($languages);

        return $languages;
    }

    #[DataProvider('everyLanguage')]
    public function test_every_word_has_a_text_in_this_language(string $language): void
    {
        $texts = (include base_path("resources/lang/{$language}/messages.php")) + (include base_path("resources/lang/{$language}/new-messages.php"));

        $this->assertSame([], array_values(array_filter(
            $this->everyWord(),
            static fn (string $key): bool => !is_string($texts[$key] ?? null) || trim($texts[$key]) === '',
        )), "these are shown as bare keys to somebody who reads the studio in {$language}");
    }

    public function test_the_words_are_really_read_from_the_contract(): void
    {
        $words = $this->everyWord();

        foreach (['look_group_glass', 'look_blur', 'look_option_elegant', 'theme_engine', 'pure_ivory', 'section_not_found', 'raise_the_glass_opacity_in_the_look_panel'] as $one) {
            $this->assertContains($one, $words, "{$one} is not among the words, so one of the places they come from is no longer read");
        }
        $this->assertGreaterThan(120, count($words));
    }

    /** @return list<string> */
    private function everyWord(): array
    {
        $studio = new ReflectionClass(ThemeStudioWords::class);
        $words = array_values($studio->getConstant('SENTENCES'));
        $words = [...$words, ...array_map(static fn (string $group): string => 'look_group_' . $group, $studio->getConstant('GROUPS'))];
        $words = [...$words, ...array_map(static fn (string $option): string => 'look_option_' . $option, ThemeStudioWords::choices())];

        foreach (ExperienceContract::groups() as $fields) {
            $words = [...$words, ...array_map(static fn (string $field): string => 'look_' . $field, array_keys($fields))];
        }
        foreach (ExperiencePresets::all() as $preset) {
            $words = [...$words, $preset['label'], $preset['hint']];
        }

        return array_values(array_unique([...$words, ...$this->refusalsOfACopy(), ...$this->findingsAboutTheLook()]));
    }

    /** @return list<string> */
    private function refusalsOfACopy(): array
    {
        preg_match_all("/(?:return|'refused' =>|=>) '([a-z]+(?:_[a-z]+){2,})'/", $this->sourceOf(ThemeCopyToMarket::class), $keys);

        return array_values(array_diff($keys[1], ['catalogue_not_checked']));
    }

    /** @return list<string> */
    private function findingsAboutTheLook(): array
    {
        preg_match_all("/lookFinding\\(self::\\w+, '(\\w+)',\\s*'(\\w+)'/", $this->sourceOf(PublishValidator::class), $keys);

        return [...$keys[1], ...$keys[2]];
    }

    private function sourceOf(string $service): string
    {
        return (string) file_get_contents((string) (new ReflectionClass($service))->getFileName());
    }
}
