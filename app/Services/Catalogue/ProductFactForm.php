<?php

namespace App\Services\Catalogue;

use App\Models\ProductFact;
use App\Models\ProductFactValue;
use App\Services\Localization\WordsInLanguages;
use Illuminate\Support\Facades\DB;

/** What the panel writes: which facts the products tell, in which departments, and the answers one chooses from. */
final class ProductFactForm
{
    public function __construct(private readonly ProductFacts $facts)
    {
    }

    /** @param array{names: array<string, string>, kind?: string, category_ids?: list<int|string>, may_narrow?: mixed, is_on?: mixed, place?: mixed, choices?: array<int|string, array<string, string>>} $written */
    public function save(array $written, ?ProductFact $fact = null): ProductFact
    {
        $fact ??= new ProductFact(['kind' => $written['kind'] ?? ProductFact::WORDS]);

        DB::transaction(function () use ($fact, $written): void {
            $fact->fill([
                'names' => WordsInLanguages::written(words: $written['names']),
                'category_ids' => array_values(array_map(intval(...), $written['category_ids'] ?? [])) ?: null,
                'may_narrow' => $fact->hasChoices() && ($written['may_narrow'] ?? false),
                'is_on' => (bool) ($written['is_on'] ?? false),
                'place' => (int) ($written['place'] ?? 0),
            ])->save();

            if ($fact->hasChoices()) {
                $this->saveChoices(fact: $fact, written: $written['choices'] ?? []);
            }
        });
        $this->facts->forget();

        return $fact;
    }

    public function remove(ProductFact $fact): void
    {
        DB::transaction(static function () use ($fact): void {
            $fact->values()->delete();
            $fact->choices()->delete();
            $fact->delete();
        });
        $this->facts->forget();
    }

    /** A choice whose name was emptied leaves, and with it what the products told by it. @param array<int|string, array<string, string>> $written by the number of the choice; any other key is a new one */
    private function saveChoices(ProductFact $fact, array $written): void
    {
        $known = $fact->choices()->get()->keyBy('id');
        $place = 0;
        $kept = [];
        foreach ($written as $id => $names) {
            $names = WordsInLanguages::written(words: (array) $names);
            if ($names === []) {
                continue;
            }
            $choice = $known->get($id) ?? $fact->choices()->make();
            $choice->fill(['names' => $names, 'place' => $place++])->save();
            $kept[] = $choice->id;
        }

        $gone = $known->except($kept)->modelKeys();
        ProductFactValue::query()->whereIn('product_fact_choice_id', $gone)->delete();
        $fact->choices()->whereKey($gone)->delete();
    }
}
