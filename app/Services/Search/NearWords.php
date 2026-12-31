<?php

namespace App\Services\Search;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The words of the catalogue that are one letter away from a word it does not hold: a letter too many, one missing, one instead of another,
 * or two that changed places. The words are those of the names, brands, categories and tags, not of the descriptions.
 */
class NearWords
{
    public const SETTING = 'search_forgives_a_letter';

    /** A shorter word is a letter away from too many others. */
    private const SHORTEST = 4;

    private const MOST = 8;

    private const KEPT_AS = 'words_a_search_may_have_meant';

    public function __construct(private readonly ArabicTextNormalizer $normalizer)
    {
    }

    public function areAskedFor(): bool
    {
        try {
            return (string) (getWebConfig(name: self::SETTING) ?? '1') !== '0';
        } catch (Throwable) {
            return true;
        }
    }

    /** @return list<string> the most used first; none for a short word and for one with a digit, because the neighbour of a code is another product */
    public function to(string $word): array
    {
        $word = $this->normalizer->bare($word);
        $letters = mb_str_split($word);
        if (count($letters) < self::SHORTEST || preg_match('/\d/', $word) === 1) {
            return [];
        }

        $near = [];
        foreach ($this->known() as $known => $times) {
            if (abs(strlen((string) $known) - strlen($word)) <= 4 && self::areALetterApart($letters, mb_str_split((string) $known))) {
                $near[$known] = $times;
            }
        }
        arsort($near);

        return array_map(strval(...), array_slice(array_keys($near), 0, self::MOST));
    }

    /**
     * @param  list<string>  $one
     * @param  list<string>  $other
     */
    private static function areALetterApart(array $one, array $other): bool
    {
        if (abs(count($one) - count($other)) > 1) {
            return false;
        }
        while ($one !== [] && $other !== [] && end($one) === end($other)) {
            array_pop($one);
            array_pop($other);
        }
        $same = 0;
        while (isset($one[$same], $other[$same]) && $one[$same] === $other[$same]) {
            $same++;
        }
        $one = array_slice($one, $same);
        $other = array_slice($other, $same);

        return max(count($one), count($other)) === 1
            || (count($one) === 2 && count($other) === 2 && $one[0] === $other[1] && $one[1] === $other[0]);
    }

    /** @return array<string, int> each word and in how many rows it stands; read again once a product has been indexed */
    private function known(): array
    {
        $newest = (int) DB::table('product_search_index')->max('id');
        $kept = Cache::get(self::KEPT_AS);
        if (is_array($kept) && ($kept['newest'] ?? null) === $newest) {
            return $kept['words'];
        }

        $words = [];
        foreach (DB::table('product_search_index')->select('words_normalized')->whereNotNull('words_normalized')->cursor() as $row) {
            foreach (explode(' ', (string) $row->words_normalized) as $word) {
                if (mb_strlen($word) >= self::SHORTEST - 1 && preg_match('/\d/', $word) === 0) {
                    $words[$word] = ($words[$word] ?? 0) + 1;
                }
            }
        }
        Cache::put(self::KEPT_AS, ['newest' => $newest, 'words' => $words], now()->addDay());

        return $words;
    }
}
