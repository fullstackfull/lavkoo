<?php

namespace App\Services\Search;

use App\Contracts\Repositories\BusinessSettingRepositoryInterface;

/** What the shop says about the words of its search: which mean the same, and whether a letter may be wrong. */
class WordsOfTheSearch
{
    private const ASKED_ABOUT = 8;

    public function __construct(
        private readonly EqualWords                         $equalWords,
        private readonly NearWords                          $nearWords,
        private readonly ProductSearchService               $search,
        private readonly BusinessSettingRepositoryInterface $settings,
    )
    {
    }

    /**
     * @param  iterable<string>  $unanswered  what was looked for and not found, the most wanted first
     * @return array{equal_words: string, forgives_a_letter: bool, unanswered: list<string>}
     */
    public function toShow(iterable $unanswered): array
    {
        return [
            'equal_words' => $this->equalWords->written(),
            'forgives_a_letter' => $this->nearWords->areAskedFor(),
            // A word may have been answered since: the product came, or somebody has said what it means.
            'unanswered' => collect($unanswered)->take(self::ASKED_ABOUT * 3)->filter(fn (string $word): bool => $this->search->found($word) === [])->take(self::ASKED_ABOUT)->values()->all(),
        ];
    }

    /** @param  array<int, array{word: string, as?: string|null}>  $same  words that found nothing, each with what it means */
    public function save(string $equalWords, array $same, bool $forgivesALetter): void
    {
        $lines = preg_split('/\R/u', $equalWords) ?: [];
        foreach ($same as $one) {
            if (trim((string) ($one['as'] ?? '')) !== '') {
                $lines[] = str_replace('=', ' ', $one['word']) . ' = ' . $one['as'];
            }
        }
        $lines = array_unique(array_filter(array_map(trim(...), $lines), static fn (string $line): bool => $line !== ''));

        $this->settings->updateOrInsert(type: EqualWords::SETTING, value: implode("\n", array_slice($lines, 0, EqualWords::MOST_LINES)));
        $this->settings->updateOrInsert(type: NearWords::SETTING, value: $forgivesALetter ? '1' : '0');
    }
}
