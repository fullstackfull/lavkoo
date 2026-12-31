<?php

namespace App\Services\Catalogue;

use App\Models\Product;
use App\Models\ProductFact;
use App\Models\ProductFactChoice;
use App\Models\ProductFactValue;
use App\Services\Localization\WordsInLanguages;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What the products tell of themselves in fields of their own. The forms ask for it, the page of a product, the app and the filters read it, and
 * a sheet of products brings it in; each of them through here. Off, nothing is asked and nothing is told, and what was written stays.
 */
#[Singleton]
final class ProductFacts
{
    public const SETTING = 'product_facts_status';
    /** What a form posts, and beside it that it asked: a form that does not know of the facts changes none. */
    public const FIELD = 'facts';
    public const ASKED = 'facts_asked';
    public const COLUMN = 'fact: ';
    private const BETWEEN_CHOICES = '|';
    private const LONGEST_TEXT = 5000;

    private ?Collection $facts = null;

    public function areOn(): bool
    {
        return (bool) getWebConfig(name: self::SETTING);
    }

    /** @return Collection<int, ProductFact> those the shop asks for, in their order; none while it is off */
    public function asked(): Collection
    {
        return $this->facts ??= $this->areOn()
            ? ProductFact::query()->where('is_on', true)->with('choices')->orderBy('place')->orderBy('id')->get()
            : new Collection();
    }

    public function forget(): void
    {
        $this->facts = null;
    }

    /** @return list<array{id: int, name: string, kind: string, text: string, choices: list<array{id: int, name: string}>}> */
    public function of(Product $product): array
    {
        $facts = $this->asked()->filter(static fn (ProductFact $fact): bool => $fact->isToldIn(categoryId: $product->category_id));
        if ($facts->isEmpty()) {
            return [];
        }
        $values = $this->writtenOn(productId: $product->id);

        return $facts->map(static function (ProductFact $fact) use ($values): array {
            $written = $values->where('product_fact_id', $fact->id);
            $choices = $fact->hasChoices() ? $fact->choices->whereIn('id', $written->pluck('product_fact_choice_id')) : new Collection();

            return [
                'id' => $fact->id,
                'name' => $fact->told(),
                'kind' => $fact->kind,
                'text' => $fact->hasChoices() ? '' : WordsInLanguages::told(words: $written->first()?->words),
                'choices' => $choices->map(static fn (ProductFactChoice $choice): array => ['id' => $choice->id, 'name' => $choice->told()])->values()->all(),
            ];
        })->filter(static fn (array $told): bool => $told['text'] !== '' || $told['choices'] !== [])->values()->all();
    }

    /** @return Collection<int, ProductFactValue> nothing is looked for while the shop asks for nothing */
    public function writtenOn(int|string|null $productId): Collection
    {
        return $productId && $this->asked()->isNotEmpty() ? ProductFactValue::query()->where('product_id', $productId)->get() : new Collection();
    }

    /** What a form of a product sent. */
    public function keepWhatWasPosted(object $request, int|string $productId): void
    {
        if ($request[self::ASKED] ?? false) {
            $this->keep(productId: (int) $productId, written: (array) ($request[self::FIELD] ?? []));
        }
    }

    /** @param array<int|string, array{choices?: list<int|string>, words?: array<string, string>}> $written by the number of the fact; what is left out is taken away, for the facts the shop asks for */
    public function keep(int $productId, array $written): void
    {
        $rows = [];
        foreach ($this->asked() as $fact) {
            $answer = is_array($written[$fact->id] ?? null) ? $written[$fact->id] : [];
            foreach ($fact->hasChoices() ? array_intersect($fact->choices->modelKeys(), array_map(intval(...), (array) ($answer['choices'] ?? []))) : [] as $choiceId) {
                $rows[] = ['product_id' => $productId, 'product_fact_id' => $fact->id, 'product_fact_choice_id' => $choiceId, 'words' => null];
            }
            $words = $fact->hasChoices() ? [] : WordsInLanguages::written(words: (array) ($answer['words'] ?? []));
            if ($words !== []) {
                $rows[] = ['product_id' => $productId, 'product_fact_id' => $fact->id, 'product_fact_choice_id' => null, 'words' => array_map(static fn (string $text): string => mb_substr($text, 0, self::LONGEST_TEXT), $words)];
            }
        }

        DB::transaction(function () use ($productId, $rows): void {
            ProductFactValue::query()->where('product_id', $productId)->whereIn('product_fact_id', $this->asked()->modelKeys())->delete();
            foreach ($rows as $row) {
                ProductFactValue::query()->create($row);
            }
        });
    }

    /** @return array<string, string> the columns of a sheet, each with an example: one for a fact of choices, one for each language of a text */
    public function columns(): array
    {
        $columns = [];
        foreach ($this->asked() as $fact) {
            if ($fact->hasChoices()) {
                $columns[self::COLUMN . $this->nameInASheet(names: $fact->names)] = $fact->choices->take(2)->map(fn (ProductFactChoice $choice): string => $this->nameInASheet(names: $choice->names))->implode(self::BETWEEN_CHOICES);
                continue;
            }
            foreach (webConfigList(name: 'pnc_language') ?: ['en'] as $language) {
                $columns[self::COLUMN . $this->nameInASheet(names: $fact->names) . ' (' . $language . ')'] = '';
            }
        }

        return $columns;
    }

