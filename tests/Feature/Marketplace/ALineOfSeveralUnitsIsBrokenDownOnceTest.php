<?php

namespace Tests\Feature\Marketplace;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\FollowsASaleThroughTheSellersAccounts;

/**
 * The seller's breakdown of an order of two and three units, placed through the real checkout.
 *
 * An order line stores the price of ONE unit, and the discount and the tax of ALL of them. The breakdown multiplied all three by the quantity, so a line of
 * three units was told to have given nine units' worth of discount and paid nine units' worth of tax, while the total printed under them was the order's own
 * and right. Every line of more than one unit was affected, whatever its currency. On the base commit, with a discount of 2.15 riyals a unit at 15%:
 *
 *     two units     discount  8.60, and the checkout stored 4.30     tax  59.04, and the checkout stored 29.52
 *     three units   discount 19.35, and the checkout stored 6.45     tax 132.84, and the checkout stored 44.28
 */
class ALineOfSeveralUnitsIsBrokenDownOnceTest extends ApiAddressTestCase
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

    /** @return iterable<string, array{string, int, float, float, int, int, array<string, float>}> */
    public static function linesOfSeveralUnits(): iterable
    {
        yield 'one unit in riyals' => [
            'SA', self::SAUDI_PRODUCT, 100.55, 2.15, self::VAT, 1,
            ['price' => 100.55, 'discount' => 2.15, 'tax' => 14.76, 'total' => 113.16],
        ];
        yield 'two units in riyals' => [
            'SA', self::SAUDI_PRODUCT, 100.55, 2.15, self::VAT, 2,
            ['price' => 201.1, 'discount' => 4.3, 'tax' => 29.52, 'total' => 226.32],
        ];
        yield 'three units in riyals' => [
            'SA', self::SAUDI_PRODUCT, 100.55, 2.15, self::VAT, 3,
            ['price' => 301.65, 'discount' => 6.45, 'tax' => 44.28, 'total' => 339.48],
        ];
        yield 'two units in dinars' => [
            'KW', self::KUWAITI_PRODUCT, 12.345, 0.125, self::MUNICIPALITY_FEE, 2,
            ['price' => 24.69, 'discount' => 0.25, 'tax' => 1.222, 'total' => 25.662],
        ];
        yield 'three units in dinars' => [
            'KW', self::KUWAITI_PRODUCT, 12.345, 0.125, self::MUNICIPALITY_FEE, 3,
            ['price' => 37.035, 'discount' => 0.375, 'tax' => 1.833, 'total' => 38.493],
        ];
    }

    /** @param array<string, float> $expected */
    #[DataProvider('linesOfSeveralUnits')]
    public function test_the_breakdown_says_what_the_checkout_stored(
        string $country,
        int $productId,
        float $price,
        float $discount,
        int $tax,
        int $quantity,
        array $expected,
    ): void {
        $order = $this->sellThroughTheCheckout(country: $country, productId: $productId, price: $price, discount: $discount, tax: $tax, quantity: $quantity);
        $line = DB::table('order_details')->where('order_id', $order->id)->sole();

        $this->assertSame($quantity, (int) $line->qty);
        $this->assertEqualsWithDelta($expected['discount'], (float) $line->discount, 0.000001, 'the checkout stores the discount of every unit in one figure');
        $this->assertEqualsWithDelta($expected['tax'], (float) $line->tax, 0.000001, 'and their tax in one figure too');

        $fees = $this->sellerApp('get', 'orders/' . $order->id . '/breakdown')->assertOk()->json('fees');

        $this->assertEquals(
            ['count' => 1, 'quantity' => $quantity, 'price' => $expected['price'], 'discount' => $expected['discount'], 'tax' => $expected['tax']],
            $fees['items'],
        );
        $this->assertEquals($expected['total'], $fees['order_total']);
        $this->assertSame(
            round((float) $fees['order_total'], 3),
            round($fees['items']['price'] - $fees['items']['discount'] + $fees['items']['tax'] + $fees['shipping']['cost'], 3),
            'what the items came to, less their discount and with their tax and shipping, is the total printed under them',
        );
    }

    /** The two units and the three of one shop, one order each: every line keeps to its own figures. */
    public function test_the_breakdown_of_one_order_takes_nothing_from_another(): void
    {
        $two = $this->sellThroughTheCheckout(country: 'SA', productId: self::SAUDI_PRODUCT, price: 100.55, discount: 2.15, tax: self::VAT, quantity: 2);
        $three = $this->sellThroughTheCheckout(
            country: 'KW',
            productId: self::KUWAITI_PRODUCT,
            price: 12.345,
            discount: 0.125,
            tax: self::MUNICIPALITY_FEE,
            quantity: 3,
        );

        $this->assertEquals(4.3, $this->sellerApp('get', 'orders/' . $two->id . '/breakdown')->json('fees.items.discount'));
        $this->assertEquals(0.375, $this->sellerApp('get', 'orders/' . $three->id . '/breakdown')->json('fees.items.discount'));
        $this->assertSame('KWD', $this->sellerApp('get', 'orders/' . $three->id . '/breakdown')->json('fees.currency'), 'and is in the money of the order');
        $this->assertSame('SAR', $this->sellerApp('get', 'orders/' . $two->id . '/breakdown')->json('fees.currency'));
    }
}
