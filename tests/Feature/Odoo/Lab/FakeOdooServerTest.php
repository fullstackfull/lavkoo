<?php

namespace Tests\Feature\Odoo\Lab;

use App\Enums\Odoo\OdooDomain;
use App\Enums\Odoo\SyncDirection;
use App\Enums\Odoo\WriteResult;
use App\Models\SalesChannelAccount;
use App\Services\Accounting\Odoo\OdooAnswer;
use App\Services\Accounting\Odoo\OdooClient;
use App\Services\Accounting\Odoo\OdooTransport;
use App\Services\Odoo\Contracts\ReadsOdoo;
use App\Services\Odoo\Contracts\WritesToOdoo;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooOperation;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Engine\OdooStoppedHere;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Odoo\FakeOdooDoesNotKnow;
use Tests\Support\Odoo\FakeOdooServer;
use Tests\Support\Odoo\PlainOdooWrite;
use Tests\Support\Odoo\StandsOnFakeOdoo;
use Tests\TestCase;

/** The simulator, reached as the shop reaches Odoo. That it answers as the real one does is checked by `scripts/odoo-lab/lab.sh compare <release>`. */
class FakeOdooServerTest extends TestCase
{
    use StandsOnFakeOdoo;

    private OdooScope $scope;

    private OdooOperation $create;

    private OdooOperation $confirm;

    private function stand(string $release = '19.0', ?OdooTransport $transport = null): void
    {
        $this->scope = $this->standOnFakeOdoo($release, $transport);
        $this->create = new OdooOperation(name: 'lab.create_order', domain: OdooDomain::Sales, model: 'sale.order', method: 'create');
        $this->confirm = new OdooOperation(name: 'lab.confirm_order', domain: OdooDomain::Sales, model: 'sale.order', method: 'action_confirm');
        $this->declareOdooWrites($this->create, $this->confirm);
        $this->setOdooPolicy($this->scope, OdooDomain::Sales, SyncDirection::ToOdoo);
    }

    private function ask(string $model, string $method, array $ids, array $values, array $context = []): OdooAnswer
    {
        return app(OdooClient::class)->change(SalesChannelAccount::query()->findOrFail($this->scope->accountId), $model, $method, $ids, $values, $context + ['allowed_company_ids' => [$this->scope->companyId]]);
    }

    /** @return array<string, mixed> */
    private function orderOf(float $quantity, string $reference = 'S-100'): array
    {
        $here = $this->fakeOdoo->where();

        return [
            'partner_id' => $here['partners']['customer'], 'company_id' => $here['companies']['north'], 'client_order_ref' => $reference,
            'order_line' => [[0, 0, ['product_id' => $here['products']['lipstick_variants'][0], 'product_uom_qty' => $quantity, 'price_unit' => 100.0]]],
        ];
    }

    private function newOrder(string $id = '100'): PlainOdooWrite
    {
        return new PlainOdooWrite($this->create, new LocalRef('order', $id), $this->orderOf(2, "S-{$id}"), [['client_order_ref', '=', "S-{$id}"]], ['amount_total' => '220']);
    }

    /** @return array<string, array{0: string, 1: OdooTransport}> */
    public static function waysIn(): array
    {
        return ['19.0 over JSON-2' => ['19.0', OdooTransport::Json2], '19.0 over XML-RPC' => ['19.0', OdooTransport::XmlRpc], '18.0' => ['18.0', OdooTransport::XmlRpc], '17.0' => ['17.0', OdooTransport::XmlRpc]];
    }

