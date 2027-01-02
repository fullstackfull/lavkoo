<?php

namespace Tests\Feature\Odoo\Documents;

use App\Enums\Odoo\DocumentState;
use App\Enums\Odoo\OdooDomain;
use App\Enums\Odoo\SyncDirection;
use App\Models\Odoo\OdooPolicy;
use App\Models\OdooDocument;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\MatchingPeriod;
use App\Services\Odoo\Data\MatchingRow;
use App\Services\Odoo\Documents\DocumentWrites;
use App\Services\Odoo\Documents\Matching\OrdersToMatch;
use App\Services\Odoo\Engine\HearingRun;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsOdooDocuments;
use Tests\TestCase;

class WhatBecameOfADocumentComesBackTest extends TestCase
{
    use BuildsOdooDocuments;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildOdooDocuments();
        $this->taxedAt('10');
        $this->open(DocumentWrites::CREATE_INVOICE, DocumentWrites::POST_INVOICE);
        $this->sold(lines: [['price' => 100, 'tax' => 10]], as: ['order_amount' => 110, 'total_tax_amount' => 10]);
        $this->tell();
        OdooPolicy::query()->whereIn('domain', [OdooDomain::Invoicing->value, OdooDomain::Payments->value])->update(['direction' => SyncDirection::Both->value]);
    }

    public function test_an_invoice_paid_in_odoo_is_shown_as_paid_and_nothing_else_moves(): void
    {
        $orders = DB::table('orders')->get()->toJson();
        $this->changedThere(['amount_residual' => 0.0, 'payment_state' => 'paid']);
        $before = $this->odoo->writes();

        app(HearingRun::class)->run(evenIfNotDue: true);

        $document = OdooDocument::query()->sole();
        $this->assertSame([DocumentState::Posted, 'paid'], [$document->state, $document->payment_state]);
        $this->assertMoney('0', $document->amount_open);
        $this->assertSame($orders, DB::table('orders')->get()->toJson());
        $this->assertSame($before, $this->odoo->writes());
        $this->assertSame([0, 0], [DB::table('refund_transactions')->count(), DB::table('wallet_transactions')->count()]);
    }

    public function test_an_invoice_cancelled_or_changed_there_says_so(): void
    {
        $this->changedThere(['state' => 'cancel']);
        app(HearingRun::class)->run(evenIfNotDue: true);
        $this->assertSame(DocumentState::Cancelled, OdooDocument::query()->sole()->state);

        $this->changedThere(['state' => 'posted', 'amount_total' => 90.0]);
        app(HearingRun::class)->run(evenIfNotDue: true);
        $this->assertSame(DocumentState::Differs, OdooDocument::query()->sole()->state);
    }

    public function test_an_invoice_that_is_not_tied_here_is_not_taken(): void
    {
        $this->odoo->put('account.move', ['ref' => 'SOMEBODY-ELSES', 'move_type' => 'out_invoice', 'state' => 'posted', 'company_id' => 1, 'amount_total' => 77.0, 'amount_residual' => 77.0]);

        app(HearingRun::class)->run(evenIfNotDue: true);

        $this->assertSame(1, OdooDocument::query()->count());
        $this->assertSame(0, DB::table('odoo_heard')->where('state', 'done')->where('remote_id', '!=', OdooDocument::query()->sole()->odoo_id)->count());
    }

    public function test_the_shop_and_odoo_give_the_same_events_and_amounts_to_match(): void
    {
        $this->open(
            DocumentWrites::CREATE_PAYMENT, DocumentWrites::POST_PAYMENT, DocumentWrites::CREATE_CREDIT_NOTE, DocumentWrites::POST_CREDIT_NOTE,
            DocumentWrites::CREATE_REFUND, DocumentWrites::POST_REFUND,
        );
        $this->givenBack(id: 7, order: 100, line: 1000, amount: '55', quantity: null);
        $this->tell();
        $this->travel(11)->minutes();
        $this->tell();

        $rows = [...app(OrdersToMatch::class)->rows($this->scope, new MatchingPeriod(from: '2026-01-01', until: '2027-12-31', timezone: 'Asia/Riyadh'))];
        $of = static fn (string $side): array => collect($rows)->where('side', $side)->mapWithKeys(static fn (MatchingRow $row): array => [$row->event => (float) $row->amount])->sortKeys()->all();

        $this->assertSame(['credit_note:refund.7' => -55.0, 'order:100' => 110.0, 'payment:order.100' => 110.0, 'refund:7' => -55.0], $of('shop'));
        $this->assertSame($of('shop'), $of('odoo'));
        $this->assertSame([true], array_values(array_unique(array_column($rows, 'isFinal'))));
        $this->assertCount(count($rows), [...app(OrdersToMatch::class)->rowsOf($this->scope, new LocalRef(type: 'refund', id: '7'))]);
    }

    /** @param array<string, mixed> $values */
    private function changedThere(array $values): void
    {
        $this->odoo->now = date('Y-m-d H:i:s', strtotime($this->odoo->now) + 60) . '.000000';
        $this->odoo->put('account.move', $values, $this->theOnly('account.move')['id']);
    }
}
