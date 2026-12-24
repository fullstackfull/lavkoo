<?php

namespace Tests\Feature\Marketplace;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\FollowsASaleThroughTheSellersAccounts;

/**
 * The commission of an order that was edited, and the tax of its lines (d:146).
 *
 * The commission was worked out again on every edit, in the money of the panel the edit was made from. A panel trades in riyals, so a dinar order that was
 * charged 0.917 when it was placed was charged 0.92 from the moment anybody saved it, and its payment and the seller's wallet followed: 1.83 for two units
 * where 1.833 is due. It is worked out in the currency the ORDER records now, which is a fact of the row and no setting of the platform.
 *
 * The tax is the second half. An edit works out the tax of each line, and read it back as a property of what is an array: every line of every edited order,
 * in any currency, was saved with a tax of 0 beside an order that still stated the whole. The customer's refund is worked out from the line, so 29.52 riyals
 * of tax that had been paid were not given back. That is a correction of a Saudi figure and is named as one.
 */
class AnEditedOrderIsChargedInItsOwnMoneyTest extends ApiAddressTestCase
{
    use FollowsASaleThroughTheSellersAccounts;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildTheWorldOfASellersSale();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /** @return iterable<string, array{string, int, float, float, int, array<string, float>}> one unit sold and edited to two */
    public static function ordersEditedToTwoUnits(): iterable
    {
        yield 'dinars' => [
            'KW', self::KUWAITI_PRODUCT, 12.345, 0.125, self::MUNICIPALITY_FEE,
            ['total' => 25.662, 'tax' => 1.222, 'commission' => 1.833, 'net' => 22.607],
        ];
        // Every figure of the two Saudi orders is the base commit's.
        yield 'riyals' => [
            'SA', self::SAUDI_PRODUCT, 100.55, 2.15, self::VAT,
            ['total' => 226.32, 'tax' => 29.52, 'commission' => 14.76, 'net' => 182.04],
        ];
        yield 'riyals with a fourth decimal' => [
            'SA', self::SAUDI_PRODUCT, 100.55, 0, self::VAT,
            ['total' => 231.265, 'tax' => 30.165, 'commission' => 15.08, 'net' => 186.02],
        ];
    }

    /** @param array<string, float> $expected */
    #[DataProvider('ordersEditedToTwoUnits')]
    public function test_the_order_its_payment_and_the_wallet_are_charged_the_commission_of_two_units(
        string $country,
        int $productId,
        float $price,
        float $discount,
        int $tax,
        array $expected,
    ): void {
        $order = $this->sellThroughTheCheckout(country: $country, productId: $productId, price: $price, discount: $discount, tax: $tax);

        $this->saveTheOrderFromTheSellerApp($order, quantity: 2);
        $this->deliverTheOrder($order);

        $kept = $this->whatIsSaidOfTheSale($order);
        $this->assertSame(['total' => $expected['total'], 'tax' => $expected['tax'], 'commission' => $expected['commission']], $kept['the order']);
        $this->assertSame($expected, $kept['the payment']);
        $this->assertSame(['tax' => $expected['tax'], 'commission' => $expected['commission'], 'net' => $expected['net']], $kept['the wallet']);
        $this->assertSame($expected['tax'], $kept['its line']['tax'], 'the line says the tax its order states');
    }

    /** A record needs no setting: the order was sold in dinars, whatever the platform sells in by the time it is edited. */
    public function test_the_currency_is_the_orders_own_even_when_the_storefront_no_longer_trades_in_it(): void
    {
        $order = $this->sellThroughTheCheckout(country: 'KW', productId: self::KUWAITI_PRODUCT, price: 12.345, discount: 0.125, tax: self::MUNICIPALITY_FEE);
        config(['gcc.storefronts.currency.enabled' => false]);

        $this->saveTheOrderFromTheSellerApp($order);

        $this->assertSame(0.917, round((float) DB::table('orders')->where('id', $order->id)->value('admin_commission'), 6));
    }

    /** An order of before the currency was recorded, which is every order on the platform today: the panel's own two decimals, as they always were. */
    public function test_an_order_that_records_no_currency_is_charged_as_it_always_was(): void
    {
        $order = $this->sellThroughTheCheckout(country: 'SA', productId: self::SAUDI_PRODUCT, price: 100.55, tax: self::VAT);
        DB::table('orders')->where('id', $order->id)->update(['currency_code' => null, 'currency_rate' => null, 'storefront_country' => null]);

        $this->saveTheOrderFromTheSellerApp($order, quantity: 2);

        $this->assertSame(15.08, round((float) DB::table('orders')->where('id', $order->id)->value('admin_commission'), 6), '7.5% of 201.10 is 15.0825');
    }

    /** What the tax of the line is for: the customer is paid back what they paid. */
    #[DataProvider('ordersEditedToTwoUnits')]
    public function test_the_refund_of_an_edited_order_gives_the_tax_back(string $country, int $productId, float $price, float $discount, int $tax, array $expected): void
    {
        $order = $this->sellThroughTheCheckout(country: $country, productId: $productId, price: $price, discount: $discount, tax: $tax);
        $this->saveTheOrderFromTheSellerApp($order, quantity: 2);
        $this->deliverTheOrder($order);

        $refund = $this->fileRefundOn(order: $order, customer: $order->customer);

        $this->assertSame($expected['total'], round((float) $refund->amount, 6));
    }
}
