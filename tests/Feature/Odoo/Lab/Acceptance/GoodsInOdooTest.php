<?php

namespace Tests\Feature\Odoo\Lab\Acceptance;

use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\Odoo\OdooHand;
use Tests\Support\Odoo\StandsOnAnOdoo;
use Tests\TestCase;

/** What Odoo does with the goods in the cases of the acceptance table: the figures the parts are held to. */
class GoodsInOdooTest extends TestCase
{
    use StandsOnAnOdoo;

    private OdooHand $shop;

    private OdooHand $books;

    private string $mark;

    private function stand(string $release): void
    {
        $this->standOnAnOdoo($release);
        [$this->shop, $this->books] = [$this->hand('shop'), $this->hand('catalogue')];
        $this->mark = 'GDS-' . strtoupper(bin2hex(random_bytes(4)));
    }

    /** A product of this test alone, so many of it on the shelf of the first warehouse. */
    private function kept(string $release, float $pieces, string $barcode = ''): int
    {
        $kind = (int) $release >= 18 ? ['is_storable' => true, 'type' => 'consu'] : ['detailed_type' => 'product'];
        $product = $this->books->create('product.product', $kind + ['name' => "{$this->mark} cream", 'list_price' => 100, 'barcode' => $barcode ?: false]);
        $quant = $this->books->create('stock.quant', ['product_id' => $product, 'location_id' => $this->here['stock_locations']['north'], 'inventory_quantity' => $pieces], ['inventory_mode' => true]);
        $this->books->call('stock.quant', 'action_apply_inventory', [$quant]);

        return $product;
    }

    private function sold(int $product, float $pieces): int
    {
        $order = $this->shop->create('sale.order', [
            'partner_id' => $this->here['partners']['customer'], 'company_id' => $this->here['companies']['north'], 'client_order_ref' => $this->mark,
            'order_line' => [[0, 0, ['product_id' => $product, 'product_uom_qty' => $pieces, 'price_unit' => 100]]],
        ]);
        $this->shop->call('sale.order', 'action_confirm', [$order]);

        return $order;
    }

    /** @return array{0: float, 1: float} on the shelf, and of it held */
    private function shelf(int $product): array
    {
        $quant = $this->shop->find('stock.quant', [['product_id', '=', $product], ['location_id', '=', $this->here['stock_locations']['north']]], ['quantity', 'reserved_quantity'])[0];

        return [(float) $quant['quantity'], (float) $quant['reserved_quantity']];
    }

    /** @return list<array<string, mixed>> */
    private function deliveriesOf(int $order): array
    {
        return $this->shop->find('stock.picking', [['sale_id', '=', $order]], ['state', 'move_ids']);
    }

    private function send(array $picking, float $pieces): void
    {
        $this->shop->write('stock.move', $picking['move_ids'][0], ['quantity' => $pieces, 'picked' => true]);
        $this->shop->call('stock.picking', 'button_validate', [$picking['id']], ['skip_backorder' => true]);
    }

    #[DataProvider('releasesAtHand')]
    public function test_of_ten_two_are_held_and_eight_are_free_and_asking_again_takes_nothing_more(string $release): void
    {
        $this->stand($release);
        $product = $this->kept($release, 10);
        $order = $this->sold($product, 2);

        foreach (range(1, 2) as $ignored) {
            $this->assertSame([10.0, 2.0], $this->shelf($product));
            try {
                $this->shop->call('sale.order', 'action_confirm', [$order]);
            } catch (RuntimeException) {
                // A confirmed order refuses a second confirmation.
            }
        }

        $this->send($this->deliveriesOf($order)[0], 2);
        $this->shop->call('stock.picking', 'button_validate', [$this->deliveriesOf($order)[0]['id']]);
        $this->assertSame([8.0, 0.0], $this->shelf($product));
    }

