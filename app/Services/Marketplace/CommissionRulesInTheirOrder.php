<?php

namespace App\Services\Marketplace;

use App\Models\Category;
use App\Models\CommissionRule;
use App\Models\Product;
use Illuminate\Support\Collection;

/**
 * The commission rules as they are read: those that run, the one that is asked first on top, as {@see CommissionEngine::resolveRule()} takes them, and beside them
 * those that rest, and those that rest only because the rules of a category do not reach beneath their main one ({@see CategoriesUpwards}). A rule that names a product, a shop or a category says its name and not only its number.
 */
final class CommissionRulesInTheirOrder
{
    /**
     * @param Collection<int, CommissionRule> $rules by their priority, the highest first
     * @return array{running: Collection<int, CommissionRule>, beneath: Collection<int, CommissionRule>, resting: Collection<int, CommissionRule>, names: array<int, string>}
     */
    public static function of(Collection $rules): array
    {
        $now = now();
        $runs = static fn (CommissionRule $rule): bool => $rule->is_active
            && ($rule->starts_at === null || $now->greaterThanOrEqualTo($rule->starts_at))
            && ($rule->ends_at === null || $now->lessThanOrEqualTo($rule->ends_at));

        $noProductAnswersTo = self::categoriesNoProductAnswersTo(rules: $rules);
        [$beneath, $running] = $rules->filter($runs)->partition(static fn (CommissionRule $rule): bool => $rule->scope_type === CommissionEngine::SCOPE_CATEGORY && in_array((int) $rule->scope_id, $noProductAnswersTo, true));

        return [
            'running' => self::nearestCategoryFirst(rules: $running),
            'beneath' => $beneath->values(),
            'resting' => $rules->reject($runs)->values(),
            'names' => self::namesFor(rules: $rules),
        ];
    }

    /**
     * The categories that lie in another and that no product names as its main one: as long as the rules do not reach beneath, theirs are never taken.
     *
     * @param Collection<int, CommissionRule> $rules
     * @return list<int>
     */
    private static function categoriesNoProductAnswersTo(Collection $rules): array
    {
        if (CategoriesUpwards::areAsked()) {
            return [];
        }
        $lieInAnother = Category::withoutGlobalScopes()->whereIn('id', $rules->where('scope_type', CommissionEngine::SCOPE_CATEGORY)->pluck('scope_id')->unique())->where('parent_id', '>', 0)->pluck('id');
        $areMain = Product::withoutGlobalScopes()->whereIn('category_id', $lieInAnother)->distinct()->pluck('category_id');

        return $lieInAnother->diff($areMain)->map(intval(...))->values()->all();
    }

    /**
     * The line a sale of this product would be: a product brings its shop and its category with it, unless others were named.
     *
     * @param array{product_id: ?int, seller_id: ?int, category_id: ?int} $asked
     * @return array<string, int|string>
     */
    public static function lineOf(array $asked): array
    {
        $product = $asked['product_id'] === null ? null : Product::query()->find($asked['product_id'], ['id', 'user_id', 'added_by', 'category_id', 'sub_category_id', 'sub_sub_category_id']);
        $isOfAShop = $product?->added_by === 'seller';

        return array_filter([
            'product_id' => $asked['product_id'],
            'seller_id' => $asked['seller_id'] ?? ($isOfAShop ? (int) $product->user_id : null),
            'category_id' => $asked['category_id'] === null ? CategoriesUpwards::ofAProduct(product: $product) : CategoriesUpwards::ofAProductIn(categoryId: $asked['category_id']),
        ]) + ['seller_is' => 'seller'];
    }

    /**
     * Where the rules reach beneath, of those with one priority the nearest category has the say, so its rule stands above that of the category it lies in.
     *
     * @param Collection<int, CommissionRule> $rules
     * @return Collection<int, CommissionRule>
     */
    private static function nearestCategoryFirst(Collection $rules): Collection
    {
        $placed = [];
        foreach ($rules as $rule) {
            $above = $rule->scope_type === CommissionEngine::SCOPE_CATEGORY ? array_slice(CategoriesUpwards::from(categoryId: $rule->scope_id), 1) : [];
            $at = $above === [] ? false : collect($placed)->search(static fn (CommissionRule $other): bool => $other->scope_type === CommissionEngine::SCOPE_CATEGORY
                && $other->priority === $rule->priority && in_array((int) $other->scope_id, $above, true));
            array_splice($placed, $at === false ? count($placed) : $at, 0, [$rule]);
        }

        return collect($placed);
    }

    /** @return array<int, string> what each rule that names one thing is about, by the number of the rule */
    private static function namesFor(Collection $rules): array
    {
        $idsOf = static fn (string $scope): array => $rules->where('scope_type', $scope)->pluck('scope_id')->filter()->unique()->all();
        $names = [
            CommissionEngine::SCOPE_PRODUCT => Product::query()->whereIn('id', $idsOf(CommissionEngine::SCOPE_PRODUCT))->pluck('name', 'id')->all(),
            CommissionEngine::SCOPE_CATEGORY => Category::query()->whereIn('id', $idsOf(CommissionEngine::SCOPE_CATEGORY))->pluck('name', 'id')->all(),
            CommissionEngine::SCOPE_VENDOR => array_map(static fn (array $shop): string => $shop['name'], ShopsByName::of(sellerIds: $idsOf(CommissionEngine::SCOPE_VENDOR))),
        ];

        return $rules->whereNotNull('scope_id')->mapWithKeys(static fn (CommissionRule $rule): array => [
            $rule->id => (string) ($names[$rule->scope_type][$rule->scope_id] ?? '#' . $rule->scope_id),
        ])->all();
    }
}
