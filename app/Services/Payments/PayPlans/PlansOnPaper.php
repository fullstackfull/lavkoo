<?php

namespace App\Services\Payments\PayPlans;

use App\Models\PayPlanPaper;
use App\Services\Payments\Bnpl\Plans\PlanPayment;
use App\Services\Payments\Bnpl\Plans\ProviderPlan;
use App\Services\Payments\Engine\EngineTables;
use App\Services\Storefront\StorefrontCurrency;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use DateTimeImmutable;
use Illuminate\Support\Carbon;

/** A plan worked out from the table a provider confirmed in writing, for a provider that has neither a calculator nor a widget. No approved table of today, no plan. */
final readonly class PlansOnPaper
{
    public function __construct(private PayPlanPaper $papers, private EngineTables $tables, private StorefrontCurrency $currencies)
    {
    }

    public function under(string $gateway, string $market, string $currency, string $amount): ?ProviderPlan
    {
        if (!$this->tables->has('pay_plan_papers')) {
            return null;
        }

        $papers = $this->papers->newQuery()->inForce()->where(['gateway' => $gateway, 'market' => $market, 'currency' => $currency])->orderByDesc('approved_at')->orderByDesc('id')->get();
        $price = BigDecimal::of($amount);
        $paper = $papers->first(static fn (PayPlanPaper $one): bool => ($one->minimum === null || $price->isGreaterThanOrEqualTo($one->minimum))
            && ($one->maximum === null || $price->isLessThanOrEqualTo($one->maximum)));

        return $paper === null ? null : $this->planOf(paper: $paper, price: $price);
    }

    private function planOf(PayPlanPaper $paper, BigDecimal $price): ?ProviderPlan
    {
        $rows = $this->rowsOf(paper: $paper, price: $price);
        if ($rows === null) {
            return null;
        }

        $fees = $paper->fees === null ? null : BigDecimal::of($paper->fees);
        $first = array_shift($rows)->plus($fees ?? 0);
        $later = [];
        foreach ($rows as $index => $row) {
            $later[] = new PlanPayment(amount: (string) $row, dueOn: $this->dueOn(paper: $paper, index: $index + 1));
        }

        return new ProviderPlan(
            gateway: $paper->gateway,
            product: $paper->product,
            currency: $paper->currency,
            first: new PlanPayment(amount: (string) $first),
            later: $later,
            total: (string) $price->plus($fees ?? 0),
            fees: $fees === null ? null : (string) $fees,
            // Its dates count from today, so it is worked out again tomorrow.
            validUntil: now()->endOfDay()->toDateTimeImmutable(),
            termsUrl: $paper->terms_url,
        );
    }

    /** @return list<BigDecimal>|null null where the price does not divide and the paper does not say who pays the last coins */
    private function rowsOf(PayPlanPaper $paper, BigDecimal $price): ?array
    {
        $places = $this->currencies->decimalsOf($paper->currency);
        $down = RoundingMode::Down;
        $isUneven = $paper->first_share !== null;
        $first = $isUneven ? $price->multipliedBy($paper->first_share)->dividedBy(100, $places, $down) : null;
        $divided = $isUneven ? $paper->payments - 1 : $paper->payments;
        $rest = $isUneven ? $price->minus($first) : $price;
        $each = $rest->dividedBy($divided, $places, $down);
        $left = $rest->minus($each->multipliedBy($divided));

        $rows = array_fill(0, $divided, $each);
        if (!$left->isZero()) {
            if ($paper->remainder === null) {
                return null;
            }
            $takes = $paper->remainder === 'first' && !$isUneven ? 0 : $divided - 1;
            if ($isUneven && $paper->remainder === 'first') {
                $first = $first->plus($left);
            } else {
                $rows[$takes] = $rows[$takes]->plus($left);
            }
        }

        return $isUneven ? [$first, ...$rows] : $rows;
    }

    private function dueOn(PayPlanPaper $paper, int $index): DateTimeImmutable
    {
        $count = $paper->gap_count * $index;
        $today = Carbon::today();

        $due = match ($paper->gap_unit) {
            'month' => $today->addMonthsNoOverflow($count),
            'week' => $today->addWeeks($count),
            default => $today->addDays($count),
        };

        return $due->toDateTimeImmutable();
    }
}