    #[DataProvider('releasesAtHand')]
    public function test_the_last_piece_is_held_for_the_first_of_two_orders_alone(string $release): void
    {
        $this->stand($release);
        $product = $this->kept($release, 1);
        $orders = [$this->sold($product, 1), $this->sold($product, 1)];

        $this->assertSame(['assigned', 'confirmed'], array_map(fn (int $order): string => $this->deliveriesOf($order)[0]['state'], $orders));
        $this->assertSame([1.0, 1.0], $this->shelf($product));
    }

    #[DataProvider('releasesAtHand')]
    public function test_two_of_four_sent_the_rest_cancelled_and_one_returned_leaves_one_with_the_customer(string $release): void
    {
        $this->stand($release);
        $product = $this->kept($release, 10);
        $order = $this->sold($product, 4);
        $first = $this->deliveriesOf($order)[0];
        $this->send($first, 2);
        $rest = array_values(array_filter($this->deliveriesOf($order), static fn (array $picking): bool => $picking['id'] !== $first['id']));
        $this->assertCount(1, $rest);
        $this->shop->call('stock.picking', 'action_cancel', [$rest[0]['id']]);

        $context = ['active_id' => $first['id'], 'active_ids' => [$first['id']], 'active_model' => 'stock.picking'];
        $window = $this->shop->create('stock.return.picking', ['picking_id' => $first['id']], $context);
        $line = $this->shop->find('stock.return.picking.line', [['wizard_id', '=', $window]], ['quantity'])[0]['id'];
        $this->shop->write('stock.return.picking.line', $line, ['quantity' => 1]);
        $this->shop->call('stock.return.picking', (int) $release >= 18 ? 'action_create_returns' : 'create_returns', [$window], $context);
        $return = array_values(array_filter($this->deliveriesOf($order), static fn (array $picking): bool => !in_array($picking['id'], [$first['id'], $rest[0]['id']], true)));
        $this->assertCount(1, $return);
        $this->send($return[0], 1);

        $this->assertSame([9.0, 0.0], $this->shelf($product));
        $this->assertEquals(1, $this->shop->find('sale.order.line', [['order_id', '=', $order]], ['qty_delivered'])[0]['qty_delivered']);
        $this->assertSame(['done', 'cancel', 'done'], array_column($this->deliveriesOf($order), 'state'));
    }

    #[DataProvider('releasesAtHand')]
    public function test_one_barcode_is_not_given_to_two_products(string $release): void
    {
        $this->stand($release);
        $barcode = '29' . random_int(10000000000, 99999999999);
        $this->kept($release, 1, $barcode);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage($barcode);
        $this->kept($release, 1, $barcode);
    }

    #[DataProvider('releasesAtHand')]
    public function test_an_article_of_a_company_has_its_price_in_a_list_of_no_company_only_from_19_on(string $release): void
    {
        $this->stand($release);
        $north = $this->here['companies']['north'];
        $article = $this->books->create('product.template', ['name' => "{$this->mark} cream", 'company_id' => $north]);
        $money = $this->books->find('res.currency', [['name', '=', 'SAR']], ['name'])[0]['id'];
        $price = function (int|false $companyOfTheList) use ($article, $money): array {
            $list = $this->books->create('product.pricelist', ['name' => $this->mark, 'currency_id' => $money, 'company_id' => $companyOfTheList]);
            $item = $this->books->create('product.pricelist.item', ['pricelist_id' => $list, 'applied_on' => '1_product', 'product_tmpl_id' => $article, 'compute_price' => 'fixed', 'fixed_price' => 80]);
            $read = $this->books->one('product.pricelist.item', $item, ['company_id', 'currency_id']);

            return [$read['company_id'][0] ?? false, $read['currency_id'][0]];
        };
        $this->assertSame([$north, $money], $price($north));
        if ((int) $release < 19) {
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('Incompatible companies');
        }
        $this->assertSame([$north, $money], $price(false), 'the price takes the company of its article');
    }
}