    #[DataProvider('waysIn')]
    public function test_an_order_holds_the_goods_and_its_delivery_takes_them_off_the_shelf(string $release, OdooTransport $transport): void
    {
        $this->stand($release, $transport);
        $red = $this->fakeOdoo->where()['products']['lipstick_variants'][0];
        $shelf = ['product_id' => $red, 'location_id' => $this->fakeOdoo->where()['stock_locations']['north']];

        $order = $this->ask('sale.order', 'create', [], $this->orderOf(2))->ids()[0];
        $this->assertTrue($this->ask('sale.order', 'action_confirm', [$order], [])->ok());
        $this->assertSame([10.0, 2.0], [$this->fakeOdoo->rows('stock.quant', $shelf)[0]['quantity'], $this->fakeOdoo->rows('stock.quant', $shelf)[0]['reserved_quantity']]);

        $picking = $this->fakeOdoo->value('sale.order', $order, 'picking_ids')[0];
        foreach ($this->fakeOdoo->value('stock.picking', $picking, 'move_ids') as $move) {
            $this->ask('stock.move', 'write', [$move], ['quantity' => 2, 'picked' => true]);
        }
        $this->ask('stock.picking', 'button_validate', [$picking], []);
        $this->ask('stock.picking', 'button_validate', [$picking], []);
        $this->assertSame([8.0, 0.0], [$this->fakeOdoo->rows('stock.quant', $shelf)[0]['quantity'], $this->fakeOdoo->rows('stock.quant', $shelf)[0]['reserved_quantity']]);
        $this->assertEquals([200.0, 20.0, 220.0], [$this->fakeOdoo->value('sale.order', $order, 'amount_untaxed'), $this->fakeOdoo->value('sale.order', $order, 'amount_tax'), $this->fakeOdoo->value('sale.order', $order, 'amount_total')]);
    }

    #[DataProvider('releasesOfOdoo')]
    public function test_an_answer_lost_after_the_write_leaves_one_order_however_often_it_is_sent(string $release): void
    {
        $this->stand($release);
        $this->fakeOdoo->loseTheAnswer('sale.order.create');

        foreach (range(1, 10) as $ignored) {
            $answer = app(WritesToOdoo::class)->perform($this->scope, $this->newOrder());
        }

        $this->assertSame(WriteResult::FoundThere, $answer->result);
        $this->assertCount(1, $this->fakeOdoo->rows('sale.order', ['client_order_ref' => 'S-100']));
        $this->assertSame(1, $this->fakeOdoo->countCalls('sale.order.create'));
        $this->assertSame([], $this->fakeOdoo->ordersLeft());
    }

    public function test_a_call_that_never_arrived_is_not_taken_for_a_write(): void
    {
        $this->stand();
        $this->fakeOdoo->loseTheCall('sale.order.create');

        $this->assertNotContains(app(WritesToOdoo::class)->perform($this->scope, $this->newOrder())->result, [WriteResult::Done, WriteResult::FoundThere]);
        $this->assertSame([], $this->fakeOdoo->rows('sale.order'));
    }

    public function test_half_a_page_is_never_taken_for_the_whole(): void
    {
        $this->stand();
        $read = fn (): array => iterator_to_array(app(ReadsOdoo::class)->all($this->scope, 'product.product', [], ['name']), false);
        $whole = count($read());
        $this->assertGreaterThan(4, $whole);

        foreach (['halfAPage', 'cutTheAnswer'] as $fault) {
            $this->fakeOdoo->{$fault}('product.product.search_read');
            try {
                $read();
                $this->fail("{$fault} passed for the whole list.");
            } catch (OdooStoppedHere) {
                $this->assertSame([], $this->fakeOdoo->ordersLeft());
            }
        }
        $this->assertCount($whole, $read());
    }

    public function test_a_right_or_a_company_taken_away_stops_the_write_by_its_name(): void
    {
        $this->stand();
        $this->fakeOdoo->withdrawRight('sale.order', 'c');
        $this->assertSame('odoo_refused_the_right', app(WritesToOdoo::class)->perform($this->scope, $this->newOrder('1'))->reason);

        $this->fakeOdoo->giveRight('sale.order', 'c')->withdrawCompany($this->scope->companyId);
        $this->assertFalse(app(WritesToOdoo::class)->perform($this->scope, $this->newOrder('2'))->isDone());

        $this->fakeOdoo->withdrawKey();
        $this->assertFalse(app(WritesToOdoo::class)->perform($this->scope, $this->newOrder('3'))->isDone());
        $this->assertSame([], $this->fakeOdoo->rows('sale.order'));
    }

    public function test_an_order_for_a_company_the_user_is_not_in_is_refused(): void
    {
        $this->stand();
        $answer = $this->ask('sale.order', 'create', [], ['company_id' => $this->fakeOdoo->where()['companies']['east']] + $this->orderOf(1));
        $this->assertSame([true, 403], [$answer->isRefusal(), $answer->response->status]);
    }

