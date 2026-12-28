<?php

namespace Tests\Feature\OperationalCosts;

use App\Services\OperationalCosts\Profit\CostBucket;
use App\Services\OperationalCosts\Profit\ProfitResult;
use App\Services\OperationalCosts\Reports\CostFalls;
use App\Services\OperationalCosts\Reports\CostStep;
use App\Services\OperationalCosts\Support\Money;
use PHPUnit\Framework\TestCase;

/** The amounts are arbitrary and chosen so the arithmetic can be checked by hand. */
class CostFallsTest extends TestCase
{
    /** @param list<array{0: string, 1: string, 2: string, 3: string, 4?: int}> $costs component, class, estimated, actual, missing */
    private function sale(string $revenue, array $costs): ProfitResult
    {
        $buckets = [];
        foreach ($costs as $cost) {
            [$component, $class, $estimated, $actual] = $cost;
            $bucket = new CostBucket($component, $class, missing: $cost[4] ?? 0);
            $bucket->estimated = Money::of($estimated);
            $bucket->actual = Money::of($actual);
            $buckets[$component] = $bucket;
        }

        return new ProfitResult(
            subjectType: 'order', subjectId: 1, salesChannel: 'storefront', accountId: null, provider: null, fulfillmentMode: null, state: 'delivered', currency: 'SAR',
            occurredOn: '2026-11-05', reference: '1', revenue: Money::of($revenue), buckets: $buckets, estimatedCost: Money::zero(), actualCost: Money::zero(),
            disputedCost: Money::zero(), missingComponents: [], pendingActualComponents: [], revenueTrusted: true, notes: [],
        );
    }

    /** @return array<string, array{0: string, 1: string}> */
    private function figures(CostFalls $falls): array
    {
        return array_column(array_map(static fn (CostStep $step): array => [$step->key, [$step->estimated->toScale(2), $step->actual->toScale(2)]], $falls->steps), 1, 0);
    }

    public function test_the_costs_of_the_sales_are_added_up_by_kind_in_the_order_they_are_paid_and_never_mixed(): void
    {
        $falls = CostFalls::of([
            $this->sale('100', [['payment_gateway', 'payment_fee', '3', '0'], ['shipping', 'fulfillment', '12', '0'], ['cogs', 'product_cost', '40', '40']]),
            $this->sale('100', [['shipping', 'fulfillment', '14', '14'], ['picking', 'fulfillment', '2', '2', 1]]),
        ]);

        $this->assertSame(['product_cost' => ['40.00', '40.00'], 'fulfillment' => ['28.00', '16.00'], 'payment_fee' => ['3.00', '0.00']], $this->figures($falls));
        $this->assertSame('71.00', $falls->estimated->toScale(2));
        $this->assertSame(['shipping', 'picking'], array_keys($falls->steps[1]->components));
        $this->assertSame('26.00', $falls->steps[1]->components['shipping']->estimated->toScale(2));
        $this->assertSame('12.00', $falls->steps[1]->awaited()->toScale(2));
        $this->assertSame('57.14', $falls->steps[1]->settledShare());
        $this->assertSame(1, $falls->steps[1]->missing);
        $this->assertSame('40.00', $falls->heaviest()->toScale(2));
    }

    public function test_what_a_return_costs_stands_apart_from_the_delivery(): void
    {
        $falls = CostFalls::of([$this->sale('100', [['return_fee', 'fulfillment', '9', '9'], ['shipping', 'fulfillment', '12', '12'], ['fba_return', 'marketplace_fee', '4', '0']])]);

        $this->assertSame(['fulfillment' => ['12.00', '12.00'], 'returns' => ['13.00', '9.00']], $this->figures($falls));
    }

    public function test_every_step_ends_where_the_one_before_it_began_and_the_last_one_ends_at_what_stays(): void
    {
        $drawn = CostFalls::of([$this->sale('200', [['cogs', 'product_cost', '80', '80'], ['shipping', 'fulfillment', '20', '0']])])->drawnAgainst(Money::of('200'));

        $this->assertNull($drawn['cutAt']);
        $this->assertSame([['60.00', '40.00'], ['50.00', '10.00']], array_map(static fn (array $step): array => [$step['from'], $step['wide']], $drawn['steps']));
        $this->assertSame(['0.00', '50.00', false], [$drawn['staysFrom'], $drawn['stays'], $drawn['isLoss']]);
    }

    public function test_costs_that_would_not_be_seen_beside_what_was_sold_are_drawn_from_higher_up_and_the_drawing_says_where(): void
    {
        $drawn = CostFalls::of([$this->sale('10000', [['cogs', 'product_cost', '60', '60'], ['shipping', 'fulfillment', '40', '0']])])->drawnAgainst(Money::of('10000'));

        $this->assertSame('9850.00', $drawn['cutAt']->toScale(2));
        $this->assertSame([['60.00', '40.00'], ['33.33', '26.67']], array_map(static fn (array $step): array => [$step['from'], $step['wide']], $drawn['steps']));
        $this->assertSame(['0.00', '33.33'], [$drawn['staysFrom'], $drawn['stays']]);
    }

    public function test_a_sale_that_cost_more_than_it_brought_ends_below_nothing(): void
    {
        $drawn = CostFalls::of([$this->sale('80', [['cogs', 'product_cost', '100', '100']])])->drawnAgainst(Money::of('80'));

        $this->assertTrue($drawn['isLoss']);
        $this->assertSame([['0.00', '100.00']], array_map(static fn (array $step): array => [$step['from'], $step['wide']], $drawn['steps']));
        $this->assertSame(['0.00', '20.00'], [$drawn['staysFrom'], $drawn['stays']]);
    }

    public function test_a_cost_that_was_given_back_rises_and_the_drawing_stays_within_its_frame(): void
    {
        $falls = CostFalls::of([$this->sale('100', [['cogs', 'product_cost', '-100', '-100']])]);
        $drawn = $falls->drawnAgainst(Money::of('100'));

        $this->assertSame('50.00', $drawn['sold']);
        $this->assertSame([['50.00', '50.00']], array_map(static fn (array $step): array => [$step['from'], $step['wide']], $drawn['steps']));
        $this->assertSame(['0.00', '100.00', false], [$drawn['staysFrom'], $drawn['stays'], $drawn['isLoss']]);
        $this->assertSame('100.00', $falls->steps[0]->settledShare(), 'What was given back is settled too.');
    }

    public function test_without_a_cost_there_is_nothing_to_draw_but_what_was_sold(): void
    {
        $falls = CostFalls::of([$this->sale('80', [])]);

        $this->assertSame([], $falls->steps);
        $this->assertTrue($falls->heaviest()->isZero());
        $this->assertSame('100.00', $falls->drawnAgainst(Money::of('80'))['stays']);
    }
}
