<?php

namespace App\Services\Payments\PayPlans;

use App\Services\Payments\Bnpl\Plans\PlanPayment;
use App\Services\Payments\Bnpl\Plans\ProviderPlan;
use App\Services\Storefront\StorefrontCurrency;
use Brick\Math\BigDecimal;

/**
 * Whether a plan may be shown under a price: its payments are in whole coins of the currency, they come to the price and the fees the provider named, and it is
 * still valid. What does not stand is left out and never rounded into shape.
 */
final readonly class PlanThatStands
{
    public function __construct(private StorefrontCurrency $currencies)
    {
    }

    public function stands(ProviderPlan $plan, string $amount, string $currency): bool
    {
        $places = $this->currencies->decimalsOf($currency);
        $price = BigDecimal::of($amount);
        $total = BigDecimal::of($plan->total);

        return $plan->currency === $currency
            && collect([$plan->first, ...$plan->later])->every(static fn (PlanPayment $one): bool => BigDecimal::of($one->amount)->isPositive() && self::isInWholeCoins(amount: $one->amount, places: $places))
            && ($plan->fees === null ? $total->isGreaterThanOrEqualTo($price) : $total->isEqualTo($price->plus($plan->fees)) && !BigDecimal::of($plan->fees)->isNegative())
            && ($plan->validUntil === null || $plan->validUntil > now())
            && self::isInOrder(plan: $plan);
    }

    private static function isInWholeCoins(string $amount, int $places): bool
    {
        return BigDecimal::of($amount)->strippedOfTrailingZeros()->getScale() <= $places;
    }

    private static function isInOrder(ProviderPlan $plan): bool
    {
        $last = ($plan->first->dueOn ?? now()->toDateTimeImmutable())->format('Y-m-d');
        foreach ($plan->later as $payment) {
            $due = $payment->dueOn?->format('Y-m-d');
            if ($due !== null && $due <= $last) {
                return false;
            }
            $last = $due ?? $last;
        }

        return true;
    }
}
