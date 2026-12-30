<?php

declare(strict_types=1);

namespace Tests\Feature\Pos;

use App\Models\Order;
use App\Services\Pos\WholeCoinsOfATillSale;
use App\Utils\OrderManager;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * A customer adds the column of a receipt up. The till sold two boxes and a perfume for 29.623 dinars, and the paper said 31.203 − 1.579: each part was cut to whole coins by
 * itself. The papers print parts that add up now; what was charged and what is stored is what it was.
 */
final class ThePapersOfATillSaleAddUpTest extends SellerAppTillTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['home.writes_decimals_as_typed' => true]);
        $this->setTheShopsSetting('decimal_point_settings', 3);
    }

    /** @return array<string, array{array<string, mixed>, array<string, float>, list<float>}> the sale, what is printed, what each line comes to */
    public static function sales(): array
    {
        return [
            'an amount and a coupon' => [
                ['lines' => [[7.87, 1, 0.3935], [12.695, 2, 1.2695]], 'extra' => 0.394, 'coupon' => 1.57985, 'cost' => 29.623],
                ['itemPrice' => 33.26, 'itemDiscount' => 1.663, 'extraDiscount' => 0.394, 'subTotal' => 31.203, 'couponDiscount' => 1.58, 'taxTotal' => 0.0, 'totalAmount' => 29.623],
                [7.477, 24.12],
            ],
            'a tenth off the bill' => [
                ['lines' => [[7.87, 3, 1.1805]], 'extra' => 10, 'kind' => 'percent', 'cost' => 20.186],
                ['itemPrice' => 23.61, 'itemDiscount' => 1.181, 'extraDiscount' => 2.243, 'subTotal' => 20.186, 'couponDiscount' => 0.0, 'taxTotal' => 0.0, 'totalAmount' => 20.186],
                [22.429],
            ],
            'counted as the checkout counts, the same parts and half a coin more' => [
                ['lines' => [[7.87, 3, 1.1805]], 'extra' => 10, 'kind' => 'percent', 'cost' => 20.187],
                ['itemPrice' => 23.61, 'itemDiscount' => 1.18, 'extraDiscount' => 2.243, 'subTotal' => 20.187, 'couponDiscount' => 0.0, 'taxTotal' => 0.0, 'totalAmount' => 20.187],
                [22.43],
            ],
            'a tax that ends in a part of a coin' => [
                ['lines' => [[10.001, 1, 0]], 'tax' => 0.50005, 'cost' => 10.501],
                ['itemPrice' => 10.001, 'itemDiscount' => 0.0, 'extraDiscount' => 0.0, 'subTotal' => 10.001, 'couponDiscount' => 0.0, 'taxTotal' => 0.5, 'totalAmount' => 10.501],
                [10.001],
            ],
            'a coupon, an amount and a tax of 22 %' => [
                ['lines' => [[18.9, 2, 3.6], [14.0, 1, 1.4]], 'extra' => 0.7, 'coupon' => 7.025, 'tax' => 8.5965, 'cost' => 47.671],
                ['itemPrice' => 51.8, 'itemDiscount' => 5.0, 'extraDiscount' => 0.7, 'subTotal' => 46.1, 'couponDiscount' => 7.025, 'taxTotal' => 8.596, 'totalAmount' => 47.671],
                [34.2, 12.6],
            ],
            'a sale of whole coins is printed as it stands' => [
                ['lines' => [[4.35, 7, 0.45]], 'extra' => 1, 'coupon' => 2.5, 'cost' => 26.5],
                ['itemPrice' => 30.45, 'itemDiscount' => 0.45, 'extraDiscount' => 1.0, 'subTotal' => 29.0, 'couponDiscount' => 2.5, 'taxTotal' => 0.0, 'totalAmount' => 26.5],
                [30.0],
            ],
        ];
    }

    #[DataProvider('sales')]
    public function test_the_parts_that_are_printed_add_up_to_what_the_sale_cost(array $sale, array $printed, array $lines): void
    {
        $sums = $this->printed($this->order($sale));

        foreach ($printed as $part => $amount) {
            self::assertSame($amount, $sums[$part], $part);
        }
        self::assertSame($lines, array_column($sums['lines'], 'net'));
        $this->assertItAddsUp($sums, $sale['cost'], 'as it is written');
        $this->assertTheCashierReadsTheSame($sale, $sums);
    }

    public function test_no_sale_is_found_whose_paper_does_not_add_up(): void
    {
        mt_srand(110);
        for ($round = 0; $round < 1500; $round++) {
            $lines = [];
            for ($line = mt_rand(1, 4); $line > 0; $line--) {
                $price = mt_rand(500, 40000) / 1000;
                $quantity = mt_rand(1, 5);
                $lines[] = [$price, $quantity, $price * $quantity * mt_rand(0, 30) / 100];
            }
            $net = array_sum(array_map(static fn (array $line): float => $line[0] * $line[1] - $line[2], $lines));
            $coupon = $net * mt_rand(0, 15) / 100;
            $percent = mt_rand(0, 15);
            $tax = $net * mt_rand(0, 2) * 0.05;
            $exact = $net - $coupon - ($net - $coupon) * $percent / 100 + $tax;
            foreach ([floor(round($exact * 1000, 6)) / 1000, round($exact, 3)] as $cost) {
                $sale = ['lines' => $lines, 'extra' => $percent, 'kind' => 'percent', 'coupon' => $coupon, 'tax' => $tax, 'cost' => $cost];
                $sums = $this->printed($this->order($sale));
                $this->assertItAddsUp($sums, $cost, json_encode($sale));
                $this->assertTheCashierReadsTheSame($sale, $sums);
                self::assertEqualsWithDelta($coupon, $sums['couponDiscount'], 0.001, 'no part is moved by a whole coin');
                self::assertEqualsWithDelta($tax, $sums['taxTotal'], 0.001);
            }
        }
    }

    public function test_the_order_the_lines_stand_in_moves_no_coin(): void
    {
        $sale = ['lines' => [[7.87, 1, 0.3935], [12.695, 2, 1.2695], [4.21, 1, 0.2105]], 'cost' => 35.596];
        $paper = array_column($this->printed($this->order($sale))['lines'], 'net');
        $sale['lines'] = array_reverse($sale['lines']);

        self::assertSame(array_reverse($paper), array_column($this->printed($this->order($sale))['lines'], 'net'));
    }

    public function test_a_difference_of_a_whole_coin_is_shown_and_not_spread(): void
    {
        $sums = $this->printed($this->order(['lines' => [[7.87, 3, 1.1805]], 'cost' => 20.0]));

        self::assertEqualsWithDelta(1.1805, $sums['itemDiscount'], 0.0000001);
        self::assertEqualsWithDelta(22.4295, $sums['totalAmount'], 0.0000001);
    }

    public function test_an_order_of_the_website_is_answered_as_it_came(): void
    {
        $order = $this->order(['lines' => [[7.87, 3, 1.1805]], 'cost' => 22.43]);
        $order->order_type = 'default_type';
        $sums = OrderManager::getOrderTotalPriceSummary(order: $order);

        self::assertSame($sums, array_diff_key(WholeCoinsOfATillSale::in(order: $order, sums: $sums), ['lines' => true]));
    }

    private function assertItAddsUp(array $sums, float $cost, string $sale): void
    {
        $coins = static fn (float $amount): int => (int) round($amount * 1000);
        self::assertSame($coins($sums['itemPrice']) - $coins($sums['itemDiscount']) - $coins($sums['extraDiscount']), $coins($sums['subTotal']), $sale);
        self::assertSame($coins($sums['subTotal']) + $coins($sums['taxTotal']) - $coins($sums['couponDiscount']) - $coins($sums['referAndEarnDiscount']), $coins($sums['totalAmount']), $sale);
        self::assertSame($coins($cost), $coins($sums['totalAmount']), $sale);
        self::assertSame($coins($sums['itemPrice']) - $coins($sums['itemDiscount']), array_sum(array_map($coins, array_column($sums['lines'], 'net'))), $sale);
        foreach ($sums['lines'] as $line) {
            self::assertSame($coins($line['price']) - $coins($line['discount']), $coins($line['net']), $sale);
        }
    }

    /** The bill on the screen is read out to whoever is handed the paper a moment later. */
    private function assertTheCashierReadsTheSame(array $sale, array $paper): void
    {
        $net = array_sum(array_map(static fn (array $line): float => $line[0] * $line[1] - $line[2], $sale['lines']));
        $coupon = $sale['coupon'] ?? 0;
        $screen = WholeCoinsOfATillSale::onTheScreen(cart: [
            'cartItemValue' => array_map(static fn (array $line): array => ['price' => $line[0], 'quantity' => $line[1], 'productSubtotal' => $line[0] * $line[1] - $line[2]], $sale['lines']),
            'subtotal' => $net, 'discountOnProduct' => array_sum(array_column($sale['lines'], 2)), 'couponDiscount' => $coupon,
            'extraDiscount' => ($sale['kind'] ?? 'amount') === 'percent' ? ($net - $coupon) * $sale['extra'] / 100 : $sale['extra'] ?? 0,
            // The till hands the tax over twice: to its last digit, and rounded for the eye.
            'totalTax' => $sale['tax'] ?? 0, 'saleTax' => round($sale['tax'] ?? 0, 3), 'saleTotal' => $sale['cost'],
        ]);

        self::assertSame(
            [$paper['itemPrice'], $paper['itemDiscount'], $paper['couponDiscount'], $paper['extraDiscount'], $paper['taxTotal'], array_column($paper['lines'], 'net')],
            [$screen['goods'], $screen['discountOnProduct'], $screen['couponDiscount'], $screen['extraDiscount'], $screen['saleTax'], array_values($screen['lines'])],
            json_encode($sale),
        );
    }

    private function printed(Order $order): array
    {
        return WholeCoinsOfATillSale::in(order: $order, sums: OrderManager::getOrderTotalPriceSummary(order: $order));
    }

    /** @param array<string, mixed> $sale */
    private function order(array $sale): Order
    {
        $order = (new Order())->forceFill([
            'order_type' => 'POS', 'payment_method' => 'card', 'paid_amount' => $sale['cost'], 'order_amount' => $sale['cost'], 'shipping_cost' => 0, 'is_shipping_free' => 0,
            'extra_discount' => $sale['extra'] ?? 0, 'extra_discount_type' => $sale['kind'] ?? 'amount', 'discount_amount' => $sale['coupon'] ?? 0, 'refer_and_earn_discount' => 0,
            'total_tax_amount' => $sale['tax'] ?? 0, 'edit_due_amount' => 0, 'edit_return_amount' => 0,
        ]);
        $order->setRelation('details', collect(array_map(static fn (array $line): array => ['price' => $line[0], 'qty' => $line[1], 'discount' => $line[2]], $sale['lines'])));

        return $order;
    }
}
