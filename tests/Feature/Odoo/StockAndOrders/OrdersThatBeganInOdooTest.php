<?php

namespace Tests\Feature\Odoo\StockAndOrders;

use App\Models\Odoo\OdooHeard;
use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Contracts\NamesReferences;
use App\Services\Odoo\Engine\HearingRun;
use App\Services\Odoo\StockAndOrders\Orders\SalePolicy;
use App\Services\Odoo\StockAndOrders\Support\Refs;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Odoo\StockAndOrders\Support\TellsOfOrders;
use Tests\TestCase;

class OrdersThatBeganInOdooTest extends TestCase
{
    use TellsOfOrders;

    private const MARKED = ['from_odoo' => ['mark_field' => 'x_channel', 'mark_value' => 'KW-SHOP', 'makes_orders' => true]];

    protected function setUp(): void
    {
        parent::setUp();
        $this->shareOrdersWithOdoo(self::MARKED);
        DB::table('odoo_scopes')->update(['storefront_country' => StorefrontResolver::fromConfig()->defaultCountry()]);
        DB::table('currencies')->insertOrIgnore([['code' => 'KWD', 'name' => 'Dinar', 'symbol' => 'KD', 'exchange_rate' => 1, 'status' => 1]]);
        DB::table('business_settings')->updateOrInsert(['type' => 'system_default_currency'], ['value' => DB::table('currencies')->where('code', 'KWD')->value('id')]);
        cache()->flush();
        $this->odoo->put('product.product', ['uom_id' => 1], self::REMOTE_PRODUCT);
        if (!Schema::hasColumn('orders', 'transaction_ref')) {
            Schema::table('orders', static fn (Blueprint $table) => $table->string('transaction_ref')->nullable());
        }
    }

    public function test_a_marked_sale_is_one_order_with_its_amounts_to_three_decimals_and_its_units_are_taken_off_once(): void
    {
        $place = $this->openPlace();
        $sale = $this->saleThere();
        for ($time = 1; $time <= 10; $time++) {
            $this->hearAll();
            $this->hear($place);
            $this->tell();
        }

        $order = DB::table('orders')->sole();
        $this->assertSame(['3.294', '0.109', '0.315', '1.000', 'unpaid', 'confirmed', 1, 'S' . $sale], [
            number_format((float) $order->order_amount, 3), number_format((float) $order->total_tax_amount, 3), number_format((float) $order->discount_amount, 3), number_format((float) $order->shipping_cost, 3),
            $order->payment_status, $order->order_status, $order->customer_id, $order->transaction_ref,
        ]);
        $this->assertSame(8, $this->inTheStore());
        $this->assertSame([], $this->odoo->deeds(), 'nothing of it is told back');
        $this->assertSame($sale, $this->saleOf(Refs::order($order->id))['id']);
        $line = app(LinkBook::class)->remoteOf($this->scope, Refs::order($order->id, line: (string) DB::table('order_details')->value('id')), Refs::SALE_LINE);
        $this->assertSame([self::REMOTE_PRODUCT, $sale], [$this->odoo->records['sale.order.line'][$line->id]['product_id'], $this->odoo->records['sale.order.line'][$line->id]['order_id']]);
    }

    public function test_without_the_mark_or_with_that_of_another_shop_it_is_not_even_read(): void
    {
        $this->openPlace();
        $this->saleThere(['x_channel' => 'BH-SHOP']);
        $this->saleThere(['x_channel' => false]);
        $this->hearAll();
        $this->assertSame([0, 0], [DB::table('orders')->count(), OdooHeard::query()->where('model', Refs::SALE)->count()]);

        $this->salesPolicy(['from_odoo' => ['makes_orders' => true]]);
        $this->saleThere();
        $this->hearAll();
        $this->assertSame([0, 0], [DB::table('orders')->count(), OdooHeard::query()->where('model', Refs::SALE)->count()]);
    }