    /** @param array<string, mixed> $row one line of a sheet @return array<int, array{choices?: list<int>, words?: array<string, string>}> */
    public function readFromASheet(array $row): array
    {
        $written = [];
        foreach ($this->asked() as $fact) {
            $column = self::COLUMN . $this->nameInASheet(names: $fact->names);
            if ($fact->hasChoices()) {
                $named = self::choicesNamedIn(cell: (string) ($row[$column] ?? ''));
                $written[$fact->id]['choices'] = $fact->choices->filter(static fn (ProductFactChoice $choice): bool => array_intersect(array_map(mb_strtolower(...), WordsInLanguages::written(words: $choice->names)), $named) !== [])->modelKeys();
                continue;
            }
            foreach (webConfigList(name: 'pnc_language') ?: ['en'] as $language) {
                $written[$fact->id]['words'][$language] = (string) ($row[$column . ' (' . $language . ')'] ?? '');
            }
        }

        return $written;
    }

    /** @param list<int> $productIds in the order of the lines @param list<array<int, array{choices?: list<int>, words?: array<string, string>}>> $rows what {@see readFromASheet} read of each line */
    public function keepWhatASheetBrought(array $productIds, array $rows): void
    {
        foreach ($this->asked()->isEmpty() ? [] : array_values($productIds) as $line => $productId) {
            $this->keep(productId: (int) $productId, written: $rows[$line] ?? []);
        }
    }

    /** @return array<string, string> what stands on a product, by the columns of a sheet */
    public function asInASheet(Product $product): array
    {
        $values = $this->writtenOn(productId: $product->id);
        $cells = [];
        foreach ($values->isEmpty() ? [] : $this->asked() as $fact) {
            $column = self::COLUMN . $this->nameInASheet(names: $fact->names);
            $written = $values->where('product_fact_id', $fact->id);
            if ($fact->hasChoices()) {
                $cells[$column] = $fact->choices->whereIn('id', $written->pluck('product_fact_choice_id'))->map(fn (ProductFactChoice $choice): string => $this->nameInASheet(names: $choice->names))->implode(self::BETWEEN_CHOICES);
                continue;
            }
            foreach ($written->first()?->words ?? [] as $language => $text) {
                $cells[$column . ' (' . $language . ')'] = $text;
            }
        }

        return array_filter($cells, static fn (string $cell): bool => $cell !== '');
    }

    /** Whether the shop has every choice a cell of a sheet names. A text may say anything. */
    public function hasWhatACellNames(string $column, string $cell): bool
    {
        $fact = $this->asked()->first(fn (ProductFact $fact): bool => $fact->hasChoices() && self::COLUMN . $this->nameInASheet(names: $fact->names) === $column);
        $known = $fact?->choices->flatMap(static fn (ProductFactChoice $choice): array => array_values(WordsInLanguages::written(words: $choice->names)))->map(static fn (string $name): string => mb_strtolower($name))->all() ?? [];

        return $fact === null || array_diff(self::choicesNamedIn(cell: $cell), $known) === [];
    }

    /** @param array<string, string> $cells the columns a line of a sheet changes; what the others hold stays */
    public function keepWhatALineBrought(Product $product, array $cells): void
    {
        $brought = array_filter($cells, static fn (string $column): bool => str_starts_with($column, self::COLUMN), ARRAY_FILTER_USE_KEY);
        if ($brought !== []) {
            $this->keep(productId: $product->id, written: $this->readFromASheet(row: $brought + $this->asInASheet(product: $product)));
        }
    }

    /** @return list<string> */
    private static function choicesNamedIn(string $cell): array
    {
        return array_values(array_filter(array_map(static fn (string $name): string => mb_strtolower(trim($name)), explode(self::BETWEEN_CHOICES, $cell)), static fn (string $name): bool => $name !== ''));
    }

    /** @param list<string> $choices what a customer chose, by number @return list<list<int>> of each fact its chosen ones; a number that is none of the filters is left out */
    public function chosen(array $choices): array
    {
        return $choices === [] ? [] : $this->filters()->map(static fn (ProductFact $fact): array => array_values(array_intersect($fact->choices->modelKeys(), array_map(intval(...), $choices))))
            ->filter(static fn (array $ofOneFact): bool => $ofOneFact !== [])->values()->all();
    }

    /** @return list<array{id: int, name: string, choices: list<array{id: int, name: string}>}> what a list can be narrowed by, read from the products that stand in it */
    public function choicesIn(Builder $products): array
    {
        $filters = $this->filters();
        if ($filters->isEmpty()) {
            return [];
        }
        $told = ProductFactValue::query()->whereIn('product_fact_id', $filters->modelKeys())->whereIn('product_id', (clone $products)->select('products.id'))->distinct()->pluck('product_fact_choice_id')->all();

        return $filters->map(static fn (ProductFact $fact): array => [
            'id' => $fact->id,
            'name' => $fact->told(),
            'choices' => $fact->choices->whereIn('id', $told)->map(static fn (ProductFactChoice $choice): array => ['id' => $choice->id, 'name' => $choice->told()])->values()->all(),
        ])->filter(static fn (array $fact): bool => $fact['choices'] !== [])->values()->all();
    }

    /** @param list<string> $choices @return array<int, string> */
    public function namesOf(array $choices): array
    {
        return $this->filters()->flatMap->choices->whereIn('id', array_map(intval(...), $choices))->mapWithKeys(static fn (ProductFactChoice $choice): array => [$choice->id => $choice->told()])->all();
    }

    /** @return Collection<int, ProductFact> */
    private function filters(): Collection
    {
        return $this->asked()->filter(static fn (ProductFact $fact): bool => $fact->may_narrow && $fact->hasChoices());
    }

    /** A sheet is written in one language, whoever opens it. */
    private function nameInASheet(array $names): string
    {
        $written = WordsInLanguages::written(words: $names);

        return $written['en'] ?? reset($written) ?: '';
    }
}
