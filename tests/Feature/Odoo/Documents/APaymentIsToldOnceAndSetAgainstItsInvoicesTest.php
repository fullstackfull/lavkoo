<?php

namespace Tests\Feature\Odoo\Documents;

use App\Enums\Odoo\DocumentKind;
use App\Enums\Odoo\DocumentState;
use App\Models\Odoo\OdooScopeRow;
use App\Models\OdooDocument;
use App\Services\Odoo\Documents\DocumentWaits;
use App\Services\Odoo\Documents\DocumentWrites;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsOdooDocuments;
use Tests\TestCase;

class APaymentIsToldOnceAndSetAgainstItsInvoicesTest extends TestCase
{
    use BuildsOdooDocuments;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildOdooDocuments();
        $this->taxedAt('10');
        $this->open(DocumentWrites::CREATE_INVOICE, DocumentWrites::POST_INVOICE);
    }

    public function test_while_it_is_off_no_payment_is_read_sent_or_written_down(): void
    {
        $this->order(100);

        $this->tell();

        $this->assertSame([], $this->odoo->records['account.payment'] ?? []);
        $this->assertSame(0, OdooDocument::query()->where('kind', DocumentKind::Payment)->count());
    }

    public function test_one_payment_for_two_orders_is_one_payment_that_settles_both_invoices(): void
    {
        $this->open(DocumentWrites::CREATE_PAYMENT, DocumentWrites::POST_PAYMENT, DocumentWrites::MATCH_PAYMENT);
        $this->paidThrough(payment: 'pay-1', covered: [100 => '110', 101 => '110']);
        $this->order(100, as: ['payment_method' => 'myfatoorah']);
        $this->order(101, as: ['payment_method' => 'myfatoorah']);

        foreach ([100, 101, 100, 101] as $order) {
            $this->tell(order: $order);
        }

        $payment = $this->theOnly('account.payment');
        $this->assertMoney('220', $payment['amount']);
        $this->assertSame([22, 50, 'inbound'], [$payment['journal_id'], $payment['partner_id'], $payment['payment_type']]);
        $this->assertStringEndsWith('-PAYMENT-pay-1', $payment['memo']);
        $this->assertSame([0.0, 0.0], array_column(array_filter($this->odoo->records['account.move'], static fn (array $move): bool => $move['move_type'] === 'out_invoice'), 'amount_residual'));
        $this->assertSame(2, $this->odoo->countCalls('js_assign_outstanding_line'));
        $this->assertSame(1, count(array_keys($this->odoo->writes(), 'account.payment.create', true)));
    }

    public function test_an_order_paid_from_the_wallet_and_at_the_door_has_two_payments_that_come_to_its_total(): void
    {
        $this->open(DocumentWrites::CREATE_PAYMENT, DocumentWrites::POST_PAYMENT, DocumentWrites::MATCH_PAYMENT);
        $this->paidThrough(payment: '9', covered: [100 => '40'], by: 'wallet');
        $this->order(100);

        $this->assertEquals([24 => 40, 21 => 70], array_column($this->odoo->records['account.payment'], 'amount', 'journal_id'));
        $this->assertMoney('0', $this->theOnly('account.move')['amount_residual']);
        $this->assertMoney('0', OdooDocument::query()->where('kind', DocumentKind::Invoice)->sole()->amount_open);
    }

    public function test_told_ten_times_with_lost_answers_it_is_one_payment(): void
    {
        $this->open(DocumentWrites::CREATE_PAYMENT, DocumentWrites::POST_PAYMENT, DocumentWrites::MATCH_PAYMENT);
        $this->sold(lines: [['price' => 100, 'tax' => 10]], as: ['order_amount' => 110, 'total_tax_amount' => 10]);
        $this->odoo->nextWrites = array_fill(0, 5, 'lost_after');

        for ($time = 0; $time < 10; $time++) {
            $this->tell();
        }

        $this->assertMoney('110', $this->theOnly('account.payment')['amount']);
        $this->assertMoney('0', $this->theOnly('account.move')['amount_residual']);
        $this->assertCount(5, $this->odoo->writes());
    }

    public function test_a_promise_to_pay_later_is_no_money_until_it_is_captured_and_then_what_was_captured(): void
    {
        $this->open(DocumentWrites::CREATE_PAYMENT, DocumentWrites::POST_PAYMENT, DocumentWrites::MATCH_PAYMENT);
        $this->paidThrough(payment: 'pay-1', covered: [100 => '110'], way: 'tabby');
        DB::table('bnpl_payment_attempts')->insert(['payment_request_id' => 'pay-1', 'authorised_at' => now(), 'authorised_amount' => 110, 'captured_amount' => 0]);
        $this->order(100, as: ['payment_method' => 'tabby']);
        $this->assertPaymentWaits(DocumentWaits::AUTHORISED_NOT_CAPTURED);

        DB::table('bnpl_payment_attempts')->update(['captured_amount' => 110]);
        $this->tell();
        $this->assertMoney('110', $this->theOnly('account.payment')['amount']);
    }

    public function test_what_nobody_can_say_for_certain_waits(): void
    {
        $this->open(DocumentWrites::CREATE_PAYMENT, DocumentWrites::POST_PAYMENT, DocumentWrites::MATCH_PAYMENT);
        $this->order(100, as: ['payment_method' => 'myfatoorah']);
        $this->tell();
        $this->assertPaymentWaits(DocumentWaits::PAYMENT_NOT_RECORDED);

        OdooDocument::query()->where('kind', DocumentKind::Payment)->delete();
        $this->paidThrough(payment: 'pay-1', covered: [100 => '110'], currency: 'KWD');
        $this->tell();
        $this->assertPaymentWaits(DocumentWaits::PAID_IN_ANOTHER_CURRENCY);
    }

    public function test_what_a_customer_says_they_sent_waits_for_the_bank(): void
    {
        $this->open(DocumentWrites::CREATE_PAYMENT, DocumentWrites::POST_PAYMENT, DocumentWrites::MATCH_PAYMENT);
        $this->order(100, as: ['payment_method' => 'offline_payment']);

        $this->tell();

        $this->assertPaymentWaits(DocumentWaits::THE_BANK_PROVES_IT);
    }

    public function test_an_order_made_cheaper_after_it_was_paid_is_an_invoice_of_the_rest_and_a_refund_without_a_note(): void
    {
        // Paid 110. An edit took 55 off, which went into the wallet: the invoice is 55, the payment 110, the refund 55.
        $this->open(DocumentWrites::CREATE_PAYMENT, DocumentWrites::POST_PAYMENT, DocumentWrites::MATCH_PAYMENT, DocumentWrites::CREATE_REFUND, DocumentWrites::POST_REFUND, DocumentWrites::MATCH_REFUND, DocumentWrites::CREATE_CREDIT_NOTE);
        $this->paidThrough(payment: 'pay-1', covered: [100 => '110']);
        DB::table('order_edit_histories')->insert([
            'id' => 3, 'order_id' => 100, 'order_return_amount' => 55, 'order_return_payment_status' => 'returned', 'order_return_payment_method' => 'wallet', 'updated_at' => '2026-07-01 09:00:00',
        ]);
        $this->sold(lines: [['price' => 50, 'tax' => 5]], as: ['order_amount' => 110, 'edit_return_amount' => 55, 'total_tax_amount' => 5, 'payment_method' => 'myfatoorah']);
        $this->tell();
        $this->tell();

        $this->assertMoney('55', $this->theOnly('account.move')['amount_total']);
        $this->assertMoney('0', $this->theOnly('account.move')['amount_residual']);
        $this->assertEquals(['inbound' => 110, 'outbound' => 55], array_map('floatval', array_column($this->odoo->records['account.payment'], 'amount', 'payment_type')));
        $this->assertNotContains('returns.create_credit_note', $this->sent());
    }

    public function test_a_payment_that_is_not_the_whole_of_an_open_invoice_there_is_not_set_against_it(): void
    {
        $this->order(100);
        // Somebody in Odoo set thirty against the invoice already.
        $this->odoo->put('account.move', ['amount_residual' => 80.0], $this->theOnly('account.move')['id']);
        $this->open(DocumentWrites::CREATE_PAYMENT, DocumentWrites::POST_PAYMENT, DocumentWrites::MATCH_PAYMENT);

        $this->tell();

        $this->assertNotContains('payments.match_payment', $this->sent());
        $payment = OdooDocument::query()->where('kind', DocumentKind::Payment)->sole();
        $this->assertSame([DocumentState::Posted, DocumentWaits::SHARE_IS_ANOTHER], [$payment->state, $payment->reason]);
    }

    public function test_release_seventeen_carries_the_reference_in_its_own_field(): void
    {
        OdooScopeRow::query()->update(['is_open' => false]);
        $this->connectTo(isSeventeen: true);
        $this->taxedAt('10');
        $this->open(DocumentWrites::CREATE_INVOICE, DocumentWrites::POST_INVOICE, DocumentWrites::CREATE_PAYMENT, DocumentWrites::POST_PAYMENT, DocumentWrites::MATCH_PAYMENT);
        $this->order(100);

        $payment = $this->theOnly('account.payment');
        $this->assertStringEndsWith('-PAYMENT-order.100', $payment['ref']);
        $this->assertArrayNotHasKey('memo', $payment);
        $this->assertMoney('0', $this->theOnly('account.move')['amount_residual']);
    }

    private function order(int $id, array $as = []): void
    {
        $this->sold(lines: [['price' => 100, 'tax' => 10]], as: $as + ['order_amount' => 110, 'total_tax_amount' => 10], id: $id);
        $this->tell(order: $id);
    }

    private function assertPaymentWaits(string $reason): void
    {
        $this->assertSame([], $this->odoo->records['account.payment'] ?? []);
        $payment = OdooDocument::query()->where('kind', DocumentKind::Payment)->sole();
        $this->assertSame([DocumentState::Waiting, $reason], [$payment->state, $payment->reason]);
    }
}
