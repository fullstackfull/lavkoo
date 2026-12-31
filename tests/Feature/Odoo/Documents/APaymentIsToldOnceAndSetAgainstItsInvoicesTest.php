<?php

namespace Tests\Feature\Odoo\Documents;

use App\Enums\Odoo\DocumentKind;
use App\Enums\Odoo\DocumentState;
use App\Enums\Odoo\OdooDomain;
use App\Models\OdooDocument;
use App\Services\Odoo\Documents\Corrections\TellsCreditNotes;
use App\Services\Odoo\Documents\DocumentSwitches;
use App\Services\Odoo\Documents\DocumentWaits;
use App\Services\Odoo\Documents\Invoicing\TellsInvoices;
use App\Services\Odoo\Documents\Payments\TellsPayments;
use App\Services\Odoo\Documents\Payments\TellsRefunds;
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
        $this->open(DocumentSwitches::DRAFT_INVOICE, DocumentSwitches::POST_INVOICE);
    }

    public function test_while_it_is_off_no_payment_is_read_sent_or_written_down(): void
    {
        $this->order(100);

        $this->pay(100);

        $this->assertSame([], $this->odoo->records['account.payment'] ?? []);
        $this->assertSame(0, OdooDocument::query()->where('kind', DocumentKind::Payment)->count());
    }

    public function test_one_payment_for_two_orders_is_one_payment_that_settles_both_invoices(): void
    {
        $this->open(DocumentSwitches::REGISTER_PAYMENT);
        $this->order(100, as: ['payment_method' => 'myfatoorah']);
        $this->order(101, as: ['payment_method' => 'myfatoorah']);
        $this->paidThrough(payment: 'pay-1', covered: [100 => '110', 101 => '110']);

        foreach ([100, 101, 100, 101] as $order) {
            $this->pay($order);
        }

        $payment = $this->theOnly('account.payment');
        $this->assertMoney('220', $payment['amount']);
        $this->assertSame([22, 50, 'inbound', 'shop-a-1-payment-pay-1'], [$payment['journal_id'], $payment['partner_id'], $payment['payment_type'], $payment['memo']]);
        $this->assertSame(['0.000000', '0.000000'], array_column($this->odoo->records['account.move'], 'amount_residual'));
        $this->assertSame(['invoicing.create_invoice', 'invoicing.post_invoice', 'invoicing.create_invoice', 'invoicing.post_invoice', 'payments.create_payment', 'payments.post_payment', 'payments.match_payment', 'payments.match_payment'], $this->odoo->namesSent());
    }

    public function test_an_order_paid_from_the_wallet_and_at_the_door_has_two_payments_that_come_to_its_total(): void
    {
        $this->open(DocumentSwitches::REGISTER_PAYMENT);
        $this->order(100);
        $this->paidThrough(payment: '9', covered: [100 => '40'], by: 'wallet');

        $this->pay(100);

        $this->assertEquals([24 => '40.000000', 21 => '70.000000'], array_map(static fn (string $amount): string => bcadd($amount, '0', 6), array_column($this->odoo->records['account.payment'], 'amount', 'journal_id')));
        $this->assertMoney('0', $this->theOnly('account.move')['amount_residual']);
        $this->assertMoney('0', OdooDocument::query()->where('kind', DocumentKind::Invoice)->sole()->amount_open);
    }

    public function test_told_ten_times_and_cut_after_each_step_it_is_one_payment(): void
    {
        $this->open(DocumentSwitches::REGISTER_PAYMENT);
        $this->order(100);

        foreach (['payments.create_payment', 'payments.post_payment', 'payments.match_payment', null, null, null, null, null, null, null] as $cut) {
            $this->odoo->cutAfter = $cut;
            $this->pay(100);
        }

        $this->assertMoney('110', $this->theOnly('account.payment')['amount']);
        $this->assertSame(['payments.create_payment', 'payments.post_payment', 'payments.match_payment'], array_slice($this->odoo->namesSent(), 2));
    }

    public function test_a_promise_to_pay_later_is_no_money_until_it_is_captured_and_then_what_was_captured(): void
    {
        $this->open(DocumentSwitches::REGISTER_PAYMENT);
        $this->order(100, as: ['payment_method' => 'tabby']);
        $this->paidThrough(payment: 'pay-1', covered: [100 => '110'], way: 'tabby');
        DB::table('bnpl_payment_attempts')->insert(['payment_request_id' => 'pay-1', 'authorised_at' => now(), 'authorised_amount' => 110, 'captured_amount' => 0]);

        $this->pay(100);
        $this->assertPaymentWaits(DocumentWaits::AUTHORISED_NOT_CAPTURED);

        DB::table('bnpl_payment_attempts')->update(['captured_amount' => 110]);
        $this->pay(100);
        $this->assertMoney('110', $this->theOnly('account.payment')['amount']);
    }

    public function test_what_nobody_can_say_for_certain_waits(): void
    {
        $this->open(DocumentSwitches::REGISTER_PAYMENT);
        $this->order(100, as: ['payment_method' => 'myfatoorah']);
        $this->pay(100);
        $this->assertPaymentWaits(DocumentWaits::PAYMENT_NOT_RECORDED);

        OdooDocument::query()->where('kind', DocumentKind::Payment)->delete();
        $this->paidThrough(payment: 'pay-1', covered: [100 => '110'], currency: 'KWD');
        $this->pay(100);
        $this->assertPaymentWaits(DocumentWaits::PAID_IN_ANOTHER_CURRENCY);
    }

    public function test_what_a_customer_says_they_sent_waits_for_the_bank(): void
    {
        $this->open(DocumentSwitches::REGISTER_PAYMENT);
        $this->order(100, as: ['payment_method' => 'offline_payment']);

        $this->pay(100);

        $this->assertPaymentWaits(DocumentWaits::THE_BANK_PROVES_IT);
    }

    public function test_an_order_made_cheaper_after_it_was_paid_is_an_invoice_of_the_rest_and_a_refund_without_a_note(): void
    {
        // Paid 110. An edit took 55 off, which went into the wallet: the invoice is 55, the payment 110, the refund 55.
        $this->open(DocumentSwitches::REGISTER_PAYMENT, DocumentSwitches::REGISTER_REFUND, DocumentSwitches::DRAFT_CREDIT_NOTE);
        $this->paidThrough(payment: 'pay-1', covered: [100 => '110']);
        DB::table('order_edit_histories')->insert([
            'id' => 3, 'order_id' => 100, 'order_return_amount' => 55, 'order_return_payment_status' => 'returned', 'order_return_payment_method' => 'wallet', 'updated_at' => '2026-07-01 09:00:00',
        ]);
        $this->sold(lines: [['price' => 50, 'tax' => 5]], as: ['order_amount' => 110, 'edit_return_amount' => 55, 'total_tax_amount' => 5, 'payment_method' => 'myfatoorah']);
        $this->odoo->hand(app(TellsInvoices::class), $this->scope(), $this->happened('order.paid', 100));

        $this->pay(100);
        $this->odoo->hand(app(TellsRefunds::class), $this->scope(), $this->happened('order.cancelled', 100, domain: OdooDomain::Payments));
        $this->odoo->hand(app(TellsCreditNotes::class), $this->scope(), $this->happened('order.cancelled', 100, domain: OdooDomain::Returns));

        $this->assertMoney('55', $this->theOnly('account.move')['amount_total']);
        $this->assertMoney('0', $this->theOnly('account.move')['amount_residual']);
        $this->assertEquals(['inbound' => 110, 'outbound' => 55], array_map('floatval', array_column($this->odoo->records['account.payment'], 'amount', 'payment_type')));
        $this->assertNotContains('returns.create_credit_note', $this->odoo->namesSent());
    }

    public function test_a_payment_that_is_not_the_whole_of_an_open_invoice_there_is_not_set_against_it(): void
    {
        $this->open(DocumentSwitches::REGISTER_PAYMENT);
        $this->order(100);
        // Somebody in Odoo set thirty against the invoice already.
        $this->odoo->records['account.move'][$this->theOnly('account.move')['id']]['amount_residual'] = '80';

        $this->pay(100);

        $this->assertNotContains('payments.match_payment', $this->odoo->namesSent());
        $payment = OdooDocument::query()->where('kind', DocumentKind::Payment)->sole();
        $this->assertSame([DocumentState::Posted, DocumentWaits::SHARE_IS_ANOTHER], [$payment->state, $payment->reason]);
    }

    public function test_release_seventeen_carries_the_reference_in_its_own_field(): void
    {
        $this->open(DocumentSwitches::REGISTER_PAYMENT);
        $this->odoo->isSeventeen = true;
        $this->order(100);

        $this->pay(100);

        $payment = $this->theOnly('account.payment');
        $this->assertSame('shop-a-1-payment-order.100', $payment['ref']);
        $this->assertArrayNotHasKey('memo', $payment);
        $this->assertMoney('0', $this->theOnly('account.move')['amount_residual']);
    }

    private function order(int $id, array $as = []): void
    {
        $this->sold(lines: [['price' => 100, 'tax' => 10]], as: $as + ['order_amount' => 110, 'total_tax_amount' => 10], id: $id);
        $this->odoo->hand(app(TellsInvoices::class), $this->scope(), $this->happened('order.paid', $id));
    }

    private function pay(int $order): void
    {
        $this->odoo->hand(app(TellsPayments::class), $this->scope(), $this->happened('order.paid', $order, domain: OdooDomain::Payments));
    }

    private function assertPaymentWaits(string $reason): void
    {
        $this->assertSame([], $this->odoo->records['account.payment'] ?? []);
        $payment = OdooDocument::query()->where('kind', DocumentKind::Payment)->sole();
        $this->assertSame([DocumentState::Waiting, $reason], [$payment->state, $payment->reason]);
    }
}
