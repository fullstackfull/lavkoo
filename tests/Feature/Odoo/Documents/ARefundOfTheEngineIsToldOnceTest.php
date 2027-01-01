<?php

namespace Tests\Feature\Odoo\Documents;

use App\Enums\Odoo\DocumentKind;
use App\Models\OdooDocument;
use App\Models\PaymentAttemptRefund;
use App\Models\PaymentSettlementItem;
use App\Services\Odoo\Documents\DocumentWaits;
use App\Services\Odoo\Documents\DocumentWrites;
use App\Services\Odoo\Engine\TellingRun;
use App\Services\Payments\Settlements\Enums\Fact;
use App\Services\Payments\Settlements\Enums\ItemKind;
use App\Services\Payments\Settlements\OdooOfAPayment;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsOdooDocuments;
use Tests\TestCase;

/** Money the engine of payments gave back: of the desk, of a cancellation, or asked for on the page of a payment. */
class ARefundOfTheEngineIsToldOnceTest extends TestCase
{
    use BuildsOdooDocuments;

    private const REFUND = '9b7f1f5e-0000-4000-8000-000000000001';

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildOdooDocuments();
        $this->taxedAt('10');
        $this->open(DocumentWrites::CREATE_INVOICE, DocumentWrites::POST_INVOICE, DocumentWrites::CREATE_CREDIT_NOTE, DocumentWrites::POST_CREDIT_NOTE, DocumentWrites::CREATE_REFUND, DocumentWrites::POST_REFUND, DocumentWrites::MATCH_REFUND);
        $this->sold(lines: [['price' => 50, 'qty' => 2, 'tax' => 10]], as: ['order_amount' => 110, 'total_tax_amount' => 10, 'payment_method' => 'myfatoorah']);
        $this->paidThrough(payment: 'pay-1', covered: [100 => '110']);
        $this->takenByTheEngine(payment: 'pay-1', attempt: 'attempt-1');
    }

    public function test_one_asked_for_on_the_page_of_a_payment_is_money_that_left_once(): void
    {
        $this->givenBackByTheEngine(id: self::REFUND, attempt: 'attempt-1', amount: '20', askedAs: 'by-a-person-1');

        foreach (range(1, 3) as $time) {
            $this->tell();
        }

        $payment = $this->theOnly('account.payment');
        $this->assertSame(['outbound', 22, '20.00', '2026-07-03'], [$payment['payment_type'], $payment['journal_id'], number_format($payment['amount'], 2), $payment['date']]);
        $this->assertSame([Fact::Yes, "account.payment {$payment['id']}"], $this->whatTheSettlementSays());
    }

    public function test_it_is_noted_the_moment_it_is_known(): void
    {
        $this->givenBackByTheEngine(id: self::REFUND, attempt: 'attempt-1', amount: '20', askedAs: 'by-a-person-1', state: 'waiting');
        app(TellingRun::class)->run();
        $this->assertSame([], $this->odoo->records['account.payment'] ?? []);

        PaymentAttemptRefund::query()->sole()->update(['state' => 'given_back']);
        app(TellingRun::class)->run();

        $this->assertMoney('20', $this->theOnly('account.payment')['amount']);
    }

    public function test_one_written_past_the_models_is_found_by_the_hourly_look(): void
    {
        PaymentAttemptRefund::withoutEvents(fn () => $this->givenBackByTheEngine(id: self::REFUND, attempt: 'attempt-1', amount: '20', askedAs: 'by-a-person-1'));

        $this->artisan('odoo:note-money')->assertSuccessful();
        app(TellingRun::class)->run();

        $this->assertMoney('20', $this->theOnly('account.payment')['amount']);
    }

    /** @return array<string, array{string, list<string>}> */
    public static function notGivenBack(): array
    {
        return [
            'refused' => ['refused', []],
            'for a person to see to' => ['claimed', []],
            'taken and not finished' => ['waiting', [DocumentWaits::REFUND_NOT_CARRIED_OUT]],
            'nobody knows' => ['unknown', [DocumentWaits::REFUND_NOT_CARRIED_OUT]],
        ];
    }

    /** @param list<string> $waits */
    #[DataProvider('notGivenBack')]
    public function test_one_that_was_refused_or_not_answered_is_no_money_that_left(string $state, array $waits): void
    {
        $this->givenBackByTheEngine(id: self::REFUND, attempt: 'attempt-1', amount: '20', askedAs: 'by-a-person-1', state: $state);

        $this->tell();

        $this->assertSame([], $this->odoo->records['account.payment'] ?? []);
        $this->assertSame($waits, OdooDocument::query()->where('kind', DocumentKind::Refund)->pluck('reason')->all());
    }

    public function test_one_of_the_desk_is_the_refund_of_the_desk_everywhere(): void
    {
        $this->givenBackByTheEngine(id: self::REFUND, attempt: 'attempt-1', amount: '55', askedAs: 'refund-7-1', as: ['refund_request_id' => 7, 'order_id' => 100]);
        $this->givenBack(id: 7, order: 100, line: 1000, amount: '55', quantity: 1, by: 'digitally_paid');

        $this->tell();

        $payment = $this->theOnly('account.payment');
        $this->assertMoney('55', $payment['amount']);
        $this->assertSame([['refund', '7']], OdooDocument::query()->where('kind', DocumentKind::Refund)->get()->map(static fn (OdooDocument $told): array => [$told->ref_type, $told->ref_id])->all());
        $this->assertSame([Fact::Yes, "account.payment {$payment['id']}"], $this->whatTheSettlementSays());
    }

    public function test_one_of_the_desk_the_gateway_refused_or_never_answered_waits_whatever_the_desk_wrote(): void
    {
        $this->givenBack(id: 7, order: 100, line: 1000, amount: '55', quantity: 1, by: 'digitally_paid');
        $this->givenBackByTheEngine(id: self::REFUND, attempt: 'attempt-1', amount: '55', askedAs: 'refund-7-1', state: 'refused', as: ['refund_request_id' => 7, 'order_id' => 100]);
        $this->tell();
        $this->assertSame([], $this->odoo->records['account.payment'] ?? []);

        $this->givenBackByTheEngine(id: str_replace('1', '2', self::REFUND), attempt: 'attempt-1', amount: '55', askedAs: 'refund-7-2', state: 'unknown', as: ['refund_request_id' => 7, 'order_id' => 100]);
        $this->tell();
        $this->assertSame([], $this->odoo->records['account.payment'] ?? []);
        $this->assertSame([Fact::NotYet, null], $this->whatTheSettlementSays());
    }

    public function test_one_a_person_finished_by_hand_did_not_go_through_the_gateway(): void
    {
        $this->givenBackByTheEngine(id: self::REFUND, attempt: 'attempt-1', amount: '55', askedAs: 'refund-7-1', state: 'by_hand', as: ['refund_request_id' => 7, 'order_id' => 100]);
        $this->givenBack(id: 7, order: 100, line: 1000, amount: '55', quantity: 1, by: 'digitally_paid');

        $this->tell();

        $this->assertSame([], $this->odoo->records['account.payment'] ?? []);
        $this->assertSame([DocumentWaits::WAY_NOT_KNOWN], OdooDocument::query()->where('kind', DocumentKind::Refund)->pluck('reason')->all());
    }

    public function test_beside_one_of_the_desk_another_of_the_page_is_a_second_sum(): void
    {
        $this->givenBackByTheEngine(id: self::REFUND, attempt: 'attempt-1', amount: '55', askedAs: 'refund-7-1', as: ['refund_request_id' => 7, 'order_id' => 100]);
        $this->givenBackByTheEngine(id: str_replace('1', '2', self::REFUND), attempt: 'attempt-1', amount: '55', askedAs: 'by-a-person-1');
        $this->givenBack(id: 7, order: 100, line: 1000, amount: '55', quantity: 1, by: 'digitally_paid');

        $this->tell();

        $this->assertSame([55.0, 55.0], array_map(floatval(...), array_column($this->odoo->records['account.payment'], 'amount')));
    }

    public function test_one_of_a_cancellation_is_told_as_the_cancellation_and_not_beside_it(): void
    {
        (require database_path('migrations/2027_05_05_100000_tell_a_return_by_its_pieces.php'))->up();
        DB::table('orders')->where('id', 100)->update(['order_status' => 'canceled']);
        $this->givenBackByTheEngine(id: self::REFUND, attempt: 'attempt-1', amount: '110', askedAs: 'cancellation-100-1', as: ['order_id' => 100]);
        DB::table('cancellation_returns')->insert(['order_id' => 100, 'way' => 'the_way_it_was_paid', 'amount' => '110', 'created_at' => '2026-07-03 09:00:00']);

        $this->tell();

        $this->assertSame(['cancellation'], OdooDocument::query()->where('kind', DocumentKind::Refund)->pluck('ref_type')->all());
        $this->assertCount(1, $this->odoo->records['account.payment'] ?? []);
    }

    /** @return array{0: Fact, 1: ?string} */
    private function whatTheSettlementSays(): array
    {
        return app(OdooOfAPayment::class)->of(new PaymentSettlementItem([
            'kind' => ItemKind::GivenBack, 'event_key' => ItemKind::GivenBack->value . ':' . self::REFUND, 'payment_key' => 'pay-1', 'company_id' => 1, 'market' => 'SA',
        ]));
    }
}
