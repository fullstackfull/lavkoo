<?php

namespace App\Services\Marketplace;

use App\Models\CommissionRule;
use Illuminate\Support\Facades\Schema;

/**
 * Resolves which commission applies to a line, and what it comes to (Phase 3, Stage B).
 *
 * The engine is deliberately pure: it takes a description of a line and returns numbers plus the
 * rule that produced them. It writes nothing and reads no request state, so the same inputs always
 * give the same output — which is what "financial calculations must be deterministic" requires, and
 * what makes it testable without an order.
 *
 * ## Priority
 *
 *     product (400) > vendor (300) > category (200) > global (100)
 *
 * Ties are broken by the most recently created rule, so two rules can never both "win" and the
 * choice is never arbitrary. A rule may carry an explicit priority to float a campaign above a
 * product override, which is why the number is stored rather than derived at read time.
 *
 * A category rule is taken for the products whose main category it names. Where the owner switched
 * it on (CategoriesUpwards), it holds for everything beneath its category, and of several with one
 * priority the nearest category to the product has the say, whichever was written first.
 *
 * ## Compatibility
 *
 * With **no rules configured at all**, this falls back to exactly what the platform does today —
 * `sellers.sales_commission_percentage`, else the global `sales_commission` setting — so installing
 * the migration and doing nothing else changes no figure. That is deliberate: the engine has to be
 * adoptable one rule at a time, not all at once.
 *
 * Admin-owned (in-house) lines carry no commission, matching `Helpers::seller_sales_commission()`,
 * which returns 0 unless `seller_is === 'seller'`. The marketplace does not pay itself.
 */
class CommissionEngine
{
    public function __construct(private readonly SellerMoney $money)
    {
    }

    public const SCOPE_GLOBAL = 'global';
    public const SCOPE_CATEGORY = 'category';
    public const SCOPE_VENDOR = 'vendor';
    public const SCOPE_PRODUCT = 'product';

    public const RATE_PERCENTAGE = 'percentage';
    public const RATE_FIXED = 'fixed';
    public const RATE_PERCENTAGE_PLUS_FIXED = 'percentage_plus_fixed';

    /** Higher wins. Stored on the rule so an operator can deliberately deviate. */
    public const DEFAULT_PRIORITY = [
        self::SCOPE_PRODUCT => 400,
        self::SCOPE_VENDOR => 300,
        self::SCOPE_CATEGORY => 200,
        self::SCOPE_GLOBAL => 100,
    ];

    /**
     * @param array{product_id?: int|null, category_id?: int|null, seller_id?: int|null, seller_is?: string, currency?: string|null} $line
     *        `category_id` is the category the product names for its commission (CategoriesUpwards)
     *        `currency` is the money the line is sold in, which says how many decimals its figures are kept with (SellerMoney)
     * @param float $commissionableAmount line total after product discount, before commission
     * @param LinesOfOneOrder|null $order the lines of the same order that were calculated before this one, or null for a line that stands by itself
     *
     * @return array{
     *     rule_id: int|null, rule_scope_type: string|null, rule_label: string|null,
     *     rate_type: string, percentage: float, fixed_amount: float,
     *     commissionable_amount: float, commission_amount: float, seller_net_amount: float
     * }
     */
    public function calculate(array $line, float $commissionableAmount, ?LinesOfOneOrder $order = null): array
    {
        $currency = $line['currency'] ?? null;
        $order ??= new LinesOfOneOrder(money: $this->money);
        $commissionableAmount = max(0, $commissionableAmount);

        // The rate is taken of the amount the books keep. In a currency kept in whole coins that is not settled yet: the order takes its own rate of the
        // amounts as they were sold, and a rate of an amount settled first can end on another coin.
        if (!$this->money->isKeptInWholeCoins($currency)) {
            $commissionableAmount = $this->money->kept(amount: $commissionableAmount, currency: $currency);
        }

        // The marketplace does not charge itself for its own stock.
        if (($line['seller_is'] ?? 'admin') !== 'seller') {
            return $this->result(null, self::RATE_PERCENTAGE, 0, 0, $commissionableAmount, 0, order: $order, currency: $currency);
        }

        $rule = $this->resolveRule($line);

        if (!$rule) {
            return $this->legacyFallback(line: $line, commissionableAmount: $commissionableAmount, order: $order);
        }

        $commission = $this->applyRate(
            rateType: $rule->rate_type,
            percentage: (float) $rule->percentage,
            fixedAmount: (float) $rule->fixed_amount,
            base: $commissionableAmount,
        );

        // Bounds are guard rails against a misconfigured rule, not a pricing feature. 0 = unbounded.
        if ((float) $rule->min_amount > 0) {
            $commission = max($commission, (float) $rule->min_amount);
        }
        if ((float) $rule->max_amount > 0) {
            $commission = min($commission, (float) $rule->max_amount);
        }

        // Commission can never exceed the line, or the seller owes the marketplace money for having
        // made a sale — which is never the intent of a misconfigured rate.
        $commission = min($commission, $commissionableAmount);

        return $this->result(
            rule: $rule,
            rateType: $rule->rate_type,
            percentage: (float) $rule->percentage,
            fixedAmount: (float) $rule->fixed_amount,
            commissionableAmount: $commissionableAmount,
            commission: $commission,
            order: $order,
            currency: $currency,
        );
    }

