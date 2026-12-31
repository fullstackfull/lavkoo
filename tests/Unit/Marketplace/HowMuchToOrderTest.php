<?php

namespace Tests\Unit\Marketplace;

use App\Services\Marketplace\Buying\Advice;
use App\Services\Marketplace\Buying\BuyingRule;
use App\Services\Marketplace\Buying\HowMuchToOrder;
use App\Services\Marketplace\Buying\Kind;
use App\Services\Platform\Policy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The numbers worked out by hand. Two pieces a day; an order lasts 30 days, a supplier takes 7, 7 are kept in reserve: 14 days are 28 pieces, 44 days are 88. */
final class HowMuchToOrderTest extends TestCase
{
    private function of(array $known, int $stock = 10, ?int $lowAt = null): Advice
    {
        $policy = new class () extends Policy {
            public function get(string $key): int
            {
                return ['buying_cover_days' => 30, 'buying_delivery_days' => 7, 'buying_reserve_days' => 7, 'buying_least_sold' => 5, 'buying_least_days' => 14][$key];
            }
        };
        $kind = new Kind(productId: 1, variant: '', sku: 'A', stock: $stock, lowAt: $lowAt, country: null);
        foreach ($known + ['sold30' => 60, 'days30' => 30, 'sold90' => 180, 'days90' => 90] as $what => $figure) {
            $kind->{$what} = $figure;
        }

        return (new HowMuchToOrder(rule: new BuyingRule(policy: $policy)))->of(kind: $kind);
    }

    /** @return array<string, array{array<string, mixed>, int, int, string}> */
    public static function byHand(): array
    {
        return [
            '88 less the 10 there are' => [[], 10, 78, Advice::ORDER],
            'exactly 14 days left is time to order' => [[], 28, 60, Advice::ORDER],
            'one more is not' => [[], 29, 0, Advice::ENOUGH],
            'what is on its way is there already' => [['coming' => 15], 10, 63, Advice::ORDER],
            'a draft holds the need' => [['drafted' => 78], 10, 0, Advice::ENOUGH],
            'units promised to a channel are gone' => [['promised' => 4], 10, 82, Advice::ORDER],
            'units open orders keep left the shelf already' => [['keptByOrders' => 4], 10, 78, Advice::ORDER],
            'a supplier who takes 20 days: 57 days are 114' => [['deliveryDays' => 20], 10, 104, Advice::ORDER],
            'whole cartons of 12: 7 of them' => [['cartonOf' => 12], 10, 84, Advice::ORDER],
            'at least 100' => [['smallestOrder' => 100], 10, 100, Advice::ORDER],
            'at least 100 in cartons of 24: 5 of them' => [['smallestOrder' => 100, 'cartonOf' => 24], 10, 120, Advice::ORDER],
            'on 15 days there were none: 4 a day, 176' => [['days30' => 15], 10, 166, Advice::ORDER],
            'too few in a month: 9 in 90 days are 4.4 for 44 days' => [['sold30' => 3, 'sold90' => 9], 1, 4, Advice::ORDER],
            'four sold say nothing' => [['sold30' => 4, 'sold90' => 4], 0, 0, Advice::TOO_LITTLE_TO_GO_ON],
            'nor do thirteen days' => [['days30' => 13, 'days90' => 13], 0, 0, Advice::TOO_LITTLE_TO_GO_ON],
            'and with some left it is not worth a line' => [['sold30' => 4, 'sold90' => 4], 3, 0, Advice::ENOUGH],
            'nobody asked for it in 90 days' => [['sold30' => 0, 'sold90' => 0], 0, 0, Advice::ENOUGH],
            'it keeps 20 days: 40 can be sold of it' => [['keepsDays' => 20], 10, 40, Advice::ORDER],
            'in cartons of 12, three of them' => [['keepsDays' => 20, 'cartonOf' => 12], 10, 36, Advice::ORDER],
            'and none if the supplier sends 48' => [['keepsDays' => 20, 'smallestOrder' => 48], 10, 0, Advice::WOULD_EXPIRE],
            'of 25 that expire in 5 days 10 are sold' => [['dated' => [['units' => 25, 'days' => 5]], 'keepsDays' => 365], 25, 78, Advice::ORDER],
            'what has expired is not there' => [['dated' => [['units' => 25, 'days' => -3]], 'keepsDays' => 365], 25, 88, Advice::ORDER],
            'an old record of 40 on a shelf of 10: the first to expire were sold' => [['dated' => [['units' => 30, 'days' => 1], ['units' => 10, 'days' => 300]], 'keepsDays' => 365], 10, 78, Advice::ORDER],
        ];
    }

    #[DataProvider('byHand')]
    public function test_the_number_is_the_one_worked_out_by_hand(array $known, int $stock, int $number, string $says): void
    {
        $advice = $this->of(known: $known, stock: $stock);

        $this->assertSame([$says, $number], [$advice->says, $advice->number]);
    }

    public function test_the_figure_on_the_product_orders_earlier_and_is_kept_in_reserve(): void
    {
        $advice = $this->of(known: [], stock: 40, lowAt: 40);

        $this->assertSame([Advice::ORDER, 60], [$advice->says, $advice->number], '40 are kept and 30 days are 60 more, of which 40 are there');
        $this->assertSame(Advice::ENOUGH, $this->of(known: [], stock: 41, lowAt: 40)->says);
        $this->assertSame(Advice::TOO_LITTLE_TO_GO_ON, $this->of(known: ['sold30' => 0, 'sold90' => 1], stock: 3, lowAt: 3)->says);
    }

    public function test_the_days_left_and_the_reasons_are_told(): void
    {
        $advice = $this->of(known: ['cartonOf' => 12]);

        $this->assertSame([2.0, 5], [$advice->perDay, $advice->daysLeft]);
        $this->assertSame(['it_comes_in_cartons_of_:pieces', [':pieces' => 12]], $advice->why[3]);
        $this->assertSame([':cover' => 37, ':reserve' => 7, ':wanted' => 88, ':have' => 10], $advice->why[2][1]);
    }
}