    public function test_a_marked_sale_waits_for_a_person_while_orders_are_not_made_by_themselves_and_an_offer_waits_for_nobody(): void
    {
        $this->openPlace();
        $this->salesPolicy(['from_odoo' => ['mark_field' => 'x_channel', 'mark_value' => 'KW-SHOP']]);
        $sale = $this->saleThere();
        $offer = $this->saleThere(['state' => 'sent'], isConfirmed: false);
        $this->hearAll();

        $this->assertSame(['began_in_odoo', null, 0], [$this->reasonAside('sale.order:' . $sale), $this->reasonAside('sale.order:' . $offer), DB::table('orders')->count()]);
    }

    public function test_whatever_is_in_doubt_makes_no_order_and_is_named(): void
    {
        $this->openPlace();
        $this->odoo->put('res.currency', ['name' => 'BHD'], 5);
        $sales = [
            'customer_not_tied' => $this->saleThere(['partner_id' => 77]),
            'currency_differs' => $this->saleThere(['currency_id' => 5]),
            'product_not_tied' => $this->saleThere(product: 555),
            'not_whole_units' => $this->saleThere(units: 1.5),
        ];
        $wrong = $this->saleThere();
        $this->odoo->put('sale.order', ['amount_total' => 9.999], $wrong);
        $ours = $this->saleThere(['client_order_ref' => $this->ourPrefix() . 'ORDER-9']);
        $this->hearAll();

        foreach ($sales + ['total_differs' => $wrong, 'our_reference_not_tied' => $ours] as $reason => $sale) {
            $this->assertSame($reason, $this->reasonAside('sale.order:' . $sale));
        }
        $this->assertSame(0, DB::table('orders')->count());
    }

    public function test_an_order_of_a_country_that_orders_do_not_name_is_not_written_as_one_of_the_default_country(): void
    {
        DB::table('odoo_scopes')->update(['storefront_country' => 'KW']);
        $this->openPlace();
        $sale = $this->saleThere();
        $this->hearAll();

        $this->assertSame(['market_not_recorded', 0], [$this->reasonAside('sale.order:' . $sale), DB::table('orders')->count()]);
    }

    public function test_what_a_person_did_to_our_sale_there_is_shown_and_not_followed(): void
    {
        DB::table('odoo_scopes')->update(['storefront_country' => 'KW']);
        $this->openPlace();
        $this->salesPolicy(self::MARKED + [SalePolicy::CONFIRM_WHEN => SalePolicy::PLACED]);
        $this->place();
        $this->tell();
        $sale = $this->saleOf(Refs::order(100))['id'];
        $this->odoo->put('sale.order', ['amount_total' => 2.0], $sale);
        $this->hearAll();
        $this->assertSame('total_differs', $this->reasonAside());

        $this->odoo->cancelSale($sale, ['context' => ['disable_cancel_warning' => true]]);
        $this->hearAll();
        $this->assertSame(['cancelled_in_odoo', 'pending'], [$this->reasonAside(), DB::table('orders')->value('order_status')]);
        $this->assertSame(1, DB::table('orders')->count());
    }

    private function hearAll(): void
    {
        app(HearingRun::class)->run(evenIfNotDue: true);
    }

    private function ourPrefix(): string
    {
        return str_replace('ORDER-0', '', app(NamesReferences::class)->referenceOf($this->scope, Refs::order(0)));
    }

    private function saleThere(array $values = [], int $product = self::REMOTE_PRODUCT, float $units = 2, bool $isConfirmed = true): int
    {
        $tax = [[6, 0, [self::REMOTE_TAX]]];
        $sale = $this->odoo->newSale(lines: [
            ['product_id' => $product, 'product_uom_qty' => $units, 'price_unit' => 1.25, 'tax_ids' => $tax, 'product_uom_id' => 1, 'display_type' => false],
            ['product_id' => self::DISCOUNT, 'product_uom_qty' => 1, 'price_unit' => -0.315, 'tax_ids' => $tax, 'product_uom_id' => 1, 'display_type' => false],
            ['product_id' => self::SHIPPING, 'product_uom_qty' => 1, 'price_unit' => 1.0, 'product_uom_id' => 1, 'display_type' => false],
        ], values: $values + ['partner_id' => self::PARTNER, 'x_channel' => 'KW-SHOP']);
        if ($isConfirmed) {
            $this->odoo->confirmSale($sale);
        }

        return $sale;
    }
}
