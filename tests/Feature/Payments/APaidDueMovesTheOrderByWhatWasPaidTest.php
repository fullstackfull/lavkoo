<?php

namespace Tests\Feature\Payments;

use App\Models\PaymentFollowUp;
use App\Models\PaymentRequest;
use App\Services\Payments\DueOfAnEditedOrder;
use App\Services\Payments\FollowsUpPayments;
use App\Services\Payments\HookOfASettledPayment;
use App\Services\Payments\PaymentFollowUps;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Support\BuildsPaymentRequestsTable;
use Tests\Support\Wallet\OrderDueTables;
use Tests\TestCase;

/** An order that was edited again while its customer paid what the first edit asked for: it moves by what was paid, and the rest stays owed or stands to be returned. */
class APaidDueMovesTheOrderByWhatWasPaidTest extends TestCase
{
    use BuildsPaymentRequestsTable;

    private const ORDER = 100001;

    private const REFERENCE = 'TXN-DUE';

    protected function setUp(): void
    {
        parent::setUp();

        OrderDueTables::drop();
        OrderDueTables::create();
        Schema::table('order_edit_histories', function (Blueprint $table): void {
            $table->string('order_due_transaction_ref')->nullable();
            $table->text('order_due_payment_note')->nullable();
        });
        Schema::table('orders', fn (Blueprint $table) => $table->string('seller_is')->nullable()->default('admin'));
        $this->createPaymentRequestsTable(fresh: true);
        OrderDueTables::seedEditedOrder(self::ORDER, customerId: 1, orderAmount: 200, dueAmount: 60);
    }

    protected function tearDown(): void
    {
        OrderDueTables::drop();
        Schema::dropIfExists('payment_requests');

        parent::tearDown();
    }

    public function test_the_due_that_was_asked_for_is_paid(): void
    {
        $this->thePaymentIsConfirmed();

        $this->assertOrder(paid: 260, due: 0, toReturn: 0, status: 'paid');
        $this->assertSame(['paid', self::REFERENCE], array_values((array) DB::table('order_edit_histories')->first(['order_due_payment_status', 'order_due_transaction_ref'])));
    }

    public function test_what_a_second_edit_added_while_the_customer_paid_stays_owed(): void
    {
        $payment = $this->aPaymentOfTheDue();
        $this->theOrderIsEditedTo(300);

        $this->thePaymentIsConfirmed($payment);

        $this->assertOrder(paid: 260, due: 40, toReturn: 0, status: 'unpaid');
        $this->assertSame([40.0, 'unpaid'], $this->latestEdit('order_due_amount', 'order_due_payment_status'));

        $this->thePaymentIsConfirmed($this->aPaymentOfTheDue(due: 40, total: 300), reference: 'TXN-REST');
        $this->assertOrder(paid: 300, due: 0, toReturn: 0, status: 'paid');
        $this->thePaymentIsConfirmed($payment);
        $this->assertOrder(paid: 300, due: 0, toReturn: 0, status: 'paid');
    }

    public function test_what_a_second_edit_took_off_while_the_customer_paid_stands_to_be_returned(): void
    {
        $payment = $this->aPaymentOfTheDue();
        $this->theOrderIsEditedTo(230);

        $this->thePaymentIsConfirmed($payment);

        $this->assertOrder(paid: 260, due: 0, toReturn: 30, status: 'paid');
        $this->assertSame([30.0, 'pending'], $this->latestEdit('order_return_amount', 'order_return_payment_status'));
    }

    public function test_a_due_that_was_paid_another_way_meanwhile_stands_to_be_returned(): void
    {
        $payment = $this->aPaymentOfTheDue();
        DB::table('orders')->update(['order_amount' => 260, 'edit_due_amount' => 0, 'payment_status' => 'paid']);
        DB::table('order_edit_histories')->update(['order_due_payment_status' => 'paid', 'order_due_payment_method' => 'wallet']);

        $this->thePaymentIsConfirmed($payment);

        $this->assertOrder(paid: 320, due: 0, toReturn: 60, status: 'paid');
    }

    /** The due of the edit is not what the first payment left open. */
    public function test_an_order_whose_first_payment_did_not_cover_it_is_not_paid_by_the_due_of_an_edit(): void
    {
        (require database_path('migrations/2027_03_02_143000_create_order_payment_shares_table.php'))->up();
        $this->beforeApplicationDestroyed(static fn () => Schema::dropIfExists('order_payment_shares'));
        DB::table('order_payment_shares')->insert([
            'order_id' => self::ORDER, 'payment_type' => 'gateway', 'payment_id' => 'the-first', 'payment_amount' => 150, 'payment_currency' => 'SAR',
            'covered_amount' => 150, 'covered_before' => 0, 'covered_in_all' => 150, 'created_at' => now(),
        ]);

        $this->thePaymentIsConfirmed();
        $this->assertOrder(paid: 260, due: 0, toReturn: 0, status: 'unpaid');
    }

