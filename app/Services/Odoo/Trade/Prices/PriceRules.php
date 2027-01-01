<?php

namespace App\Services\Odoo\Trade\Prices;

use App\Models\Odoo\TradePriceRule;
use App\Services\Odoo\Data\OdooScope;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/** The lines of a price list kept here, and which of them holds at a moment. */
final class PriceRules
{
    /** The price of one piece, as Odoo itself chooses: the variant before the article, the greater quantity, then the later line. @param iterable<TradePriceRule> $rules */
    public static function inForce(iterable $rules, string $line, CarbonInterface $at): ?string
    {
        $chosen = Collection::make($rules)
            ->filter(static fn (TradePriceRule $rule): bool => $rule->use === TradePriceRule::USE_PRICE
                && ($rule->line === null || $rule->line === $line)
                && ($rule->starts_at === null || $rule->starts_at->lessThanOrEqualTo($at))
                && ($rule->ends_at === null || $rule->ends_at->greaterThanOrEqualTo($at)))
            ->sort(static fn (TradePriceRule $left, TradePriceRule $right): int => [$left->line === null, bccomp((string) $right->from_quantity, (string) $left->from_quantity, 6), $right->remote_id]
                <=> [$right->line === null, 0, $left->remote_id])
            ->first();

        return $chosen === null ? null : (string) $chosen->price;
    }

    /** @return Collection<int, TradePriceRule> */
    public function of(OdooScope $scope, int $productId): Collection
    {
        return TradePriceRule::where(['scope_id' => $scope->id, 'product_id' => $productId])->get();
    }

    /**
     * Prices from a quantity on, for whoever sells by quantity. Retail knows none; the wholesale will read them here once it is on the branch.
     *
     * @return Collection<int, TradePriceRule>
     */
    public function byQuantity(OdooScope $scope, int $productId, string $line, CarbonInterface $at): Collection
    {
        return $this->of(scope: $scope, productId: $productId)
            ->filter(static fn (TradePriceRule $rule): bool => $rule->use === TradePriceRule::USE_QUANTITY
                && ($rule->line === null || $rule->line === $line)
                && ($rule->starts_at === null || $rule->starts_at->lessThanOrEqualTo($at))
                && ($rule->ends_at === null || $rule->ends_at->greaterThanOrEqualTo($at)))
            ->values();
    }
}
