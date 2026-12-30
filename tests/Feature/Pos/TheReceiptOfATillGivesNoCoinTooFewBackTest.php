<?php

declare(strict_types=1);

namespace Tests\Feature\Pos;

use App\Models\Order;
use App\Models\User;
use App\Utils\OrderManager;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * A till cuts a sale to whole coins and takes that figure. Its receipt counted the change from the uncut sum of the parts: three goods of 7.870 dinars with 5 % off and a
 * tenth less come to 20.18655, a card paid the 20.186 the till asked for, and the paper told its customer «change −0.001». Whoever bought without a name was «Walk-In
 * Customer» on an Arabic paper.
 */
final class TheReceiptOfATillGivesNoCoinTooFewBackTest extends TestCase
{
    /** @return array<string, array{string, float, float}> how it was paid, what was handed over, what comes back */
    public static function sales(): array
    {
        return ['by card' => ['card', 20.186, 0.0], 'in cash' => ['cash', 30.0, 9.814]];
    }

    #[DataProvider('sales')]
    public function test_the_change_is_counted_from_what_the_sale_cost(string $by, float $handedOver, float $comesBack): void
    {
        $sums = OrderManager::getOrderTotalPriceSummary(order: $this->sale($by, $handedOver));

        self::assertSame($comesBack, $sums['changeAmount']);
        self::assertEqualsWithDelta(20.18655, $sums['totalAmount'], 0.0000001, 'and the sum of the parts is what it was');
    }

    public function test_the_change_of_an_order_that_is_no_sale_of_a_till_is_left_as_it_was(): void
    {
        $order = $this->sale('cash_on_delivery', 0.0);
        $order->order_type = 'default_type';

        self::assertEqualsWithDelta(-20.18655, OrderManager::getOrderTotalPriceSummary(order: $order)['changeAmount'], 0.0000001);
    }

    public function test_a_customer_without_a_name_is_named_in_the_language_of_the_paper(): void
    {
        foreach (['partials/till/_receipt', 'components/paper/invoice'] as $paper) {
            self::assertStringContainsString("translate('walk_in_customer')", (string) file_get_contents(resource_path("views/{$paper}.blade.php")), $paper);
        }
        foreach (['ae', 'sa', 'ks'] as $arabic) {
            self::assertSame('عميل مباشر', (require resource_path("lang/{$arabic}/new-messages.php"))['walk_in_customer'], $arabic);
        }
    }

    private function sale(string $by, float $handedOver): Order
    {
        $order = (new Order())->forceFill([
            'order_type' => 'POS', 'payment_method' => $by, 'paid_amount' => $handedOver, 'order_amount' => 20.186, 'shipping_cost' => 0, 'is_shipping_free' => 0,
            'extra_discount' => 10, 'extra_discount_type' => 'percent', 'discount_amount' => 0, 'refer_and_earn_discount' => 0, 'total_tax_amount' => 0, 'edit_due_amount' => 0, 'edit_return_amount' => 0,
        ]);
        $order->setRelation('details', collect([['price' => 7.87, 'qty' => 3, 'discount' => 1.1805]]));
        $order->setRelation('customer', (new User())->forceFill(['id' => 0, 'f_name' => 'Walk-In', 'l_name' => 'Customer']));

        return $order;
    }
}
