<?php

namespace App\Services\Commerce;

use App\Models\Brand;
use App\Models\Category;
use App\Models\ProductCollection;
use Illuminate\Support\Collection;

/** The names of the categories and brands the rules of the collections hold by their number. */
class CollectionNames
{
    private const MODELS = ['category' => Category::class, 'brand' => Brand::class];

    /**
     * @param Collection<int, ProductCollection> $collections
     * @return array<string, array<int, string>> field => id => name
     */
    public function namesIn(Collection $collections): array
    {
        $rules = $collections->flatMap(static fn (ProductCollection $collection): array => $collection->ruleRows());

        return collect(self::MODELS)->map(static function (string $model, string $field) use ($rules): array {
            $ids = $rules->where('field', $field)->flatMap(static fn (array $rule): array => (array) ($rule['value'] ?? []))->unique();

            return $ids->isEmpty() ? [] : $model::query()->whereIn('id', $ids)->get(['id', 'name'])->pluck('name', 'id')->all();
        })->all();
    }
}
