<?php

namespace Tests\Feature\Odoo\Documents;

use App\Enums\Odoo\DocumentKind;
use App\Enums\Odoo\DocumentState;
use App\Enums\Odoo\OdooDomain;
use App\Models\OdooDocument;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Documents\Corrections\TellsCreditNotes;
use App\Services\Odoo\Documents\DocumentSwitches;
use App\Services\Odoo\Documents\DocumentWaits;
use App\Services\Odoo\Documents\Invoicing\TellsInvoices;
use App\Services\Odoo\Documents\Payments\TellsRefunds;
use App\Services\Refund\WhenACancellationRefundsTheWallet;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsOdooDocuments;
use Tests\TestCase;

class MoneyThatWentBackIsANoteAndAPaymentOfTheirOwnTest extends TestCase
{
    use BuildsOdooDocuments;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildOdooDocuments();
        $this->taxedAt('10');
        $this->open(DocumentSwitches::DRAFT_INVOICE, DocumentSwitches::POST_INVOICE);
    }

    public function test_half_of_a_hundred_and_ten_is_fifty_and_a_tax_of_five(): void
    {
        $this->open(DocumentSwitches::DRAFT_CREDIT_NOTE, DocumentSwitches::POST_CREDIT_NOTE);
        $this->aTwoPieceOrder();
        $this->givenBack(id: 7, order: 100, line: 1000, amount: '55', quantity: 1);

        $this->tellNotes();

        $note = $this->theOnly('account.move', 'out_refund');
        $this->assertMoney('50', $note['amount_untaxed']);
        $this->assertMoney('5', $note['amount_tax']);
        $this->assertSame([1, 'posted', '2026-07-01'], [$note['invoice_line_ids'][0][2]['quantity'], $note['state'], $note['invoice_date']]);
        $this->assertSame($this->theOnly('account.move')['id'], $note['reversed_entry_id']);
        $this->assertMoney('110', $this->theOnly('account.move')['amount_total']);
    }

    public function test_thirds_of_ten_and_the_cancellation_of_the_rest_come_to_all_that_was_paid(): void
    {
        // 3 pieces for 10.00 and 5.00 of delivery, tax in the price. Two pieces went back, then the order was cancelled: 3.33 + 3.33 + 8.34 = 15.00.
        $this->taxedAt('10', isInThePriceThere: true);
        $this->open(DocumentSwitches::DRAFT_CREDIT_NOTE, DocumentSwitches::POST_CREDIT_NOTE);
        $this->sold(lines: [['price' => '3.33333333', 'qty' => 3]], as: ['order_amount' => '15.00', 'shipping_cost' => 5, 'tax_model' => 'include', 'order_status' => 'canceled']);
        $this->invoice();
        $this->givenBack(id: 1, order: 100, line: 1000, amount: '3.33', quantity: 1);
        $this->givenBack(id: 2, order: 100, line: 1000, amount: '3.33', quantity: 1, on: '2026-07-02 09:00:00');
        DB::table('wallet_transactions')->insert(['user_id' => 5, 'transaction_type' => 'order_refund', 'reference' => WhenACancellationRefundsTheWallet::referencesOf(100)[1], 'credit' => '8.34']);

        $this->tellNotes();

        $notes = array_filter($this->odoo->records['account.move'], static fn (array $move): bool => $move['move_type'] === 'out_refund');
        $this->assertCount(3, $notes);
        $this->assertMoney('15', array_reduce($notes, static fn (string $sum, array $note): string => bcadd($sum, (string) $note['amount_total'], 6), '0'));
        $this->assertSame(3, OdooDocument::query()->where('kind', DocumentKind::CreditNote)->where('state', DocumentState::Posted)->count());
    }

    public function test_told_ten_times_and_cut_after_it_was_made_it_is_one_note_and_one_payment(): void
    {
        $this->open(DocumentSwitches::DRAFT_CREDIT_NOTE, DocumentSwitches::POST_CREDIT_NOTE, DocumentSwitches::REGISTER_REFUND);
        $this->aTwoPieceOrder();
        // The invoice is paid, so the note has nothing to settle there but the money that goes back.
        $this->odoo->records['account.move'][$this->theOnly('account.move')['id']]['amount_residual'] = '0';
        $this->givenBack(id: 7, order: 100, line: 1000, amount: '55', quantity: 1);

        foreach (['returns.create_credit_note', 'payments.create_refund', 'payments.match_refund', null, null, null, null, null, null, null] as $cut) {
            $this->odoo->cutAfter = $cut;
            $this->tellNotes();
            $this->tellRefunds();
        }

        $this->assertMoney('0', $this->theOnly('account.move', 'out_refund')['amount_residual']);
        $payment = $this->theOnly('account.payment');
        $this->assertSame(['outbound', 25, 50, 'in_process'], [$payment['payment_type'], $payment['journal_id'], $payment['partner_id'], $payment['state']]);
        $this->assertMoney('55', $payment['amount']);
        $this->assertSame(1, count(array_keys($this->odoo->namesSent(), 'payments.match_refund', true)));
    }

    public function test_the_note_and_the_money_are_two_abilities_and_one_does_not_bring_the_other(): void
    {
        $this->aTwoPieceOrder();
        $this->givenBack(id: 7, order: 100, line: 1000, amount: '55', quantity: 1);
        $before = count($this->odoo->sent);

        $this->tellNotes();
        $this->tellRefunds();
        $this->assertCount($before, $this->odoo->sent);

        $this->open(DocumentSwitches::REGISTER_REFUND);
        $this->tellNotes();
        $this->tellRefunds();
        $this->assertSame(['payments.create_refund', 'payments.post_refund'], array_slice($this->odoo->namesSent(), $before));
    }

    public function test_a_note_a_person_made_in_odoo_for_the_same_amount_is_tied(): void
    {
        $this->open(DocumentSwitches::DRAFT_CREDIT_NOTE);
        $this->aTwoPieceOrder();
        $this->givenBack(id: 7, order: 100, line: 1000, amount: '55', quantity: 1);
        $made = $this->odoo->put('account.move', [
            'move_type' => 'out_refund', 'state' => 'posted', 'company_id' => 10, 'currency_id' => 1, 'amount_total' => '55', 'reversed_entry_id' => $this->theOnly('account.move')['id'],
        ]);

        $this->tellNotes();

        $this->assertSame($made, OdooDocument::query()->where('kind', DocumentKind::CreditNote)->sole()->odoo_id);
        $this->assertNotContains('returns.create_credit_note', $this->odoo->namesSent());
    }

    public function test_a_note_waits_until_its_invoice_is_posted_and_the_posting_calls_it(): void
    {
        app(DocumentSwitches::class)->set(ability: DocumentSwitches::POST_INVOICE, scope: $this->scope(), isOn: false);
        $this->open(DocumentSwitches::DRAFT_CREDIT_NOTE);
        $this->aTwoPieceOrder();
        $this->givenBack(id: 7, order: 100, line: 1000, amount: '55', quantity: 1);
        $this->tellNotes();
        $this->assertNoteWaits(DocumentWaits::INVOICE_NOT_POSTED);

        $this->open(DocumentSwitches::POST_INVOICE);
        $this->invoice();
        $this->assertSame('invoice.posted', $this->odoo->recorded[0]->name);
        $this->odoo->hand(app(TellsCreditNotes::class), $this->scope(), $this->odoo->recorded[0]);

        $this->assertSame(DocumentState::Draft, OdooDocument::query()->where('kind', DocumentKind::CreditNote)->sole()->state);
    }

    public function test_more_than_the_line_was_paid_and_an_order_edited_after_its_invoice_wait_for_a_person(): void
    {
        $this->open(DocumentSwitches::DRAFT_CREDIT_NOTE);
        $this->aTwoPieceOrder();
        $this->givenBack(id: 7, order: 100, line: 1000, amount: '111');
        $this->tellNotes();
        $this->assertNoteWaits(DocumentWaits::MORE_THAN_IS_LEFT);

        DB::table('refund_requests')->update(['amount' => '55']);
        DB::table('order_details')->update(['qty' => 1, 'tax' => 5]);
        DB::table('orders')->update(['order_amount' => 55, 'total_tax_amount' => 5]);
        $this->tellNotes();
        $this->assertNoteWaits(DocumentWaits::EDITED_AFTER_THE_INVOICE);
    }

    public function test_a_refund_the_gateway_has_not_carried_out_is_no_payment_yet(): void
    {
        $this->open(DocumentSwitches::REGISTER_REFUND);
        $this->aTwoPieceOrder(as: ['payment_method' => 'myfatoorah']);
        $this->paidThrough(payment: 'pay-1', covered: [100 => '110']);
        $this->givenBack(id: 7, order: 100, line: 1000, amount: '55', quantity: 1, by: 'digitally_paid');
        DB::table('myfatoorah_refunds')->insert(['refund_request_id' => 7, 'order_id' => 100, 'amount' => 55, 'status' => 'pending', 'payment_attempt_id' => 1]);

        $this->tellRefunds();
        $this->assertSame([], $this->odoo->records['account.payment'] ?? []);
        $this->assertSame(DocumentWaits::REFUND_NOT_CARRIED_OUT, OdooDocument::query()->where('kind', DocumentKind::Refund)->sole()->reason);

        DB::table('myfatoorah_refunds')->update(['status' => 'executed']);
        $this->tellRefunds();
        $this->assertSame(22, $this->theOnly('account.payment')['journal_id']);
    }

    private function aTwoPieceOrder(array $as = []): void
    {
        $this->sold(lines: [['price' => 50, 'qty' => 2, 'tax' => 10]], as: $as + ['order_amount' => 110, 'total_tax_amount' => 10]);
        $this->invoice();
    }

    private function invoice(): void
    {
        $this->odoo->hand(app(TellsInvoices::class), $this->scope(), $this->happened('order.paid', 100));
    }

    private function tellNotes(): void
    {
        $this->odoo->hand(app(TellsCreditNotes::class), $this->scope(), $this->happened('order.cancelled', 100, domain: OdooDomain::Returns));
    }

    private function tellRefunds(): void
    {
        $this->odoo->hand(app(TellsRefunds::class), $this->scope(), $this->happened('order.cancelled', 100, domain: OdooDomain::Payments));
    }

    private function assertNoteWaits(string $reason): void
    {
        $this->assertNull($this->odoo->remoteOf($this->scope(), new LocalRef(type: 'refund', id: '7'), 'account.move'));
        $note = OdooDocument::query()->where('kind', DocumentKind::CreditNote)->sole();
        $this->assertSame([DocumentState::Waiting, $reason], [$note->state, $note->reason]);
    }
}
