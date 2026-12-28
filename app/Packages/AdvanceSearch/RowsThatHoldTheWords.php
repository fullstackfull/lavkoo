<?php

declare(strict_types=1);

namespace App\Packages\AdvanceSearch;

use App\Models\Translation;
use App\Models\User;
use App\Services\Staff\StaffSearchHits;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * The rows of one kind that hold what was typed into the search of the panel, the best ones first.
 *
 * The database is asked at the moment of the search, so a row written a minute ago is found and one whose name was changed is found by the new
 * name, and an employee who works with some countries only is answered from the rows of those countries. Every typed word has to stand somewhere
 * in the row, in any order: "vitamin serum" finds "Serum with vitamin C" ({@see TypedWords}).
 */
final class RowsThatHoldTheWords
{
    /** How many rows of a kind the window shows; the list of the kind, which the window leads to, shows them all. */
    public const AT_MOST = 6;

    private const COLUMNS_OF_NUMBERS = ['id', 'order_id', 'order_amount'];

    public function __construct(private readonly StaffSearchHits $staffHits)
    {
    }

    /**
     * @param array<string, mixed> $kind a kind of `ModelsWithRoutesTrait::getModels()`
     * @param list<string>|null $countries the countries of a restricted employee, or null for everybody else
     * @return Collection<int, Model> one row more than AT_MOST when there are more than the window shows
     */
    public function of(array $kind, string $typed, ?array $countries): Collection
    {
        $words = TypedWords::of(typed: $typed);
        if ($words === []) {
            return collect();
        }

        $rows = $this->rowsOf(kind: $kind, countries: $countries, words: $words)->limit(self::AT_MOST + 1)->get();
        if ($rows->count() > self::AT_MOST) {
            $rows = $this->rowOfTheNumber(kind: $kind, countries: $countries, words: $words)
                ->concat($this->rowsOf(kind: $kind, countries: $countries, words: $words, fromTheStartOfAWord: true)->limit(self::AT_MOST)->get())
                ->concat($rows)
                ->unique(static fn (Model $row): mixed => $row->getKey())
                ->take(self::AT_MOST + 1);
        }

        $isTheNumber = static fn (Model $row): bool => (string) $row->getKey() === implode(' ', $words);

        return $rows->sortByDesc($isTheNumber)->values();
    }

    /** @param list<string> $words */
    private function rowOfTheNumber(array $kind, ?array $countries, array $words): Collection
    {
        return count($words) === 1 && $this->isAnId(word: $words[0])
            ? $this->everyRow(kind: $kind, countries: $countries)->whereKey((int) $words[0])->get()
            : collect();
    }

    /** @param list<string> $words */
    private function rowsOf(array $kind, ?array $countries, array $words, bool $fromTheStartOfAWord = false): Builder
    {
        $rows = $this->everyRow(kind: $kind, countries: $countries);
        foreach ($words as $word) {
            $this->thatHold(rows: $rows, kind: $kind, word: $word, fromTheStartOfAWord: $fromTheStartOfAWord, countries: $countries);
        }

        return $rows->orderByDesc($rows->getModel()->getQualifiedKeyName());
    }

    private function everyRow(array $kind, ?array $countries): Builder
    {
        $rows = $kind['model']::query()->where($kind['only'] ?? []);
        $this->staffHits->narrow(rows: $rows, model: $kind['model'], countries: $countries);

        return $kind['model'] === User::class ? $rows->withoutTheTillsOwnAccount() : $rows;
    }

    /** @param list<string>|null $countries */
    private function thatHold(Builder $rows, array $kind, string $word, bool $fromTheStartOfAWord, ?array $countries): void
    {
        $table = $rows->getModel()->getTable();

        $rows->where(function (Builder $either) use ($kind, $word, $fromTheStartOfAWord, $countries, $table): void {
            $either->whereRaw('1 = 0');
            foreach ($kind['column'] ?? [] as $column) {
                $this->orHolds(either: $either, column: "{$table}.{$column}", word: $word, fromTheStartOfAWord: $fromTheStartOfAWord);
            }
            foreach (['id', ...$kind['whole'] ?? []] as $column) {
                $either->when($this->canStandIn(column: $column, word: $word), static fn (Builder $either) => $either->orWhere("{$table}.{$column}", $word));
            }
            if (isset($kind['names'])) {
                $either->orWhereIn("{$table}.id", $this->rowsNamedInAnyLanguage(kind: $kind, word: $word, fromTheStartOfAWord: $fromTheStartOfAWord));
            }
            foreach ($kind['through'] ?? [] as $other) {
                $others = $this->everyRow(kind: $other, countries: $countries)->select($other['leads_by']);
                $this->thatHold(rows: $others, kind: $other, word: $word, fromTheStartOfAWord: $fromTheStartOfAWord, countries: $countries);
                $either->orWhereIn("{$table}.id", $others);
            }
        });
    }

    private function rowsNamedInAnyLanguage(array $kind, string $word, bool $fromTheStartOfAWord): Builder
    {
        return Translation::query()->select('translationable_id')
            ->where('translationable_type', $kind['model'])
            ->whereIn('key', $kind['names'])
            ->where(fn (Builder $either) => $this->orHolds(either: $either, column: 'translations.value', word: $word, fromTheStartOfAWord: $fromTheStartOfAWord));
    }

    private function orHolds(Builder $either, string $column, string $word, bool $fromTheStartOfAWord): void
    {
        $written = $either->getQuery()->getGrammar()->wrap($column);
        $isArabic = preg_match('/\p{Arabic}/u', $word) === 1;
        foreach ($isArabic ? TypedWords::ONE_SPELLING : [] as $letter => $spelling) {
            $written = "replace({$written}, '{$letter}', '{$spelling}')";
        }

        $word = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], strtr($word, TypedWords::ONE_SPELLING));
        foreach ($fromTheStartOfAWord ? ["{$word}%", "% {$word}%"] : ["%{$word}%"] as $pattern) {
            $either->orWhereRaw("{$written} like ? escape '!'", [$pattern]);
        }
    }

    /** A column of numbers is not asked for a word: the database would read the word as zero and answer with every row that holds none. */
    private function canStandIn(string $column, string $word): bool
    {
        return match (true) {
            $column === 'id' => $this->isAnId(word: $word),
            in_array($column, self::COLUMNS_OF_NUMBERS, true) => is_numeric($word),
            default => true,
        };
    }

    private function isAnId(string $word): bool
    {
        return preg_match('/^[1-9]\d{0,17}$/', $word) === 1;
    }
}
