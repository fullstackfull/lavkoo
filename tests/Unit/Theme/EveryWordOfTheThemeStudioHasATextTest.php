<?php

namespace Tests\Unit\Theme;

use App\Services\Theme\Experience\ExperienceContract;
use App\Services\Theme\PublishValidator;
use App\Services\Theme\Studio\ThemeStudioWords;
use App\Services\Theme\ThemeCopyToMarket;
use FilesystemIterator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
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

    #[TestWith(['sa'])]
    #[TestWith(['ae'])]
    #[TestWith(['ks'])]
    public function test_a_word_of_the_look_is_arabic_for_who_reads_arabic(string $language): void
    {
        $texts = (include base_path("resources/lang/{$language}/messages.php")) + (include base_path("resources/lang/{$language}/new-messages.php"));

        $this->assertSame([], array_values(array_filter(
            $this->everyWord(),
            static fn (string $key): bool => str_starts_with($key, 'look_') && ($texts[$key] ?? null) === ucfirst(str_replace('_', ' ', $key)),
        )), 'the server wrote these keys down by itself, and nobody gave them a text');
    }

    public function test_the_words_are_really_read_from_the_contract(): void
    {
        $words = $this->everyWord();

        foreach (['look_group_glass', 'look_blur', 'look_option_elegant', 'reset_the_whole_look', 'section_not_found', 'raise_the_glass_opacity_in_the_look_panel'] as $one) {
            $this->assertContains($one, $words, "{$one} is not among the words, so one of the places they come from is no longer read");
        }
        $this->assertGreaterThan(120, count($words));
    }

    /** A script asks for a word by its key; one the page was not given would be shown as `undefined`. */
    public function test_a_script_of_the_editor_asks_only_for_words_the_page_gives_it(): void
    {
        $studio = new ReflectionClass(ThemeStudioWords::class);

        foreach (['builder.js' => 'BUILDER', 'media.js' => 'MEDIA', 'workshop.js' => 'WORKSHOP'] as $script => $list) {
            preg_match_all('/(?<!\.)\bwords(?:\.|\[")([A-Za-z0-9_]+)/', (string) file_get_contents(resource_path("assets/lavkoo/{$script}")), $keys);

            $this->assertNotSame([], $keys[1], "{$script} asks for no word at all, so this test reads it wrongly");
            $this->assertSame([], array_values(array_diff(array_unique($keys[1]), $studio->getConstant($list))), $script);
        }
    }

    /** @return list<string> */
    private function everyWord(): array
    {
        $studio = new ReflectionClass(ThemeStudioWords::class);
        $words = [...array_values($studio->getConstant('SENTENCES')), ...$studio->getConstant('BUILDER'), ...$studio->getConstant('MEDIA'), ...$studio->getConstant('WORKSHOP')];
        $words = [...$words, ...array_map(static fn (string $group): string => 'look_group_' . $group, $studio->getConstant('GROUPS'))];
        $words = [...$words, ...array_map(static fn (string $option): string => 'look_option_' . $option, ThemeStudioWords::choices())];

        foreach (ExperienceContract::groups() as $fields) {
            $words = [...$words, ...array_map(static fn (string $field): string => 'look_' . $field, array_keys($fields))];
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
