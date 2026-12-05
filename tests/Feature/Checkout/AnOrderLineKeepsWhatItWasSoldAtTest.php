<?php

namespace Tests\Feature\Checkout;

use Illuminate\Support\Facades\DB;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsTaxModuleWorld;

/**
 * D1-05: an order line freezes unit price, discount, tax and the product JSON at placement.
 *
 * The card's own list of what remains has asked for this since the unit was written -- "a test that an order line keeps its price when
 * the product price changes" -- and until now `order_details` was held by nothing of the kind. `OrderManager::addOrderDetailsData`
 * plainly writes `price`, `discount`, `tax`, `tax_model` and `json_encode($product)`, and reading that is not the same as knowing it:
 * the figures are written once and never rewritten only as long as nothing else touches the row, and a model event, an observer, a
 * "sync prices" job or an admin order edit added next month would take a past sale with it.
 *
 * So what is driven here is the whole thing from both ends: a real cash-on-delivery checkout through the API route a customer uses,
 * with the tax module on, and then the product REPRICED, RE-DISCOUNTED, RE-TAXED and RENAMED -- after which the line must be the row it
 * was, column for column, and the product JSON must still describe the goods of that day.
 *
 * This is a characterisation test. It changes nothing and claims nothing about what SHOULD be frozen; it pins what is.
 */
class AnOrderLineKeepsWhatItWasSoldAtTest extends ApiAddressTestCase
{
    use BuildsTaxModuleWorld;

    private const COD = '/api/v1/customer/order/place';

    private const PRODUCT = 1;

    /** What the line was sold at: one unit of a product priced 100, 10% off, in a 15 + 5 per cent tax-exclusive world. */
    private const SOLD_PRICE = 100.0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createOrderPipelineTables();
        $this->createTaxModuleTables();
        $this->seedTheTaxRates();
        $this->openTheTaxSetup();
    }

    /** @return array{0: int, 1: object} the order id and its one line, read straight out of the table */
    private function placeAnOrderOfADiscountedProduct(): array
    {
        $customer = $this->makeCustomer();
        $this->putOneProductInTheCart($customer->id);
        DB::table('products')->where('id', self::PRODUCT)->update(['discount' => 10, 'discount_type' => 'percent']);

        $this->asCustomer($customer)->getJson(self::COD)->assertOk();

        $orderId = (int) DB::table('orders')->where('customer_id', $customer->id)->value('id');

        return [$orderId, $this->lineOf($orderId)];
    }

    private function lineOf(int $orderId): object
    {
        return DB::table('order_details')->where('order_id', $orderId)->firstOrFail();
    }

    /** Everything the catalogue can say about this product, said differently. */
    private function repriceRenameAndRetaxTheProduct(): void
    {
        DB::table('products')->where('id', self::PRODUCT)->update([
            'name' => 'Paracetamol (reformulated)',
            'unit_price' => 555,
            'discount' => 90,
            'discount_type' => 'flat',
            'tax' => 99,
            'tax_type' => 'percent',
            'tax_model' => 'include',
        ]);
        $this->openTheTaxSetup(included: true);
    }

    public function test_the_line_is_written_with_the_price_the_discount_and_the_tax_of_the_sale(): void
    {
        [, $line] = $this->placeAnOrderOfADiscountedProduct();

        $this->assertSame(self::SOLD_PRICE, (float) $line->price);
        $this->assertSame(10.0, (float) $line->discount, '10 per cent of one unit at 100');
        $this->assertSame('discount_on_product', $line->discount_type);
        $this->assertSame('exclude', $line->tax_model);
        $this->assertGreaterThan(0.0, (float) $line->tax, 'a taxed sale records its tax on the line');
    }

    public function test_the_line_is_the_row_it_was_after_the_product_is_repriced_rediscounted_retaxed_and_renamed(): void
    {
        [$orderId, $asSold] = $this->placeAnOrderOfADiscountedProduct();

        $this->repriceRenameAndRetaxTheProduct();

        $this->assertEquals($asSold, $this->lineOf($orderId), 'every column of the line, not only the price');
        $this->assertSame(555.0, (float) DB::table('products')->where('id', self::PRODUCT)->value('unit_price'), 'the catalogue really did move');
    }

    public function test_the_frozen_product_json_describes_the_goods_of_that_day_and_not_of_today(): void
    {
        [$orderId, $asSold] = $this->placeAnOrderOfADiscountedProduct();
        $soldAs = json_decode((string) $asSold->product_details, true);

        $this->repriceRenameAndRetaxTheProduct();

        $this->assertSame('Paracetamol', $soldAs['name']);
        $this->assertSame(self::SOLD_PRICE, (float) $soldAs['unit_price']);
        $this->assertSame(
            $soldAs,
            json_decode((string) $this->lineOf($orderId)->product_details, true),
            'the copy the order keeps is not re-read from the product',
        );
    }

    /**
     * The other half of freezing, and the one a figure alone cannot show: the ORDER's own totals do not move either, so an invoice
     * reprinted after a price change is the invoice the customer was given.
     */
    public function test_the_order_totals_do_not_move_when_the_catalogue_does(): void
    {
        [$orderId] = $this->placeAnOrderOfADiscountedProduct();
        $asSold = DB::table('orders')->where('id', $orderId)->firstOrFail();

        $this->repriceRenameAndRetaxTheProduct();

        $this->assertEquals($asSold, DB::table('orders')->where('id', $orderId)->firstOrFail());
    }
}
