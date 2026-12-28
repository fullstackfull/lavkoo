<?php

namespace Tests\Feature\Payments\Bnpl;

use App\Enums\Bnpl\AttemptStatus;
use App\Models\AuditLog;
use App\Models\BnplAttemptOperation;
use App\Models\BnplPaymentAttempt;
use App\Models\Order;
use App\Models\PaymentRequest;
use App\Services\Payments\Bnpl\BnplMode;
use App\Services\Payments\Bnpl\BnplReconciliation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsAPayLaterCheckout;
use Tests\Support\BuildsAuditLogTable;
use Tests\Support\BuildsOrderCurrencySurfaces;
use Tests\Support\BuildsOrderMoneyRowCurrency;

/**
 * One Kuwaiti order from the basket to the refund, over the addresses each party uses: the customer's app, the provider's notification, the
 * customer's way back and the operator's order page (D2-09, all three criteria).
 *
 * What each of those steps refuses is the business of the tests beside this one. This is the whole of it going right, with the figures that have to
 * be the same at every step: what was asked for, what was promised, what the order was paid with, what was taken in two parts and what went back.
 */
class APayLaterOrderFromCheckoutToRefundTest extends ApiAddressTestCase
{
    use BuildsAPayLaterCheckout;
    use BuildsAuditLogTable;
    use BuildsOrderCurrencySurfaces;
    use BuildsOrderMoneyRowCurrency;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildAPayLaterCheckout();
        $this->setSetting('shipping_method', 'inhouse_shipping');
        DB::table('shipping_methods')->insert(['creator_id' => 1, 'creator_type' => 'admin', 'title' => 'Courier', 'cost' => 25, 'status' => 1]);
        $this->createInvoicePageTables();
        $this->createOrderScreenTables();
        $this->createRefundWorld();
        $this->runOrderMoneyRowCurrencyMigration();
        $this->buildAuditLogTable();
        DB::table('audit_logs')->delete();
    }

    /** The provider writes to the address this shop gave it, about an attempt it was given the name of. */
    private function theProviderNotifiesAbout(BnplPaymentAttempt $attempt): TestResponse
    {
        return $this->postJson('/api/payments/bnpl/tabby/notification', ['external_identifier' => $attempt->external_identifier]);
    }

    private function theOrderPage(int $order): string
    {
        return (string) $this->get(route('admin.orders.details', ['id' => $order]))->assertOk()->getContent();
    }

    /** The promise as the page draws it, without the hundred other things the page draws. */
    private function thePromiseOnThePage(int $order): string
    {
        return View::make('admin-views.order._pay-later-card', ['order' => Order::query()->findOrFail($order)])->render();
    }

    /** The operator fills in a form of what is in front of them and sends it. */
    private function send(string $page, string $operation, string $amount): TestResponse
    {
        $itsForm = '~<form method="POST" action="([^"]*/pay-later/\d+/' . $operation . ')".*?name="request_key" value="([^"]+)"~s';
        $this->assertSame(1, preg_match($itsForm, $page, $form), "there is a form to {$operation}");

        return $this->post($form[1], ['request_key' => $form[2], 'amount' => $amount]);
    }

    public function test_an_order_is_asked_for_promised_placed_taken_in_two_parts_and_partly_given_back(): void
    {
        $customer = $this->aCustomerWithAKuwaitiBasket();
        $address = $this->makeLegacyAddress($customer->id);
        $payment = $this->thePaymentOf($this->startInTheApp($customer, overrides: ['address_id' => $address->id])->assertOk());
        $this->openThePayPageOf($payment)->assertRedirect(self::THE_PROVIDERS_PAGE);
        $attempt = $this->theLastAttempt();
        $this->assertSame(['55.000', 'KWD'], [$attempt->requested_amount, $attempt->requested_currency], 'the goods and their delivery');
        $this->assertSame(0, $this->ordersPlaced(), 'asked for, and not promised yet');

        $this->theProviderSays(AttemptStatus::Authorised);
        $this->theProviderNotifiesAbout($attempt)->assertOk();
        $order = DB::table('orders')->sole();
        $this->assertSame(['tabby', 'prov-1', 'paid', 'KWD', 55.0], [
            $order->payment_method, $order->transaction_ref, $order->payment_status, $order->currency_code, round((float) $order->order_amount, 3),
        ]);
        $this->assertEquals($customer->id, $order->customer_id);
        $this->assertSame([1, 'prov-1'], array_values(PaymentRequest::query()->findOrFail($payment->id)->only(['is_paid', 'transaction_id'])));

        $this->assertStringContainsString('/payment-success?', (string) $this->comeBackFrom($attempt)->assertRedirect()->headers->get('location'));
        $this->assertSame(1, $this->ordersPlaced(), 'the customer comes back to the order the notification placed');

        $this->openTheAdminPanel();
        $page = $this->theOrderPage($order->id);
        $this->assertStringContainsString('Buy now, pay later <small dir="auto">tabby</small>', $page);
        $this->assertStringContainsString('max="55.000" value="55.000"', $page, 'all of it is left to take');

        $this->provider->willAnswerTo('capture', $this->done());
        $this->send($page, 'capture', '30.000')->assertRedirect();
        $this->send($page, 'capture', '30.000')->assertRedirect();
        $this->assertSame(1, $this->provider->timesAsked('capture'), 'the same page sent twice is one request');
        $this->send($this->thePromiseOnThePage($order->id), 'capture', '25.000')->assertRedirect();

        $this->provider->willAnswerTo('refund', $this->done());
        $this->send($this->thePromiseOnThePage($order->id), 'refund', '12.345')->assertRedirect();

        $this->assertSame(['captured', '55.000', '12.345'], array_values($attempt->refresh()->only(['status', 'captured_amount', 'refunded_amount'])));
        $this->assertSame(
            [['capture', '30.000', 'KWD', 'succeeded'], ['capture', '25.000', 'KWD', 'succeeded'], ['refund', '12.345', 'KWD', 'succeeded']],
            BnplAttemptOperation::query()->orderBy('id')->get()
                ->map(static fn (BnplAttemptOperation $row): array => [$row->operation, $row->amount, $row->currency, $row->state])->all(),
        );
        $this->assertSame(3, AuditLog::query()->where('action', 'like', 'order.pay_later_%')->count());
        $promise = $this->thePromiseOnThePage($order->id);
        $this->assertStringContainsString('max="42.655"', $promise, 'what is left to give back');
        $this->assertStringNotContainsString('/capture"', $promise, 'and nothing is left to take');
    }

    /** A promise is what the order was paid with, and what it covered is written down when the order is placed, once however the news arrives (D1-10). */
    public function test_what_the_promise_covered_is_recorded_once(): void
    {
        (require database_path('migrations/2027_03_02_143000_create_order_payment_shares_table.php'))->up();

        try {
            $customer = $this->aCustomerWithAKuwaitiBasket();
            $address = $this->makeLegacyAddress($customer->id);
            $payment = $this->thePaymentOf($this->startInTheApp($customer, overrides: ['address_id' => $address->id])->assertOk());
            $this->openThePayPageOf($payment)->assertRedirect(self::THE_PROVIDERS_PAGE);
            $attempt = $this->theLastAttempt();
            $this->assertSame(0, DB::table('order_payment_shares')->count(), 'nothing was promised yet');

            $this->theProviderSays(AttemptStatus::Authorised);
            $this->theProviderNotifiesAbout($attempt)->assertOk();
            $this->theProviderNotifiesAbout($attempt)->assertOk();
            $this->comeBackFrom($attempt)->assertRedirect();

            $share = DB::table('order_payment_shares')->sole();
            $this->assertSame([(int) DB::table('orders')->sole()->id, 'gateway', (string) $payment->id, 'KWD', 55.0, 55.0], [
                (int) $share->order_id, $share->payment_type, $share->payment_id, $share->payment_currency,
                round((float) $share->payment_amount, 3), round((float) $share->covered_amount, 3),
            ]);
        } finally {
            Schema::dropIfExists('order_payment_shares');
        }
    }

    /** Before anything was taken: the customer owes nothing for goods that will not come. */
    public function test_the_order_is_cancelled_before_anything_was_taken_and_the_next_sweep_gives_the_promise_up(): void
    {
        $this->openThePayPageOf($this->aStartedPayment());
        $attempt = $this->theLastAttempt();
        $this->theProviderSays(AttemptStatus::Authorised);
        $this->theProviderNotifiesAbout($attempt)->assertOk();
        DB::table('orders')->update(['order_status' => 'canceled']);
        $this->provider->willAnswerTo('cancel', $this->done(AttemptStatus::Cancelled));

        $this->artisan('payments:reconcile-bnpl')->assertSuccessful();
        $this->assertSame(0, app(BnplReconciliation::class)->sweep()['given_up'], 'once');

        $this->assertSame('cancelled', $attempt->refresh()->status);
        $this->assertSame(1, $this->provider->timesAsked('cancel'));
    }

    /** The switch is thrown back: the order stays what it is, and its page says nothing about a promise and has no address to move money through. */
    public function test_with_the_mode_off_the_page_of_such_an_order_is_the_page_of_any_other(): void
    {
        $this->openThePayPageOf($this->aStartedPayment());
        $this->theProviderSays(AttemptStatus::Authorised);
        $this->theProviderNotifiesAbout($this->theLastAttempt())->assertOk();
        $order = DB::table('orders')->sole();
        config(['gcc.payments.bnpl.mode' => BnplMode::OFF]);

        $this->openTheAdminPanel();
        $page = $this->theOrderPage($order->id);

        $this->assertStringContainsString((string) $order->id, $page);
        $this->assertStringNotContainsString('pay-later', $page);
        $this->post("/admin/orders/pay-later/{$order->id}/capture")->assertNotFound();
    }
}
