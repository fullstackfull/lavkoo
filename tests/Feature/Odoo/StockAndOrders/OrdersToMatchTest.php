<?php

namespace Tests\Feature\Odoo\StockAndOrders;

use App\Enums\Odoo\OdooDomain;
use App\Enums\Odoo\SyncDirection;
use App\Models\OdooDelivery;
use App\Models\ReturnShipment;
use App\Services\Odoo\Data\MatchingPeriod;
use App\Services\Odoo\Data\MatchingRow;
use App\Services\Odoo\Documents\Choices\DocumentChoices;
use App\Services\Odoo\StockAndOrders\Matching\OrdersToMatch;
use App\Services\Odoo\StockAndOrders\Orders\SalePolicy;
use App\Services\Odoo\StockAndOrders\Support\Refs;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Odoo\StockAndOrders\Support\TellsOfOrders;
use Tests\TestCase;

class OrdersToMatchTest extends TestCase
{
    use TellsOfOrders;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shareOrdersWithOdoo([SalePolicy::CONFIRM_WHEN => SalePolicy::PLACED]);
        $this->openPlace();
        if (!Schema::hasTable('return_shipments')) {
            (require database_path('installation-tables/2026_08_09_700005_create_return_shipments_table.php'))->up();
        }
        ReturnShipment::query()->forceCreate(['reference' => 'RMA-1', 'order_id' => 100, 'product_id' => self::PRODUCT, 'qty' => 1, 'status' => ReturnShipment::STATUS_RECEIVED]);
        ReturnShipment::query()->forceCreate(['reference' => 'RMA-2', 'order_id' => 100, 'product_id' => self::PRODUCT, 'qty' => 1, 'status' => ReturnShipment::STATUS_AUTHORIZED]);
    }

    public function test_an_order_and_its_sale_are_one_event_with_amounts_to_three_decimals_and_the_pieces_that_left(): void
    {
        $this->place();
        $this->tell();
        OdooDelivery::query()->create(['scope_id' => $this->scope->id, 'remote_id' => 7, 'sale_type' => 'order', 'sale_id' => 100, 'way' => OdooDelivery::OUT, 'state' => 'done', 'lines' => [['ready' => '1']]]);
        OdooDelivery::query()->create(['scope_id' => $this->scope->id, 'remote_id' => 8, 'sale_type' => 'order', 'sale_id' => 100, 'way' => OdooDelivery::OUT, 'state' => 'confirmed', 'lines' => [['ready' => '1']]]);

        $rows = $this->today();
        $this->assertSame([['shop', 'order:100', 'KWD', 3.294], ['odoo', 'order:100', 'KWD', 3.294]], array_map(static fn (MatchingRow $row): array => [$row->side, $row->event, $row->currency, (float) $row->amount], $rows));
        $this->assertSame([[2.0, 0.0, 1.0], [1.0, 0.0]], [[(float) $rows[0]->figures['quantity'], (float) $rows[0]->figures['delivered'], (float) $rows[0]->figures['returned']], [(float) $rows[1]->figures['delivered'], (float) $rows[1]->figures['returned']]]);
        $this->assertTrue($rows[1]->isFinal);
        $this->assertEquals($rows, [...app(OrdersToMatch::class)->rowsOf($this->scope, Refs::order(100))]);
    }

    public function test_a_sale_sold_for_a_seller_is_not_looked_for_there_and_one_nobody_decided_on_is_missing(): void
    {
        $this->salesPolicy([SalePolicy::TELLS => ['seller' => true]]);
        $this->place(100, ['seller_is' => 'seller', 'seller_id' => 3]);
        $this->assertSame(['shop'], array_column([...app(OrdersToMatch::class)->rowsOf($this->scope, Refs::order(100))], 'side'));

        $this->setOdooPolicy($this->scope, OdooDomain::Invoicing, SyncDirection::ToOdoo, ['settings' => [DocumentChoices::SELLER_SALES => DocumentChoices::AGENT]]);
        $this->assertSame([], [...app(OrdersToMatch::class)->rowsOf($this->scope, Refs::order(100))]);
    }

    public function test_a_sale_only_one_side_has_stands_alone_and_one_that_was_cancelled_on_both_is_none(): void
    {
        $this->place();
        $there = $this->odoo->newSale(lines: [['product_id' => self::REMOTE_PRODUCT, 'product_uom_qty' => 1, 'price_unit' => 4.5]]);
        $this->odoo->confirmSale($there);
        $this->place(101, ['order_status' => 'canceled']);

        $this->assertSame([['shop', 'order:100'], ['odoo', 'odoo:sale.order:' . $there]], array_map(static fn (MatchingRow $row): array => [$row->side, $row->event], $this->today()));
    }

    public function test_both_sides_are_given_when_only_one_of_them_lies_in_the_period(): void
    {
        $this->place();
        $this->tell();
        DB::table('orders')->update(['created_at' => now()->addDays(3)]);
        $this->travel(4)->days();

        $rows = $this->on(now()->subDays(4)->toDateString());
        $this->assertEqualsCanonicalizing(['shop', 'odoo'], array_column($rows, 'side'));
        $this->assertEqualsCanonicalizing(['shop', 'odoo'], array_column($this->on(now()->subDay()->toDateString()), 'side'));
    }

    /** @return list<MatchingRow> */
    private function today(): array
    {
        return $this->on(now()->toDateString());
    }

    /** @return list<MatchingRow> */
    private function on(string $day): array
    {
        return [...app(OrdersToMatch::class)->rows($this->scope, new MatchingPeriod(from: $day, until: $day, timezone: config('app.timezone')))];
    }
}