    public function test_a_pause_asked_for_and_a_broken_gate_are_heard(): void
    {
        $this->stand();
        $this->fakeOdoo->tooManyCalls('sale.order.create')->breakWith(502, 'res.partner.create', afterTheWork: true);

        $this->assertFalse($this->ask('sale.order', 'create', [], $this->orderOf(1))->ok());
        $this->assertSame([], $this->fakeOdoo->rows('sale.order'));
        $this->assertTrue($this->ask('res.partner', 'create', [], ['name' => 'Kept'])->mayHaveActed());
        $this->assertCount(1, $this->fakeOdoo->rows('res.partner', ['name' => 'Kept']));
    }

    #[DataProvider('releasesOfOdoo')]
    public function test_two_orders_of_one_moment_hold_the_last_pieces_twice_as_the_real_one_does(string $release): void
    {
        $this->stand($release);
        $orders = array_map(fn (string $reference): int => $this->ask('sale.order', 'create', [], $this->orderOf(10, $reference))->ids()[0], ['A', 'B']);

        $this->fakeOdoo->confirmTogether($orders);

        foreach ($orders as $order) {
            $this->assertSame('assigned', $this->fakeOdoo->value('stock.picking', $this->fakeOdoo->value('sale.order', $order, 'picking_ids')[0], 'state'));
        }
        $red = $this->fakeOdoo->where()['products']['lipstick_variants'][0];
        $this->assertSame(-10.0, $this->fakeOdoo->value('product.product', $red, 'free_qty', $this->scope->companyId));
    }

    public function test_on_releases_that_cannot_say_nothing_the_work_is_done_and_a_fault_comes_back(): void
    {
        $this->stand('17.0');
        $order = $this->ask('sale.order', 'create', [], $this->orderOf(2))->ids()[0];
        $this->ask('sale.order', 'action_confirm', [$order], []);
        $context = ['active_model' => 'sale.order', 'active_ids' => [$order], 'active_id' => $order];
        $window = $this->ask('sale.advance.payment.inv', 'create', [], ['advance_payment_method' => 'delivered', 'sale_order_ids' => [[6, 0, [$order]]]], $context)->ids()[0];

        $this->assertTrue($this->ask('sale.advance.payment.inv', 'create_invoices', [$window], [], $context)->isRefusal());
        $this->assertCount(1, $this->fakeOdoo->value('sale.order', $order, 'invoice_ids'));
    }

    public function test_what_is_not_built_says_so_by_name(): void
    {
        $this->stand();
        $this->expectException(FakeOdooDoesNotKnow::class);
        $this->expectExceptionMessage('sale.order.action_quotation_send');
        $order = $this->ask('sale.order', 'create', [], $this->orderOf(1))->ids()[0];
        $this->ask('sale.order', 'action_quotation_send', [$order], []);
    }

    public function test_two_servers_with_the_same_ids_are_two_databases(): void
    {
        $this->stand();
        $other = FakeOdooServer::lab('19.0')->listen('https://other.example.test', 'other');
        $mine = app(WritesToOdoo::class)->perform($this->scope, $this->newOrder());

        $this->assertEquals(new RemoteRef('sale.order', 1), $mine->ref);
        $this->assertSame([], $other->rows('sale.order'));
        $this->assertNotSame($other->rows('res.company')[0]['create_date'], $this->fakeOdoo->rows('res.company')[0]['create_date']);
    }

    #[DataProvider('releasesOfOdoo')]
    public function test_what_a_reader_of_the_catalogue_and_of_the_shelves_asks_is_answered(string $release): void
    {
        $this->stand($release);
        $here = $this->fakeOdoo->where();
        $odoo = app(ReadsOdoo::class);
        $unit = iterator_to_array($odoo->all($this->scope, 'uom.uom', [['name', '=', 'Units']], ['factor']), false)[0];
        $this->assertEquals(1, $unit->values['factor']);
        $this->assertSame('kg', $odoo->one($this->scope, new RemoteRef(model: 'product.product', id: $here['products']['lipstick_variants'][0]), ['weight_uom_name'])->values['weight_uom_name']);

        ['north' => $shelf, 'gulf' => $another] = $here['stock_locations'];
        $this->assertSame([1, 0], [$odoo->count($this->scope, 'stock.location', [['id', '=', $shelf], ['id', 'child_of', [$shelf]]]), $odoo->count($this->scope, 'stock.location', [['id', '=', $another], ['id', 'child_of', [$shelf]]])]);
        $this->assertLessThanOrEqual(gmdate('Y-m-d H:i:s'), $this->fakeOdoo->rows('product.template', [])[0]['write_date'], 'what the lab starts with is not of the future, whatever zone the shop is in');
    }
}