    public function test_a_confirmation_that_arrives_again_changes_nothing(): void
    {
        $payment = $this->aPaymentOfTheDue();
        $this->thePaymentIsConfirmed($payment);
        $this->thePaymentIsConfirmed($payment);

        $this->assertOrder(paid: 260, due: 0, toReturn: 0, status: 'paid');
        $this->assertEquals(OrderDueTables::ADMIN_PENDING + 60, DB::table('admin_wallets')->value('pending_amount'));
    }

    public function test_a_payment_started_before_the_due_was_kept_with_it_is_worth_the_due_its_edit_asked_for(): void
    {
        $payment = $this->aPaymentOfTheDue(due: null);
        $this->theOrderIsEditedTo(300);

        $this->thePaymentIsConfirmed($payment);

        $this->assertOrder(paid: 260, due: 40, toReturn: 0, status: 'unpaid');
    }

    public function test_a_due_with_more_places_than_a_float_keeps_is_paid_to_the_last_one(): void
    {
        DB::table('orders')->update(['edit_due_amount' => '66.66666666666666666667']);

        $this->thePaymentIsConfirmed($this->aPaymentOfTheDue(due: 200 / 3));

        $order = DB::table('orders')->first(['edit_due_amount', 'payment_status']);
        $this->assertSame([0.0, 'paid'], [(float) $order->edit_due_amount, $order->payment_status]);
    }

    public function test_a_due_whose_recording_broke_off_is_listed_and_recorded_once_by_another_attempt(): void
    {
        Schema::dropIfExists('payment_follow_ups');
        (require database_path('migrations/2027_04_02_100000_create_payment_follow_ups_table.php'))->up();
        $payment = PaymentRequest::findOrFail($this->aPaymentOfTheDue());
        $payment->update(['is_paid' => 1, 'transaction_id' => self::REFERENCE, 'success_hook' => 'customer_order_edit_pay_due_amount_success']);
        Schema::rename('order_edit_histories', 'away_for_a_moment');
        try {
            app(HookOfASettledPayment::class)->run(payment: $payment);
            $this->fail('Whoever settled the payment is told as before.');
        } catch (QueryException $failure) {
            $this->assertStringContainsString('order_edit_histories', $failure->getMessage());
        } finally {
            Schema::rename('away_for_a_moment', 'order_edit_histories');
        }

        $case = PaymentFollowUp::query()->openCases()->sole();
        $this->assertSame(PaymentFollowUps::NOT_CARRIED_OUT, $case->reason);
        app(FollowsUpPayments::class)->tryAgain(case: $case);
        app(FollowsUpPayments::class)->tryAgain(case: $case->refresh());

        $this->assertOrder(paid: 260, due: 0, toReturn: 0, status: 'paid');
        $this->assertSame(PaymentFollowUp::CLOSED, $case->refresh()->state);
        Schema::drop('payment_follow_ups');
    }

    private function aPaymentOfTheDue(?float $due = 60, float $total = 260): string
    {
        $id = (string) Str::uuid();
        DB::table('payment_requests')->insert([
            'id' => $id, 'payment_amount' => $due ?? 60, 'currency_code' => 'SAR', 'payment_method' => 'paytabs', 'is_paid' => 0, 'created_at' => now(), 'updated_at' => now(),
            'additional_data' => json_encode(['order_id' => self::ORDER, 'order_amount' => $total] + ($due === null ? [] : [DueOfAnEditedOrder::KEPT_WITH_A_PAYMENT_AS => (string) $due])),
        ]);

        return $id;
    }

    private function thePaymentIsConfirmed(?string $payment = null, string $reference = self::REFERENCE): void
    {
        $payment ??= $this->aPaymentOfTheDue();
        DB::table('payment_requests')->where('id', $payment)->where('is_paid', 0)->update(['is_paid' => 1, 'transaction_id' => $reference]);

        customer_order_edit_pay_due_amount_success((array) DB::table('payment_requests')->where('id', $payment)->first());
    }

    /** As an edit leaves it: what the goods now cost, against what was paid. */
    private function theOrderIsEditedTo(float $total): void
    {
        DB::table('orders')->update(['edit_due_amount' => max($total - 200, 0), 'edit_return_amount' => max(200 - $total, 0)]);
        DB::table('order_edit_histories')->insert([
            'order_id' => self::ORDER, 'order_amount' => $total, 'order_due_amount' => $total - 200, 'order_due_payment_status' => 'unpaid', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function latestEdit(string $amount, string $status): array
    {
        $edit = DB::table('order_edit_histories')->orderByDesc('id')->first();

        return [(float) $edit->{$amount}, $edit->{$status}];
    }

    private function assertOrder(float $paid, float $due, float $toReturn, string $status): void
    {
        $order = DB::table('orders')->sole();
        $this->assertSame([$paid, $due, $toReturn, $status], [(float) $order->order_amount, (float) $order->edit_due_amount, (float) $order->edit_return_amount, $order->payment_status]);
    }
}