    /**
     * The single winning rule for a line, or null when nothing is configured.
     */
    public function resolveRule(array $line): ?CommissionRule
    {
        if (!Schema::hasTable('commission_rules')) {
            return null;
        }

        $hasACategoryRule = !empty($line['category_id']) && CommissionRule::query()->active()->where('scope_type', self::SCOPE_CATEGORY)->exists();
        $categories = $hasACategoryRule ? CategoriesUpwards::from(categoryId: $line['category_id']) : [];

        // Ordered by the priority rather than by the scope: that is what lets an explicit priority
        // override the scope order — a campaign rule can outrank a product one.
        $matches = CommissionRule::query()
            ->active()
            ->where(fn ($q) => $q
                ->where(fn ($q) => $q->where('scope_type', self::SCOPE_GLOBAL)->whereNull('scope_id'))
                ->when(!empty($line['product_id']), fn ($q) => $q->orWhere(fn ($q) => $q->where('scope_type', self::SCOPE_PRODUCT)->where('scope_id', $line['product_id'])))
                ->when(!empty($line['seller_id']), fn ($q) => $q->orWhere(fn ($q) => $q->where('scope_type', self::SCOPE_VENDOR)->where('scope_id', $line['seller_id'])))
                ->when($categories !== [], fn ($q) => $q->orWhere(fn ($q) => $q->where('scope_type', self::SCOPE_CATEGORY)->whereIn('scope_id', $categories))))
            ->orderByDesc('priority')
            ->orderByDesc('id')
            ->get();

        $first = $matches->first();
        if ($first?->scope_type !== self::SCOPE_CATEGORY) {
            return $first;
        }

        return $matches->where('scope_type', self::SCOPE_CATEGORY)->where('priority', $first->priority)
            ->sortBy(fn (CommissionRule $rule) => array_search((int) $rule->scope_id, $categories, true))
            ->first();
    }

    private function applyRate(string $rateType, float $percentage, float $fixedAmount, float $base): float
    {
        $commission = match ($rateType) {
            self::RATE_FIXED => $fixedAmount,
            self::RATE_PERCENTAGE_PLUS_FIXED => ($base * $percentage / 100) + $fixedAmount,
            default => $base * $percentage / 100,
        };

        return max(0, $commission);
    }

    /**
     * Exactly what Helpers::seller_sales_commission() does, so an install with no rules configured
     * sees no change in any figure.
     */
    private function legacyFallback(array $line, float $commissionableAmount, LinesOfOneOrder $order): array
    {
        $percentage = null;

        if (!empty($line['seller_id']) && Schema::hasTable('sellers')) {
            $percentage = \App\Models\Seller::where('id', $line['seller_id'])->value('sales_commission_percentage');
        }

        if ($percentage === null) {
            try {
                $percentage = getWebConfig(name: 'sales_commission');
            } catch (\Throwable) {
                $percentage = 0;
            }
        }

        $percentage = (float) ($percentage ?? 0);

        return $this->result(
            rule: null,
            rateType: self::RATE_PERCENTAGE,
            percentage: $percentage,
            fixedAmount: 0,
            commissionableAmount: $commissionableAmount,
            commission: min($commissionableAmount * $percentage / 100, $commissionableAmount),
            order: $order,
            label: 'legacy_seller_percentage',
            currency: $line['currency'] ?? null,
        );
    }

    private function result(
        ?CommissionRule $rule,
        string $rateType,
        float $percentage,
        float $fixedAmount,
        float $commissionableAmount,
        float $commission,
        LinesOfOneOrder $order,
        ?string $label = null,
        ?string $currency = null,
    ): array {
        [$commissionableAmount, $commission] = $order->add(sale: $commissionableAmount, commission: $commission, currency: $currency);

        return [
            'rule_id' => $rule?->id,
            'rule_scope_type' => $rule?->scope_type,
            'rule_label' => $rule?->label ?? $label,
            'rate_type' => $rateType,
            'percentage' => round($percentage, 4),
            'fixed_amount' => round($fixedAmount, 4),
            'commissionable_amount' => $commissionableAmount,
            'commission_amount' => $commission,
            'seller_net_amount' => $this->money->kept(amount: $commissionableAmount - $commission, currency: $currency),
        ];
    }
}
