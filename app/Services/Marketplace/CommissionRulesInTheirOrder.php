<?php

namespace App\Services\Marketplace;

use App\Models\Category;
use App\Models\CommissionRule;
use App\Models\Product;
use Illuminate\Support\Collection;

/**
 * The commission rules as they are read: those that run, the one that is asked first on top, as {@see CommissionEngine::resolveRule()} takes them, and beside them
 * those that rest. A rule that names a product, a shop or a category says its name and not only its number.
 */
final class CommissionRulesInTheirOrder
{
    /**
     * @param Collection<int, CommissionRule> $rules by their priority, the highest first
     * @return array{running: Collection<int, CommissionRule>, resting: Collection<int, CommissionRule>, names: array<int, string>}
     */
    public static function of(Collection $rules): array
    {
        $now = now();
        $runs = static fn (CommissionRule $rule): bool => $rule->is_active
            && ($rule->starts_at === null || $now->greaterThanOrEqualTo($rule->starts_at))
            && ($rule->ends_at === null || $now->lessThanOrEqualTo($rule->ends_at));

        return ['running' => $rules->filter($runs)->values(), 'resting' => $rules->reject($runs)->values(), 'names' => self::namesFor(rules: $rules)];
    }

    /**
     * The line a sale of this product would be: a product brings its shop and its category with it, unless others were named.
     *
     * @param array{product_id: ?int, seller_id: ?int, category_id: ?int} $asked
     * @return array<string, int|string>
     */
    public static function lineOf(array $asked): array
    {
        $product = $asked['product_id'] === null ? null : Product::query()->find($asked['product_id'], ['id', 'user_id', 'added_by', 'category_id']);
        $isOfAShop = $product?->added_by === 'seller';

        return array_filter([
            'product_id' => $asked['product_id'],
            'seller_id' => $asked['seller_id'] ?? ($isOfAShop ? (int) $product->user_id : null),
            'category_id' => $asked['category_id'] ?? ((int) $product?->category_id ?: null),
        ]) + ['seller_is' => 'seller'];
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
