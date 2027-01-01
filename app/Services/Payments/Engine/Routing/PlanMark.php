<?php

namespace App\Services\Payments\Engine\Routing;

use App\Services\Payments\Engine\Data\ChosenWay;
use App\Services\Payments\Engine\Data\PaymentContext;
use Brick\Math\BigDecimal;
use Illuminate\Container\Attributes\Singleton;

/**
 * Ties a plan to the account that gave it out and to the amount it was worked out for, while it is with the customer. Two accounts may number their plans
 * alike, and a plan for another amount is another promise: both come back as no plan at all, and the customer chooses again.
 */
#[Singleton]
final class PlanMark
{
    private const BETWEEN = '~';

    private const LENGTH = 24;

    /** The plan as a page or an app is given it and sends it back. */
    public function onto(string $plan, int $accountId, PaymentContext $context, ChosenWay $way): string
    {
        return $plan . self::BETWEEN . $this->of(plan: $plan, accountId: $accountId, context: $context, way: $way);
    }

    /** The provider's own number of it, where this account gave it out for this very payment. */
    public function read(int $accountId, PaymentContext $context, ChosenWay $way): ?string
    {
        $at = strrpos((string) $way->plan, self::BETWEEN);
        if ($at === false || $at === 0) {
            return null;
        }
        $plan = substr($way->plan, 0, $at);

        return hash_equals($this->of(plan: $plan, accountId: $accountId, context: $context, way: $way), substr($way->plan, $at + 1)) ? $plan : null;
    }

    private function of(string $plan, int $accountId, PaymentContext $context, ChosenWay $way): string
    {
        $amount = $context->amount === null ? '' : (string) BigDecimal::of($context->amount)->strippedOfTrailingZeros();
        $facts = json_encode(['plan', $accountId, $context->market, $way->name(), $plan, $amount, strtoupper($context->currency)]);

        return substr(hash_hmac('sha256', $facts, (string) config('app.key')), 0, self::LENGTH);
    }
}
