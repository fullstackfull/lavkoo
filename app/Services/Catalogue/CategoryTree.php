<?php

namespace App\Services\Catalogue;

use App\Models\Category;
use Illuminate\Support\Collection;

/**
 * The tree of the categories as its three pages draw it: how many stand at each height, what hangs under a main category, and who stands beside a category
 * that is being made or changed.
 */
final class CategoryTree
{
    public const MAIN = 0;

    public const SUB = 1;

    public const THIRD = 2;

    private const NEIGHBOURS_AT_MOST = 400;

    /** @return array{0: int, 1: int, 2: int} how many categories stand at each height */
    public static function heights(): array
    {
        $counted = Category::query()->toBase()->selectRaw('position, COUNT(*) AS how_many')->groupBy('position')->pluck('how_many', 'position');

        return array_map(static fn (int $height): int => (int) ($counted[$height] ?? 0), [self::MAIN, self::SUB, self::THIRD]);
    }

    /**
     * How many categories of the third level hang under each of these main ones.
     *
     * @param Collection<int, int> $mainIds
     * @return Collection<int, int> by the id of the main category
     */
    public static function thirdsUnder(Collection $mainIds): Collection
    {
        $branches = Category::query()->toBase()->whereIn('parent_id', $mainIds)->where('position', self::SUB)->pluck('parent_id', 'id');
        $leaves = Category::query()->toBase()->whereIn('parent_id', $branches->keys())->selectRaw('parent_id, COUNT(*) AS how_many')->groupBy('parent_id')->pluck('how_many', 'parent_id');

        return $branches->map(static fn ($main, $branch): array => ['main' => (int) $main, 'leaves' => (int) ($leaves[$branch] ?? 0)])
            ->groupBy('main')->map(static fn (Collection $ofOne): int => $ofOne->sum('leaves'));
    }

    /** @return Collection<int, Category> those of one height, in the order the shop shows them */
    public static function neighbours(int $height): Collection
    {
        return Category::query()->where('position', $height)->orderBy('priority')->orderBy('id')->limit(self::NEIGHBOURS_AT_MOST)->get();
    }
}
