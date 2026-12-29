<?php

namespace App\Services\Analytics\Reporting;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\Shop;
use App\Models\ThemeSection;
use App\Services\Theme\SectionRegistry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * What the visits looked at, by the name and the picture it has now. The visits keep only its number, so a product that is called something else since last week is still one
 * line, and one that is gone is told as gone instead of being left out.
 */
final class ThingsOfTheVisits
{
    private const KINDS_WITH_A_NAME = ['product', 'category', 'brand', 'theme_section'];

    /**
     * @param array<string, mixed> $breakdown of AnalyticsReporting::breakdown()
     * @return array<string, mixed> the same, each line with name, deleted, picture and, for a product, whose it is (null where it has none)
     */
    public function named(array $breakdown, string $dimension): array
    {
        $numbers = array_values(array_filter(array_map(static fn (array $row): int => (int) $row['key'], $breakdown['rows'] ?? [])));

        if ($numbers === []) {
            return $breakdown;
        }

        $things = $this->things(dimension: $dimension, numbers: $numbers);

        foreach ($breakdown['rows'] as $index => $row) {
            $thing = $things->get((int) $row['key']);
            $breakdown['rows'][$index] = [
                ...$row,
                'name' => $thing === null ? null : $this->nameOf($thing),
                'deleted' => $thing === null,
                'sold_by' => $thing instanceof Product ? ($thing->getAttributes()['added_by'] === 'seller' ? 'vendor' : 'in-house') : null,
                'picture' => $thing === null ? null : $this->pictureOf($thing),
            ];
        }

        return $breakdown;
    }

    /**
     * @param iterable<object> $events with entity_type and entity_id
     * @return array<string, array<int, string>> kind => number => the name it has now, of the kinds that have one
     */
    public function namesIn(iterable $events): array
    {
        return collect($events)->whereIn('entity_type', self::KINDS_WITH_A_NAME)->groupBy('entity_type')
            ->map(function (Collection $ofOneKind, string $kind): array {
                $numbers = $ofOneKind->pluck('entity_id')->map(static fn (mixed $number): int => (int) $number)->unique()->values()->all();

                return $kind === 'theme_section' ? $this->partsOfThePages($numbers) : $this->things(dimension: $kind, numbers: $numbers)->map($this->nameOf(...))->all();
            })->all();
    }

    /**
     * @param list<int> $numbers
     * @return array<int, string>
     */
    private function partsOfThePages(array $numbers): array
    {
        $types = app(SectionRegistry::class)->types();

        return ThemeSection::query()->whereIn('id', $numbers)->pluck('type', 'id')->map(static fn (string $type): string => translate($types[$type]['label'] ?? $type))->all();
    }

    /** @param list<int> $numbers */
    private function things(string $dimension, array $numbers): Collection
    {
        $withItsWords = ['translations' => static fn ($words) => $words->where('locale', getDefaultLanguage())];

        return match ($dimension) {
            'product' => Product::query()->withoutGlobalScopes()->with($withItsWords)->whereIn('id', $numbers)->get()->keyBy('id'),
            'category' => Category::query()->withoutGlobalScopes()->with($withItsWords)->whereIn('id', $numbers)->get()->keyBy('id'),
            'brand' => Brand::query()->withoutGlobalScopes()->with($withItsWords)->whereIn('id', $numbers)->get()->keyBy('id'),
            'vendor' => Shop::query()->withoutGlobalScopes()->where('author_type', 'vendor')->whereIn('seller_id', $numbers)->get()->keyBy('seller_id'),
            default => new Collection(),
        };
    }

    private function nameOf(Model $thing): string
    {
        $said = $thing->relationLoaded('translations') ? $thing->getRelation('translations')->firstWhere('key', 'name')?->value : null;

        return (string) ($said ?: $thing->getAttributes()['name']);
    }

    private function pictureOf(Model $thing): ?string
    {
        return match (true) {
            $thing instanceof Product => getStorageImages(path: $thing->thumbnail_full_url, type: 'backend-product'),
            $thing instanceof Category => getStorageImages(path: $thing->icon_full_url, type: 'backend-category'),
            $thing instanceof Brand => getStorageImages(path: $thing->image_full_url, type: 'backend-brand'),
            $thing instanceof Shop => getStorageImages(path: $thing->image_full_url, type: 'backend-basic'),
            default => null,
        };
    }
}
