<?php

namespace App\Services\Panel;

use Closure;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

/**
 * The order the rows of a list stand in once somebody has pressed the name of a column.
 *
 * The address says it in one word, `sorted=amount` for the lowest first and `sorted=-amount` for the highest first. What may be asked for is the closed
 * list the page gives: a name the page does not know, or a list in its place, leaves the page in its own order, and a column of the table is never taken
 * from the address.
 */
final readonly class OrderOfAList
{
    public const ASKED_AS = 'sorted';

    /** What a column holds: it decides which way the first press turns the list, and how the two ways are called. */
    public const DAYS = 'days';
    public const FIGURES = 'figures';
    public const NAMES = 'names';
    public const LAST_DAYS = 'last days';

    /**
     * @param array<string, array{0: string|Builder, 1: string}> $columns
     * @param list<string> $insteadOf
     */
    private function __construct(private array $columns, public ?string $column, public bool $isTurned, private ?string $byItself, private array $insteadOf)
    {
    }

    /**
     * @param array<string, array{0: string|Builder, 1: string}|null> $columns by the name in the address: the column of the table (or a query that answers with one figure
     *                                                                         for a row), and what it holds; null leaves the column out
     * @param string|null $byItself the order the page stands in when nobody asks, written as in the address ("-number"); null where no column says it
     * @param list<string> $insteadOf what ordered this list in its address before; a press of a column takes it out
     */
    public static function asked(Request $request, array $columns, ?string $byItself = null, array $insteadOf = []): self
    {
        $columns = array_filter($columns);
        $asked = $request->input(self::ASKED_AS);
        $name = is_string($asked) ? ltrim($asked, '-') : null;
        $isKnown = $name !== null && isset($columns[$name]);
        $stands = $isKnown ? $asked : $byItself;

        return new self(
            columns: $columns,
            column: $stands === null ? null : ltrim($stands, '-'),
            isTurned: $stands !== null && str_starts_with($stands, '-'),
            byItself: $byItself,
            insteadOf: $insteadOf,
        );
    }

    /**
     * What a repository takes. Rows that are alike in the column stand by their number, so that none is on two pages or on none.
     *
     * @param array<string, string> $otherwise the order of the page itself
     *
     * @return array<string, string>
     */
    public function orderBy(array $otherwise = ['id' => 'desc'], string $number = 'id'): array
    {
        if (!$this->isAsked()) {
            return $otherwise;
        }

        $direction = $this->isTurned ? 'desc' : 'asc';

        return [$this->columns[$this->column][0] => $direction, $number => $direction];
    }

    /** The rows of a query in the order that was asked for. The query keeps its own where nothing was. */
    public function of(EloquentBuilder $rows, string $number = 'id'): EloquentBuilder
    {
        if (!$this->isAsked()) {
            return $rows;
        }

        $direction = $this->isTurned ? 'desc' : 'asc';

        return $rows->reorder(column: $this->columns[$this->column][0], direction: $direction)->orderBy($number, $direction);
    }

    /**
     * Rows that were read already, in the order that was asked for; rows that are alike keep the order they came in.
     *
     * @param array<string, Closure> $figures how the figure of a row is worked out, for the columns no table holds
     */
    public function ofRead(Collection $rows, array $figures = []): Collection
    {
        return $this->isAsked()
            ? $rows->sortBy(callback: $figures[$this->column] ?? $this->columns[$this->column][0], descending: $this->isTurned)->values()
            : $rows;
    }

    /** Whether the list stands in another order than its own. */
    public function isAsked(): bool
    {
        return $this->column !== null && $this->written(column: $this->column, isTurned: $this->isTurned) !== $this->byItself;
    }

    /** @return array<string, string> what an address carries for this order, nothing for the list's own */
    public function inTheAddress(): array
    {
        return $this->isAsked() ? [self::ASKED_AS => $this->written(column: $this->column, isTurned: $this->isTurned)] : [];
    }

    public function offers(string $column): bool
    {
        return isset($this->columns[$column]);
    }

    /** What the head of a column says to those who hear the page. */
    public function ariaOf(string $column): string
    {
        return $column !== $this->column ? 'none' : ($this->isTurned ? 'descending' : 'ascending');
    }

    /** The address the name of a column leads to: its own first way, then the other one, then the order of the page where no column says that. */
    public function pressed(string $column): string
    {
        $isFirstTurned = $this->firstWayIsTurned(column: $column);

        if ($column !== $this->column) {
            return $this->address(column: $column, isTurned: $isFirstTurned);
        }

        return $this->isTurned === $isFirstTurned || $this->byItself !== null
            ? $this->address(column: $column, isTurned: !$this->isTurned)
            : $this->address(column: null);
    }

    /** What the next press of the name of a column brings, in words. */
    public function wordsOfTheNext(string $column): string
    {
        $isFirstTurned = $this->firstWayIsTurned(column: $column);

        return match (true) {
            $column !== $this->column => $this->wordsOf(column: $column, isTurned: $isFirstTurned),
            $this->isTurned === $isFirstTurned, $this->byItself !== null => $this->wordsOf(column: $column, isTurned: !$this->isTurned),
            default => translate('the_usual_order'),
        };
    }

    /**
     * Every order the list offers, for the one field that stands where the heads of the columns do not.
     *
     * @param array<string, string> $names what each column is called on the page
     *
     * @return list<array{address: string, says: string, stands: bool}>
     */
    public function ways(array $names): array
    {
        $ways = $this->byItself === null ? [['address' => $this->address(column: null), 'says' => translate('the_usual_order'), 'stands' => $this->column === null]] : [];

        foreach (array_intersect_key($names, $this->columns) as $column => $name) {
            foreach ([$this->firstWayIsTurned(column: $column), !$this->firstWayIsTurned(column: $column)] as $isTurned) {
                $ways[] = [
                    'address' => $this->address(column: $column, isTurned: $isTurned),
                    'says' => $name . ': ' . $this->wordsOf(column: $column, isTurned: $isTurned),
                    'stands' => $column === $this->column && $isTurned === $this->isTurned,
                ];
            }
        }

        return $ways;
    }

    private function firstWayIsTurned(string $column): bool
    {
        return !in_array($this->columns[$column][1], [self::NAMES, self::LAST_DAYS], true);
    }

    private function wordsOf(string $column, bool $isTurned): string
    {
        return match ($this->columns[$column][1]) {
            self::DAYS => $isTurned ? translate('newest_first') : translate('oldest_first'),
            self::LAST_DAYS => $isTurned ? translate('the_last_to_end_first') : translate('the_next_to_end_first'),
            self::NAMES => $isTurned ? translate('from_the_last_letter') : translate('from_the_first_letter'),
            default => $isTurned ? translate('highest_first') : translate('lowest_first'),
        };
    }

    private function written(string $column, bool $isTurned): string
    {
        return ($isTurned ? '-' : '') . $column;
    }

    /** The page as it stands with everything else it was asked for, from its first row. */
    private function address(?string $column, bool $isTurned = false): string
    {
        $written = $column === null ? null : $this->written(column: $column, isTurned: $isTurned);
        $asked = request()->except([self::ASKED_AS, 'page', ...$this->insteadOf]) + ($written === null || $written === $this->byItself ? [] : [self::ASKED_AS => $written]);

        return rtrim(request()->url() . '?' . Arr::query($asked), '?');
    }
}
