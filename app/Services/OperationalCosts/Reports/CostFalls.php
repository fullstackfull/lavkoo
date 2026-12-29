<?php

namespace App\Services\OperationalCosts\Reports;

use App\Enums\OperationalCosts\CostClass;
use App\Enums\OperationalCosts\CostComponent;
use App\Services\OperationalCosts\Profit\ProfitResult;
use App\Services\OperationalCosts\Support\Money;

/**
 * The costs of a set of sales, one kind after the other: the steps down from what was sold to what stays.
 *
 * It adds up the figures the profit service computed for each sale and computes none of its own. The kinds are the cost classes, except that what a return costs stands apart
 * from the delivery and from the channel's fees: it is the one cost nobody plans. Estimated and settled stay two figures in every step.
 */
final readonly class CostFalls
{
    public const RETURNS = 'returns';

    public const TOGETHER = 'together';

    private const COSTS_OF_A_RETURN = [CostComponent::ReturnFee, CostComponent::FbaReturn, CostComponent::MarketplaceRefund];

    private const ORDER = [CostClass::ProductCost, CostClass::Fulfillment, CostClass::Storage, CostClass::MarketplaceFee, CostClass::PaymentFee, self::RETURNS, CostClass::Other];

    /** Costs that take less than this part of what was sold (in percent) would be drawn as a hair: the drawing then begins higher up and says so. */
    private const SEEN_FROM_PERCENT = 25;

    /** @param list<CostStep> $steps the kinds of cost there were, in the order they are paid */
    private function __construct(public array $steps, public Money $estimated)
    {
    }

    /** @param iterable<ProfitResult> $results */
    public static function of(iterable $results): self
    {
        $steps = [];
        foreach (self::ORDER as $kind) {
            $key = $kind instanceof CostClass ? $kind->value : $kind;
            $steps[$key] = new CostStep($key);
        }
        foreach ($results as $result) {
            foreach ($result->buckets as $bucket) {
                $step = $steps[self::kindOf(component: $bucket->component, costClass: $bucket->costClass)];
                $part = $step->components[$bucket->component] ??= new CostStep($bucket->component);
                foreach ([$step, $part] as $counted) {
                    $counted->add($bucket->estimated, $bucket->actual, $bucket->missing, $bucket->pendingActual, $bucket->disputed);
                }
            }
        }
        $steps = array_values(array_filter($steps, static fn (CostStep $step): bool => $step->components !== []));

        return new self($steps, Money::sum(array_map(static fn (CostStep $step): Money => $step->estimated, $steps)));
    }

    /** All costs in one step, where nobody can say of which kind they are. */
    public static function together(Money $estimated, Money $actual, int $missing): self
    {
        $step = new CostStep(self::TOGETHER);
        $step->add($estimated, $actual, $missing, pendingActual: 0, disputed: 0);

        return new self($estimated->isZero() ? [] : [$step], $estimated);
    }

    /** The kinds as they are, the heaviest first. @return list<CostStep> */
    public function heaviestFirst(): array
    {
        $steps = $this->steps;
        usort($steps, static fn (CostStep $one, CostStep $other): int => $other->estimated->compareTo($one->estimated));

        return $steps;
    }

    /** What the heaviest kind comes to: the measure the kinds are drawn against each other with. */
    public function heaviest(): Money
    {
        return $this->steps === [] ? Money::zero() : $this->heaviestFirst()[0]->estimated;
    }

    /**
     * Where every step begins and how wide it is, in percent of the drawing, from the end of what was sold back to what stays.
     *
     * `cutAt` is the part of the revenue that is left out of the drawing at its beginning (null when nothing is), so that costs that are small beside what was sold are still seen.
     *
     * A step may also rise: a cost that was given back is more than was paid. The drawing is as wide as the highest point then, and `sold` says how far what was sold reaches in it.
     *
     * @return array{cutAt: ?Money, sold: string, steps: list<array{step: CostStep, from: string, wide: string}>, staysFrom: string, stays: string, isLoss: bool}
     */
    public function drawnAgainst(Money $revenue): array
    {
        $left = $revenue->minus($this->estimated);
        $reached = $revenue;
        $top = $revenue->max(Money::zero());
        $floor = Money::zero();
        foreach ($this->steps as $step) {
            $reached = $reached->minus($step->estimated);
            $top = $top->max($reached);
            $floor = $floor->min($reached);
        }
        $cutAt = null;
        if ($left->isPositive() && $this->estimated->isPositive() && $this->estimated->times(100)->compareTo($revenue->times(self::SEEN_FROM_PERCENT)) < 0) {
            $cutAt = $floor = $left->minus($this->estimated->times('0.5'))->max(Money::zero());
        }
        $whole = $top->minus($floor);
        $at = static fn (Money $value): string => CostStep::share(part: $value->minus($floor), whole: $whole);
        $between = static fn (Money $one, Money $other): string => CostStep::share(part: $one->minus($other)->abs(), whole: $whole);

        $drawn = [];
        $reached = $revenue;
        foreach ($this->steps as $step) {
            $next = $reached->minus($step->estimated);
            $drawn[] = ['step' => $step, 'from' => $at($next->min($reached)), 'wide' => $between($reached, $next)];
            $reached = $next;
        }

        return [
            'cutAt' => $cutAt !== null && $cutAt->isPositive() ? $cutAt : null,
            'sold' => $at($revenue),
            'steps' => $drawn,
            'staysFrom' => $at($cutAt ?? $left->min(Money::zero())),
            'stays' => $between($left, $cutAt ?? Money::zero()),
            'isLoss' => $left->isNegative(),
        ];
    }

    private static function kindOf(string $component, string $costClass): string
    {
        if (in_array(CostComponent::tryFrom($component), self::COSTS_OF_A_RETURN, true)) {
            return self::RETURNS;
        }

        return (CostClass::tryFrom($costClass) ?? CostClass::Other)->value;
    }
}
