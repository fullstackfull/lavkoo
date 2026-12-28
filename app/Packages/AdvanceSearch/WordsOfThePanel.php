<?php

declare(strict_types=1);

namespace App\Packages\AdvanceSearch;

/**
 * What the words of the panel say in the language of its reader, and whether what was typed stands in them.
 *
 * The language files are read as they are at the moment of the search, so a word that is changed on the screen of the languages is found at once. A word is
 * found by its English text too, which is what an owner who learned the panel in English types.
 */
final class WordsOfThePanel
{
    /** @var array<string, string> */
    private readonly array $words;

    /** @var array<string, bool> */
    private array $answers = [];

    /** @param list<string> $typed */
    public function __construct(string $language, private readonly array $typed)
    {
        $files = array_filter(glob(base_path('resources/lang/' . $language . '/{messages,new-messages}.php'), GLOB_BRACE) ?: [], is_file(...));
        $this->words = array_replace([], ...array_reverse(array_map(messagesOfLanguageFile(...), $files)));
    }

    /** The text of a word, asked for the way translate() asks for it; a word the language does not know is not written into its file. */
    public function say(string $key): string
    {
        $key = str_replace(['"', ' '], ['', '_'], $key);

        return ucfirst((string) ($this->words[$key] ?? str_replace('_', ' ', removeSpecialCharacters($key))));
    }

    public function holdWhatWasTyped(string $key): bool
    {
        return $this->answers[$key] ??= TypedWords::allStandIn(text: $this->say(key: $key), words: $this->typed)
            || TypedWords::allStandIn(text: str_replace('_', ' ', $key), words: $this->typed);
    }

    /** @param iterable<string> $keys the first of them that holds what was typed, or null */
    public function firstThatHoldsWhatWasTyped(iterable $keys): ?string
    {
        foreach ($keys as $key) {
            if ($this->holdWhatWasTyped(key: $key)) {
                return $key;
            }
        }

        return null;
    }
}
