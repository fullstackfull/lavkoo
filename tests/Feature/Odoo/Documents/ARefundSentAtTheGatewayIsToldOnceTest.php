<?php

namespace Tests\Feature\Odoo\Documents;

use App\Enums\Odoo\DocumentKind;
use App\Models\OdooDocument;
use App\Services\Odoo\Documents\DocumentWaits;
use App\Services\Odoo\Documents\DocumentWrites;
use App\Services\Odoo\Engine\TellingRun;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsOdooDocuments;
use Tests\TestCase;

/** Money a person sent back from the page of a gateway, with or without a refund of the shop it may belong to. */
class ARefundSentAtTheGatewayIsToldOnceTest extends TestCase
{
    use BuildsOdooDocuments;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildOdooDocuments();
        $this->taxedAt('10');
        $this->open(DocumentWrites::CREATE_INVOICE, DocumentWrites::POST_INVOICE, DocumentWrites::CREATE_CREDIT_NOTE, DocumentWrites::POST_CREDIT_NOTE, DocumentWrites::CREATE_REFUND, DocumentWrites::POST_REFUND, DocumentWrites::MATCH_REFUND);
        $this->anOrder();
        $this->paidThrough(payment: 'pay-1', covered: [100 => '110']);
        DB::table('myfatoorah_payment_attempts')->insert(['id' => 1, 'payment_request_id' => 'pay-1']);
    }

    public function test_it_is_money_that_left_and_no_note(): void
    {
        $this->sentBack(id: 3, amount: '20');

        foreach (range(1, 10) as $time) {
            $this->tell();
        }

        $payment = $this->theOnly('account.payment');
        $this->assertSame(['outbound', 22, '20.00', '2026-07-03'], [$payment['payment_type'], $payment['journal_id'], number_format($payment['amount'], 2), $payment['date']]);
        $this->assertSame([], $this->notes());
    }

    public function test_one_that_names_only_its_payment_is_found_by_the_hourly_look(): void
    {
        $this->sentBack(id: 3, amount: '20', as: ['order_id' => null, 'updated_at' => now()]);

        $this->artisan('odoo:note-money')->assertSuccessful();
        app(TellingRun::class)->run();

        $this->assertMoney('20', $this->theOnly('account.payment')['amount']);
    }

    public function test_one_that_was_not_carried_out_or_failed_is_no_payment(): void
    {
        $this->sentBack(id: 3, amount: '20', as: ['status' => 'pending', 'executed_at' => null]);
        $this->sentBack(id: 4, amount: '30', as: ['status' => 'failed']);

        $this->tell();

        $this->assertSame([], $this->odoo->records['account.payment'] ?? []);
        $this->assertSame([DocumentWaits::REFUND_NOT_CARRIED_OUT], OdooDocument::query()->where('kind', DocumentKind::Refund)->pluck('reason')->all());
    }

    public function test_a_refund_of_the_desk_that_the_gateway_refused_is_no_money_given_back_until_it_is_sent_again(): void
    {
        $this->givenBack(id: 7, order: 100, line: 1000, amount: '55', quantity: 1, by: 'digitally_paid');
        $this->sentBack(id: 3, amount: '55', as: ['refund_request_id' => 7, 'status' => 'rejected', 'executed_at' => null]);
        $this->tell();
        $this->assertSame([], $this->odoo->records['account.payment'] ?? []);
        $this->assertSame([DocumentWaits::REFUND_NOT_CARRIED_OUT], OdooDocument::query()->where('kind', DocumentKind::Refund)->pluck('reason')->all());

        $this->sentBack(id: 4, amount: '55', as: ['refund_request_id' => 7]);
        $this->tell();
        $this->assertMoney('55', $this->theOnly('account.payment')['amount']);
    }

    public function test_a_refund_of_the_desk_waits_for_the_provider_of_instalments_too(): void
    {
        $this->paidThrough(payment: 'pay-3', covered: [100 => '110'], way: 'tabby');
        DB::table('bnpl_payment_attempts')->insert(['id' => 5, 'provider' => 'tabby', 'payment_request_id' => 'pay-3']);
        $this->givenBack(id: 7, order: 100, line: 1000, amount: '55', quantity: 1, by: 'digitally_paid');
        DB::table('myfatoorah_payment_attempts')->delete();
        DB::table('order_payment_shares')->where('payment_id', 'pay-1')->delete();
        $asked = ['attempt_id' => 5, 'operation' => 'refund', 'idempotency_key' => 'refund_request_7-1', 'amount' => '55', 'currency' => 'SAR', 'updated_at' => '2026-07-04 09:00:00'];
        DB::table('bnpl_attempt_operations')->insert($asked + ['id' => 6, 'state' => 'requested', 'settled_at' => null]);
        $this->tell();
        $this->assertSame([], $this->odoo->records['account.payment'] ?? []);

        DB::table('bnpl_attempt_operations')->update(['state' => 'failed']);
        $this->tell();
        $this->assertSame([], $this->odoo->records['account.payment'] ?? []);

        DB::table('bnpl_attempt_operations')->update(['state' => 'succeeded', 'settled_at' => '2026-07-04 09:00:00']);
        $this->tell();
        $this->assertMoney('55', $this->theOnly('account.payment')['amount']);
    }

    public function test_the_money_of_a_refund_by_hand_of_the_same_amount_is_told_once(): void
    {
        $this->givenBack(id: 7, order: 100, line: 1000, amount: '55', quantity: 1, by: 'digitally_paid');
        $this->sentBack(id: 3, amount: '55');

        $this->tell();

        $this->assertMoney('55', $this->theOnly('account.payment')['amount']);
        $this->assertSame(['gateway_refund'], OdooDocument::query()->where('kind', DocumentKind::Refund)->pluck('ref_type')->all());
        $this->assertCount(1, $this->notes());
    }

    public function test_whichever_of_the_two_was_told_first_the_other_adds_nothing(): void
    {
        $this->sentBack(id: 3, amount: '55');
        $this->tell();
        $this->givenBack(id: 7, order: 100, line: 1000, amount: '55', quantity: 1, by: 'digitally_paid');
        $this->tell();
        $this->assertMoney('55', $this->theOnly('account.payment')['amount']);

        $this->anOrder(id: 101);
        $this->paidThrough(payment: 'pay-2', covered: [101 => '110']);
        $this->givenBack(id: 8, order: 101, line: 1010, amount: '55', quantity: 1, by: 'digitally_paid');
        $this->tell(101);
        $this->sentBack(id: 4, amount: '55', as: ['order_id' => 101]);
        $this->tell(101);
        $this->assertCount(2, $this->odoo->records['account.payment']);
        $this->assertSame([], OdooDocument::query()->whereNotNull('reason')->pluck('reason')->all());
    }

    public function test_one_that_may_or_may_not_be_a_known_refund_waits_for_a_person(): void
    {
        $this->givenBack(id: 7, order: 100, line: 1000, amount: '55', quantity: 1, by: 'digitally_paid');
        $this->sentBack(id: 3, amount: '20');

        $this->tell();

        $this->assertSame(DocumentWaits::REFUND_NOT_NAMED, OdooDocument::query()->where('ref_type', 'gateway_refund')->sole()->reason);
        $this->assertNotContains(20.0, array_column($this->odoo->records['account.payment'] ?? [], 'amount'));
    }

    public function test_beside_a_refund_in_cash_it_is_a_second_sum(): void
    {
        $this->givenBack(id: 7, order: 100, line: 1000, amount: '55', quantity: 1, by: 'cash');
        $this->sentBack(id: 3, amount: '55');

        $this->tell();

        $this->assertSame([22, 25], collect($this->odoo->records['account.payment'])->pluck('journal_id')->sort()->values()->all());
    }

    public function test_one_of_a_payment_for_two_orders_waits_once(): void
    {
        $this->anOrder(id: 101);
        $this->paidThrough(payment: 'pay-2', covered: [100 => '10', 101 => '110']);
        DB::table('myfatoorah_payment_attempts')->insert(['id' => 2, 'payment_request_id' => 'pay-2']);
        $this->sentBack(id: 3, amount: '20', as: ['order_id' => null, 'payment_attempt_id' => 2]);

        $this->tell();
        $this->tell(101);

        $waiting = OdooDocument::query()->where('ref_type', 'gateway_refund')->sole();
        $this->assertSame([100, DocumentWaits::REFUND_NOT_NAMED], [$waiting->order_id, $waiting->reason]);
    }

    public function test_a_provider_of_instalments_tells_its_refund_the_same_way(): void
    {
        $this->paidThrough(payment: 'pay-3', covered: [100 => '110'], way: 'tabby');
        DB::table('bnpl_payment_attempts')->insert(['id' => 5, 'provider' => 'tabby', 'payment_request_id' => 'pay-3']);
        DB::table('bnpl_attempt_operations')->insert([
            'id' => 6, 'attempt_id' => 5, 'operation' => 'refund', 'idempotency_key' => 'admin:5:12', 'amount' => '12', 'currency' => 'SAR', 'state' => 'succeeded', 'settled_at' => '2026-07-04 09:00:00', 'updated_at' => '2026-07-04 09:00:00',
        ]);

        $this->tell();

        $payment = $this->theOnly('account.payment');
        $this->assertSame([23, '2026-07-04'], [$payment['journal_id'], $payment['date']]);
        $this->assertMoney('12', $payment['amount']);
    }

    private function anOrder(int $id = 100): void
    {
        $this->sold(lines: [['price' => 50, 'qty' => 2, 'tax' => 10]], as: ['order_amount' => 110, 'total_tax_amount' => 10, 'payment_method' => 'myfatoorah'], id: $id);
    }

    /** @param array<string, mixed> $as */
    private function sentBack(int $id, string $amount, array $as = []): void
    {
        DB::table('myfatoorah_refunds')->insert($as + [
            'id' => $id, 'payment_attempt_id' => 1, 'refund_request_id' => null, 'order_id' => 100, 'amount' => $amount, 'currency' => 'SAR', 'status' => 'executed', 'executed_at' => '2026-07-03 09:00:00', 'updated_at' => '2026-07-03 09:00:00',
        ]);
    }

    /** @return list<array<string, mixed>> */
    private function notes(): array
    {
        return array_values(array_filter($this->odoo->records['account.move'], static fn (array $move): bool => $move['move_type'] === 'out_refund'));
    }
}
