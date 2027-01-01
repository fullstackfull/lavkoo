<?php

namespace Tests\Feature\Odoo\Documents;

use App\Enums\Odoo\DocumentKind;
use App\Enums\Odoo\DocumentState;
use App\Enums\Odoo\OdooDomain;
use App\Models\Odoo\OdooPolicy;
use App\Models\OdooDocument;
use App\Services\Odoo\Documents\DocumentWaits;
use App\Services\Odoo\Documents\DocumentWrites;
use App\Services\OperationalCosts\Support\Money;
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
        $this->open(DocumentWrites::CREATE_INVOICE, DocumentWrites::POST_INVOICE);
    }

    public function test_half_of_a_hundred_and_ten_is_fifty_and_a_tax_of_five(): void
    {
        $this->open(DocumentWrites::CREATE_CREDIT_NOTE, DocumentWrites::POST_CREDIT_NOTE);
        $this->aTwoPieceOrder();
        $this->givenBack(id: 7, order: 100, line: 1000, amount: '55', quantity: 1);

        $this->tell('order.cancelled');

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
        $this->open(DocumentWrites::CREATE_CREDIT_NOTE, DocumentWrites::POST_CREDIT_NOTE);
        $this->sold(lines: [['price' => '3.33333333', 'qty' => 3]], as: ['order_amount' => '15.00', 'shipping_cost' => 5, 'tax_model' => 'include', 'order_status' => 'canceled']);
        $this->tell();
        $this->givenBack(id: 1, order: 100, line: 1000, amount: '3.33', quantity: 1);
        $this->givenBack(id: 2, order: 100, line: 1000, amount: '3.33', quantity: 1, on: '2026-07-02 09:00:00');
        DB::table('wallet_transactions')->insert(['user_id' => 5, 'transaction_type' => 'order_refund', 'reference' => WhenACancellationRefundsTheWallet::referencesOf(100)[1], 'credit' => '8.34']);

        $this->tell('order.cancelled');

        $notes = array_filter($this->odoo->records['account.move'], static fn (array $move): bool => $move['move_type'] === 'out_refund');
        $this->assertCount(3, $notes);
        $this->assertMoney('15', array_reduce($notes, static fn (string $sum, array $note): string => (string) Money::of($sum)->plus($note['amount_total']), '0'));
        $this->assertSame(3, OdooDocument::query()->where('kind', DocumentKind::CreditNote)->where('state', DocumentState::Posted)->count());
    }

    public function test_told_ten_times_with_lost_answers_it_is_one_note_and_one_payment(): void
    {
        $this->open(DocumentWrites::CREATE_CREDIT_NOTE, DocumentWrites::POST_CREDIT_NOTE, DocumentWrites::CREATE_REFUND, DocumentWrites::POST_REFUND, DocumentWrites::MATCH_REFUND);
        $this->aTwoPieceOrder();
        // The invoice is paid, so the note has nothing to settle there but the money that goes back.
        $this->odoo->put('account.move', ['amount_residual' => 0.0], $this->theOnly('account.move')['id']);
        $this->givenBack(id: 7, order: 100, line: 1000, amount: '55', quantity: 1);
        $this->odoo->nextWrites = array_fill(0, 5, 'lost_after');

        for ($time = 0; $time < 10; $time++) {
            $this->tell('order.cancelled');
        }

        $this->assertMoney('0', $this->theOnly('account.move', 'out_refund')['amount_residual']);
        $payment = $this->theOnly('account.payment');
        $this->assertSame(['outbound', 25, 50, 'in_process'], [$payment['payment_type'], $payment['journal_id'], $payment['partner_id'], $payment['state']]);
        $this->assertMoney('55', $payment['amount']);
        $this->assertSame(1, $this->odoo->countCalls('js_assign_outstanding_line'));
    }

    public function test_the_note_and_the_money_are_two_abilities_and_one_does_not_bring_the_other(): void
    {
        $this->aTwoPieceOrder();
        $this->givenBack(id: 7, order: 100, line: 1000, amount: '55', quantity: 1);
        $before = count($this->sent());

        $this->tell('order.cancelled');
        $this->assertCount($before, $this->sent());

        $this->open(DocumentWrites::CREATE_REFUND, DocumentWrites::POST_REFUND, DocumentWrites::MATCH_REFUND);
        $this->tell('order.cancelled');
        $this->assertSame(['payments.create_refund', 'payments.post_refund'], array_slice($this->sent(), $before));
    }

    public function test_a_note_a_person_made_in_odoo_for_the_same_amount_is_tied(): void
    {
        $this->open(DocumentWrites::CREATE_CREDIT_NOTE);
        $this->aTwoPieceOrder();
        $this->givenBack(id: 7, order: 100, line: 1000, amount: '55', quantity: 1);
        $made = $this->odoo->put('account.move', [
            'move_type' => 'out_refund', 'state' => 'posted', 'company_id' => 1, 'currency_id' => 1, 'amount_total' => 55.0, 'reversed_entry_id' => $this->theOnly('account.move')['id'],
        ]);

        $this->tell('order.cancelled');

        $this->assertSame($made, OdooDocument::query()->where('kind', DocumentKind::CreditNote)->sole()->odoo_id);
        $this->assertNotContains('returns.create_credit_note', $this->sent());
    }

    public function test_a_note_waits_until_its_invoice_is_posted_and_the_posting_calls_it(): void
    {
        OdooPolicy::query()->where('domain', OdooDomain::Invoicing->value)->update(['operations' => json_encode([DocumentWrites::CREATE_INVOICE])]);
        $this->open(DocumentWrites::CREATE_CREDIT_NOTE);
        $this->aTwoPieceOrder();
        $this->givenBack(id: 7, order: 100, line: 1000, amount: '55', quantity: 1);
        $this->tell('order.cancelled');
        $this->assertNoteWaits(DocumentWaits::INVOICE_NOT_POSTED);

        $this->open(DocumentWrites::POST_INVOICE);
        $this->tell();

        $this->assertSame(DocumentState::Draft, OdooDocument::query()->where('kind', DocumentKind::CreditNote)->sole()->state);
    }

    public function test_more_than_the_line_was_paid_and_an_order_edited_after_its_invoice_wait_for_a_person(): void
    {
        $this->open(DocumentWrites::CREATE_CREDIT_NOTE);
        $this->aTwoPieceOrder();
        $this->givenBack(id: 7, order: 100, line: 1000, amount: '111');
        $this->tell('order.cancelled');
        $this->assertNoteWaits(DocumentWaits::MORE_THAN_IS_LEFT);

        DB::table('refund_requests')->update(['amount' => '55']);
        DB::table('order_details')->update(['qty' => 1, 'tax' => 5]);
        DB::table('orders')->update(['order_amount' => 55, 'total_tax_amount' => 5]);
        $this->tell('order.cancelled');
        $this->assertNoteWaits(DocumentWaits::EDITED_AFTER_THE_INVOICE);
    }

    public function test_a_refund_the_gateway_has_not_carried_out_is_no_payment_yet(): void
    {
        $this->open(DocumentWrites::CREATE_REFUND, DocumentWrites::POST_REFUND, DocumentWrites::MATCH_REFUND);
        $this->aTwoPieceOrder(as: ['payment_method' => 'myfatoorah']);
        $this->paidThrough(payment: 'pay-1', covered: [100 => '110']);
        $this->givenBack(id: 7, order: 100, line: 1000, amount: '55', quantity: 1, by: 'digitally_paid');
        DB::table('myfatoorah_refunds')->insert(['refund_request_id' => 7, 'order_id' => 100, 'amount' => 55, 'status' => 'pending', 'payment_attempt_id' => 1]);

        $this->tell('order.cancelled');
        $this->assertSame([], $this->odoo->records['account.payment'] ?? []);
        $this->assertSame(DocumentWaits::REFUND_NOT_CARRIED_OUT, OdooDocument::query()->where('kind', DocumentKind::Refund)->sole()->reason);

        DB::table('myfatoorah_refunds')->update(['status' => 'executed']);
        $this->tell('order.cancelled');
        $this->assertSame(22, $this->theOnly('account.payment')['journal_id']);
    }

    private function aTwoPieceOrder(array $as = []): void
    {
        $this->sold(lines: [['price' => 50, 'qty' => 2, 'tax' => 10]], as: $as + ['order_amount' => 110, 'total_tax_amount' => 10]);
        $this->tell();
    }

    private function assertNoteWaits(string $reason): void
    {
        $this->assertSame([], array_filter($this->odoo->records['account.move'], static fn (array $move): bool => $move['move_type'] === 'out_refund'));
        $note = OdooDocument::query()->where('kind', DocumentKind::CreditNote)->sole();
        $this->assertSame([DocumentState::Waiting, $reason], [$note->state, $note->reason]);
    }
}
