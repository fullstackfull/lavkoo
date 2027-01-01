<?php

namespace Tests\Feature\Odoo\Engine;

use App\Models\SalesChannelAccount;
use App\Services\Accounting\Odoo\OdooTransport;
use App\Services\Odoo\Contracts\ReadsOdoo;
use App\Services\Odoo\Engine\OdooStoppedHere;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Http;
use Tests\Support\Odoo\FakeOdooServer;

/** The same as on the real one, and what nobody can order a real one to do. */
class OnTheSimulatorOfOdoo19Test extends MeetsAnOdooTestCase
{
    protected const RELEASE = '19.0';

    protected const TRANSPORT = OdooTransport::Json2;

    private FakeOdooServer $simulator;

    protected function findTheOdoo(): array
    {
        Http::swap(new HttpFactory());
        $this->simulator = FakeOdooServer::lab(static::RELEASE);

        return $this->simulator->where() + ['release' => static::RELEASE];
    }

    protected function connectToIt(): SalesChannelAccount
    {
        $account = $this->odooEngineConnection(static::TRANSPORT);
        $this->simulator->serve($account);

        return $account->fresh();
    }

    protected function loseTheAnswerOf(string $method): void
    {
        $this->simulator->loseTheAnswer($method);
    }

    protected function expectNoContactWithoutAName(): void
    {
        // The simulator takes such a contact, which no real one does.
        $this->simulator->refuse('res.partner.create', 'Contacts require a name');
    }

    public function test_an_answer_that_stops_in_the_middle_is_no_empty_answer(): void
    {
        $this->simulator->cutTheAnswer();
        try {
            iterator_to_array(app(ReadsOdoo::class)->all($this->scope, 'res.partner', [], ['name']), false);
            $this->fail('half an answer was taken for a whole one');
        } catch (OdooStoppedHere) {
            $this->assertSame([], $this->simulator->ordersLeft());
        }
    }

    public function test_a_key_that_was_taken_away_stops_this_connection_and_writes_nothing(): void
    {
        $this->simulator->withdrawKey();
        $this->expectException(OdooStoppedHere::class);
        try {
            app(ReadsOdoo::class)->has($this->scope, 'sale.order') && iterator_to_array(app(ReadsOdoo::class)->all($this->scope, 'sale.order', [], ['name']), false);
        } finally {
            $this->simulator->assertNothingWritten();
        }
    }
}
