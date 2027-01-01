<?php

namespace Tests\Feature\Payments\Bnpl;

use App\Enums\Bnpl\AttemptStatus;
use App\Models\AuditLog;
use App\Models\BnplAttemptOperation;
use App\Models\BnplPaymentAttempt;
use App\Models\MoneyNotHandedOver;
use App\Models\Order;
use App\Services\Payments\Bnpl\BnplMode;
use App\Services\Payments\Bnpl\BnplProviderOutcome;
use App\Services\Refund\MaySendBack;
use App\Services\Refund\NotHandedOver;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsAdminEmployees;
use Tests\Support\BuildsAnOrderPaidLater;

/**
 * An operator takes a part of what a provider promised, sends a part of it back and gives the promise of a cancelled order up, at the order and over
 * the routes the order page posts to (D2-09, third criterion).
 *
 * Permitted as the refund desk is, on record with who asked, and once for each form: what a second click finds is its own first one.
 */
class AnOperatorMovesTheMoneyOfAnOrderPaidLaterTest extends ApiAddressTestCase
{
    use BuildsAdminEmployees;
    use BuildsAnOrderPaidLater;

    private const DONE = 'success: The provider confirmed it.';

    private const ORDER = 101;

    private BnplPaymentAttempt $promise;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildTheDeskOfOrdersPaidLater();
        $this->promise = $this->aPromiseWithAPaidPayment();
        $this->anOrderPaidBy($this->promise, id: self::ORDER);
    }

    /** @param array<string, mixed> $form */
    private function ask(string $operation, array $form = [], int $order = self::ORDER): TestResponse
    {
        return $this->from("/admin/orders/details/{$order}")
            ->post("/admin/orders/pay-later/{$order}/{$operation}", $form + ['request_key' => (string) Str::uuid()]);
    }

    /** @return array{string, string, string} */
    private function whereThePromiseStands(): array
    {
        return array_values($this->promise->refresh()->only(['status', 'captured_amount', 'refunded_amount']));
    }

    public function test_a_part_is_taken_and_a_part_of_that_goes_back_through_the_provider(): void
    {
        $this->ask('capture', ['amount' => '40.250'])->assertRedirect('/admin/orders/details/' . self::ORDER);

        $this->assertSame(self::DONE, $this->whatTheOperatorIsTold());
        $this->assertSame(['partly_captured', '40.250', '0.000'], $this->whereThePromiseStands());

        $this->ask('refund', ['amount' => '15.250', 'reason' => 'one of the two came broken'])->assertRedirect('/admin/orders/details/' . self::ORDER);

        $this->assertSame(self::DONE, $this->whatTheOperatorIsTold());
        $this->assertSame(['partly_captured', '40.250', '15.250'], $this->whereThePromiseStands());
        $this->assertSame(
            [['capture', '40.250'], ['refund', '15.250']],
            array_map(static fn (array $call): array => [$call['operation'], $call['amount']], $this->provider->calls),
        );
        $this->assertSame('one of the two came broken', BnplAttemptOperation::query()->where('operation', 'refund')->value('reason'));
        $this->assertSame('one of the two came broken', $this->provider->reason, 'and the provider is told why');
        $this->assertSame(0, DB::table('wallet_transactions')->count(), 'nothing of it went to a wallet');
        $this->assertSame('pending', Order::withoutGlobalScopes()->find(self::ORDER)->order_status, 'and the order is where it was');
    }

    public function test_a_form_that_is_sent_twice_takes_the_money_once(): void
    {
        $form = ['amount' => '40.000', 'request_key' => (string) Str::uuid()];

        $this->ask('capture', $form);
        $this->ask('capture', $form);

        $this->assertSame('warning: This was asked for before. Nothing was sent again.', $this->whatTheOperatorIsTold());
        $this->assertSame(1, $this->provider->timesAsked('capture'));
        $this->assertSame(['partly_captured', '40.000', '0.000'], $this->whereThePromiseStands());
    }

    /** Two parcels of one price are two captures. What tells them from a second click is the page they were asked from. */
    public function test_the_same_amount_from_a_page_that_was_drawn_again_is_another_capture(): void
    {
        $this->ask('capture', ['amount' => '40.000']);
        $this->ask('capture', ['amount' => '40.000']);

        $this->assertSame(self::DONE, $this->whatTheOperatorIsTold());
        $this->assertSame(['partly_captured', '80.000', '0.000'], $this->whereThePromiseStands());
    }

    /** @return array<string, array{string, array<string, string>, string}> what is asked, and what the operator is told */
    public static function whatCannotBeMoved(): array
    {
        return [
            'more than was promised' => ['capture', ['amount' => '100.001'], 'error: This is more than is left.'],
            'finer than the currency' => ['capture', ['amount' => '10.0005'], 'error: Please enter a valid amount'],
            'a word' => ['capture', ['amount' => 'all of it'], 'error: Please enter a valid amount'],
            'nothing' => ['capture', ['amount' => '0'], 'error: Please enter a valid amount'],
            'money that was never taken' => ['refund', ['amount' => '1.000'], 'error: Nothing has been taken of this promise yet, so there is nothing to send back.'],
            'a promise that pays for an order that stands' => ['cancel', [], 'error: This is not possible for this payment now.'],
        ];
    }

    /** @param array<string, string> $form */
    #[DataProvider('whatCannotBeMoved')]
    public function test_what_cannot_be_moved_is_refused_in_a_sentence_and_nobody_is_asked(string $operation, array $form, string $told): void
    {
        $this->ask($operation, $form)->assertRedirect('/admin/orders/details/' . self::ORDER);

        $this->assertSame($told, $this->whatTheOperatorIsTold());
        $this->assertSame([], $this->provider->calls);
        $this->assertSame(0, BnplAttemptOperation::query()->count());
        $this->assertSame(0, AuditLog::query()->count(), 'nothing was asked, so there is nothing to put on record');
    }

    /** @return array<string, array{string, array<string, string>, string}> the operation, what its form leaves out or gets wrong, and which field is named */
    public static function formsThatAreNotForms(): array
    {
        return [
            'no key' => ['capture', ['amount' => '1.000', 'request_key' => ''], 'request_key'],
            'a key no page of this shop made' => ['cancel', ['request_key' => 'orders-cancelled'], 'request_key'],
            'no amount' => ['refund', [], 'amount'],
            'a reason longer than the record of it' => ['refund', ['amount' => '1.000', 'reason' => str_repeat('a', 256)], 'reason'],
        ];
    }

    /** @param array<string, string> $form */
    #[DataProvider('formsThatAreNotForms')]
    public function test_a_form_that_is_not_filled_in_is_given_back(string $operation, array $form, string $field): void
    {
        $this->ask($operation, $form)->assertRedirect('/admin/orders/details/' . self::ORDER)->assertSessionHasErrors($field);

        $this->assertSame([], $this->provider->calls);
    }

    public function test_an_answer_that_is_lost_or_a_refusal_is_told_as_what_it_is(): void
    {
        $this->provider->willNotAnswer('capture');
        $this->ask('capture', ['amount' => '60.000']);
        $this->assertSame(
            'warning: The provider has not answered yet. The amount stays reserved, and the provider will be asked what became of it.',
            $this->whatTheOperatorIsTold(),
        );

        $this->ask('capture', ['amount' => '60.000']);
        $this->assertSame('error: This is more than is left.', $this->whatTheOperatorIsTold(), 'the first one may have been taken');

        $this->provider->willAnswerTo('capture', new BnplProviderOutcome(status: AttemptStatus::Failed, errorCode: 'limit_reached', errorMessage: 'not today'));
        $this->ask('capture', ['amount' => '40.000']);
        $this->assertSame('error: The provider refused it.', $this->whatTheOperatorIsTold());
        $this->assertSame(['authorised', '0.000', '0.000'], $this->whereThePromiseStands());
    }

    /** The promise of an order nobody will deliver is given up, and until then nothing is taken for it. */
    public function test_a_cancelled_order_is_not_charged_and_its_promise_can_be_given_up(): void
    {
        $this->theOrderIsCancelled(self::ORDER);
        $this->provider->willAnswerTo('cancel', $this->done(AttemptStatus::Cancelled));

        $this->ask('capture', ['amount' => '10.000']);
        $this->assertSame('error: This is not possible for this payment now.', $this->whatTheOperatorIsTold());

        $this->ask('cancel');
        $this->assertSame(self::DONE, $this->whatTheOperatorIsTold());
        $this->assertSame(['cancelled', '0.000', '0.000'], $this->whereThePromiseStands());
        $this->assertSame(['cancel'], array_column($this->provider->calls, 'operation'));
    }

    /** One cart, two sellers, one payment. */
    public function test_a_promise_is_not_given_up_while_another_order_it_pays_for_stands(): void
    {
        $this->anOrderPaidBy($this->promise, id: 102, amount: '60');
        $this->theOrderIsCancelled(self::ORDER);

        $this->ask('cancel');

        $this->assertSame('error: This is not possible for this payment now.', $this->whatTheOperatorIsTold());
        $this->assertSame([], $this->provider->calls);
    }

    public function test_each_request_is_on_record_with_who_made_it_and_what_stood_before(): void
    {
        $this->ask('capture', ['amount' => '40.000']);
        $this->ask('refund', ['amount' => '10.000']);

        $asked = BnplAttemptOperation::query()->orderBy('id')->get();
        $this->assertSame(
            [[1, 'admin'], [1, 'admin']],
            $asked->map(static fn (BnplAttemptOperation $row): array => [$row->requested_by, $row->requested_by_type])->all(),
        );

        $lines = AuditLog::query()->orderBy('id')->get();
        $this->assertSame(['order.pay_later_capture_asked', 'order.pay_later_refund_asked'], $lines->pluck('action')->all());
        $this->assertSame([['admin', 1], ['admin', 1]], $lines->map(static fn (AuditLog $line): array => [$line->actor_type, (int) $line->actor_id])->all());
        $this->assertSame(['bnpl_payment_attempt', (string) $this->promise->id], [$lines[1]->subject_type, (string) $lines[1]->subject_id]);
        $this->assertEqualsCanonicalizing(['status' => 'partly_captured', 'captured' => '40.000', 'refunded' => '0.000'], $lines[1]->before);
        $this->assertEqualsCanonicalizing(['asked' => '10.000', 'currency' => 'KWD'], $lines[1]->after);
        $this->assertSame($this->promise->provider_reference, $lines[1]->context['reference'], 'which is what the orders carry');
    }

    /** `gcc.staff.sensitive_actions.money_required` holds here as it does at the refund desk: no line, no request. */
    public function test_where_the_audit_line_is_required_and_cannot_be_written_the_provider_is_not_asked(): void
    {
        config(['gcc.staff.sensitive_actions.money_required' => true]);
        Schema::drop('audit_logs');

        $this->ask('capture', ['amount' => '40.000'])->assertServerError();

        $this->assertSame([], $this->provider->calls);
        $this->assertSame(0, BnplAttemptOperation::query()->count(), 'and nothing holds an amount nobody asked for');
        $this->assertSame(['authorised', '0.000', '0.000'], $this->whereThePromiseStands());
    }

    /** @return array<string, array{string}> */
    public static function operations(): array
    {
        return ['capture' => ['capture'], 'cancel' => ['cancel'], 'refund' => ['refund']];
    }

    #[DataProvider('operations')]
    public function test_an_order_that_was_not_paid_later_has_none_of_these_addresses(string $operation): void
    {
        $this->insertOrder(id: 201, overrides: ['payment_method' => 'cash_on_delivery', 'transaction_ref' => null]);
        $this->insertOrder(id: 202, overrides: ['payment_method' => 'paytabs', 'transaction_ref' => $this->promise->provider_reference]);
        $this->insertOrder(id: 203, overrides: ['payment_method' => 'tabby', 'transaction_ref' => 'no-promise-has-this-name']);

        foreach ([201, 202, 203, 999] as $order) {
            $this->ask($operation, ['amount' => '1.000'], order: $order)->assertNotFound();
            $this->ask($operation, ['request_key' => null], order: $order)->assertNotFound();
        }

        config(['gcc.payments.bnpl.mode' => BnplMode::OFF]);
        $this->ask($operation, ['amount' => '1.000'])->assertNotFound();
        $this->assertSame([], $this->provider->calls);
    }

    #[DataProvider('operations')]
    public function test_an_employee_without_the_permission_over_orders_moves_nothing(string $operation): void
    {
        $this->actingAs($this->employeeHolding(['catalog']), 'admin');

        $this->ask($operation, ['amount' => '1.000'])->assertRedirect(route('admin.dashboard.index'));

        $this->assertSame([], $this->provider->calls);
        $this->assertSame(0, BnplAttemptOperation::query()->count());
    }

    public function test_an_employee_with_the_permission_over_orders_does_what_the_page_offers_them(): void
    {
        $employee = $this->employeeHolding(['orders']);
        $this->actingAs($employee, 'admin');

        $this->ask('capture', ['amount' => '5.000']);

        $this->assertSame(self::DONE, $this->whatTheOperatorIsTold());
        $this->assertSame($employee->id, BnplAttemptOperation::query()->value('requested_by'));
    }

    /** No adapter on the day: the operator is told that, and nothing is written that would hold the amount. */
    public function test_without_an_adapter_nothing_is_asked_and_nothing_is_held(): void
    {
        $this->nothingSpeaksToTheProvider();

        $this->ask('capture', ['amount' => '5.000']);

        $this->assertSame('error: This provider cannot be asked right now.', $this->whatTheOperatorIsTold());
        $this->assertSame(0, BnplAttemptOperation::query()->count());
    }

    /** The record of an edit says that somebody gave 20 back by hand, and the whole of the promise is asked back beside it. */
    public function test_money_that_is_written_down_as_given_by_hand_is_not_sent_as_well(): void
    {
        foreach (['2026_11_26_100000_add_storefront_snapshot_to_orders_table.php', '2026_01_11_211839_create_order_edit_histories_table.php', '2027_08_01_100970_remember_money_that_was_written_down_and_not_handed_over.php'] as $migration) {
            (require database_path('migrations/' . $migration))->up();
        }
        $this->ask('capture', ['amount' => '100.000']);
        $edit = DB::table('order_edit_histories')->insertGetId([
            'u_id' => (string) Str::uuid(), 'order_id' => self::ORDER, 'order_return_amount' => 20, 'order_return_payment_status' => 'returned', 'order_return_payment_method' => 'manually',
        ]);
        DB::table('orders')->where('id', self::ORDER)->decrement('order_amount', 20);

        $this->ask('refund', ['amount' => '100.000'])->assertSessionHas(MaySendBack::SHOWN . '.records.0.name', 'order_edit-' . $edit);
        $this->assertSame([0, 0], [$this->provider->timesAsked('refund'), MoneyNotHandedOver::query()->count()]);

        $this->ask('refund', ['amount' => '100.000', NotHandedOver::RECORDS_FIELD => ['order_edit-' . $edit], NotHandedOver::REASON_FIELD => 'The customer never came']);

        $this->assertSame(['refunded' => '100.000', 'marked' => 1], [
            'refunded' => $this->promise->refresh()->refunded_amount, 'marked' => MoneyNotHandedOver::query()->where('reason', 'The customer never came')->count(),
        ]);
    }
}
