<?php

namespace Tests\Feature\Odoo\Purchases;

use App\Enums\Odoo\OdooDomain;
use App\Models\Odoo\OdooEvent;
use App\Models\Odoo\OdooScopeRow;
use App\Services\DirectSupply\Support\ShopNews;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Tests\Support\Odoo\FakeOdooServer;

/** The same journeys on the simulator as on the laboratory, and answers that are lost on purpose, which a real server does not do when it is asked to. */
class AgainstTheSimulatorTest extends JourneysOfAPurchaseTestCase
{
    /** Which release answers here; the two before it stand below. */
    protected const RELEASE = '19.0';

    private FakeOdooServer $server;

    protected function setUp(): void
    {
        parent::setUp();
        OdooScopeRow::query()->delete();
        Http::swap(new Factory());
        Http::preventStrayRequests();
        $this->server = FakeOdooServer::lab(static::RELEASE)->listen('https://simulator.test', 'simulated');
        $this->standOn($this->server->where());
    }

    public function test_an_order_and_a_bill_whose_answers_were_lost_stand_there_once(): void
    {
        $order = $this->sold(isConfirmedThere: false);
        $this->policy(OdooDomain::Dropship, ['purchase_order_made_by' => 'shop']);
        $this->server->loseTheAnswer('purchase.order.create');
        $this->work($order);
        $this->assertSame([OdooEvent::TOLD, null], $this->tellAgain($order, ShopNews::REQUEST_READY));
        $this->assertCount(1, $this->askedThere($order));

        $bill = $this->billed($order->supplier, $order, 'LOST-1');
        $this->server->loseTheAnswer('account.move.create');
        $this->work($bill);
        $this->assertSame([OdooEvent::TOLD, null], $this->tellAgain($bill, ShopNews::BILL_APPROVED));
        $this->assertSame([1, 1, 1, []], [count($this->server->rows('account.move', ['ref' => 'LOST-1'])), $this->server->countCalls('purchase.order.create'), $this->server->countCalls('account.move.create'), $this->server->ordersLeft()]);
    }
}
