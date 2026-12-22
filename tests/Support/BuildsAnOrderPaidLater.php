<?php

namespace Tests\Support;

use App\Enums\Bnpl\AttemptStatus;
use App\Models\Admin;
use App\Models\BnplPaymentAttempt;
use App\Models\Order;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Payments\Bnpl\ABnplProviderDouble;

/**
 * An order whose money a buy-now-pay-later provider has promised, at the point where the panel meets it: the payment is paid under the provider's
 * reference, the order names the gateway and that reference, and nothing has been taken yet. For a test case that extends ApiAddressTestCase.
 *
 * How it comes to that point over the checkout and the provider's notification is APayLaterOrderFromCheckoutToRefundTest's to show.
 */
trait BuildsAnOrderPaidLater
{
    use BuildsAuditLogTable;
    use BuildsStorefrontRefundWorld;
    use DrivesABnplPayment;
    use DrivesTheAdminRefund;

    protected ABnplProviderDouble $provider;

    protected function buildTheDeskOfOrdersPaidLater(): void
    {
        $this->buildBnplSchema();
        $this->buildTheRefundTables();
        $this->buildTheAdminRefundDesk();
        $this->buildAuditLogTable();
        DB::table('audit_logs')->delete();

        $this->buyNowPayLaterIsPrepared();
        $this->provider = $this->aProvider()->willAnswer($this->done());
        $this->actingAs(Admin::findOrFail(1), 'admin');
    }

    /** @param array<string, mixed> $overrides */
    protected function aPromiseWithAPaidPayment(string $amount = '100.000', string $currency = 'KWD', array $overrides = []): BnplPaymentAttempt
    {
        $promise = $this->anAuthorisedAttempt($amount, $currency, $overrides + ['released_at' => now(), 'hook_completed_at' => now(), 'hook_attempts' => 1]);
        DB::table('payment_requests')->where('id', $promise->payment_request_id)->update([
            'payment_amount' => $amount, 'currency_code' => $currency, 'is_paid' => 1, 'transaction_id' => $promise->provider_reference,
        ]);

        return $promise;
    }

    /** @param array<string, mixed> $overrides */
    protected function anOrderPaidBy(
        BnplPaymentAttempt $promise,
        int $id = 101,
        string $amount = '100',
        string $status = 'pending',
        array $overrides = [],
    ): Order {
        $this->insertOrder(id: $id, overrides: $overrides + [
            'payment_method' => $promise->provider,
            'transaction_ref' => $promise->provider_reference,
            'payment_status' => 'paid',
            'order_status' => $status,
            'order_amount' => $amount,
        ]);

        return Order::withoutGlobalScopes()->findOrFail($id);
    }

    protected function theOrderIsCancelled(int $id): void
    {
        DB::table('orders')->where('id', $id)->update(['order_status' => 'canceled']);
    }

    /** Some of the promise has been taken already, by an operation that is on record as every one is. */
    protected function wasCapturedBefore(BnplPaymentAttempt $promise, string $amount, string $refunded = '0'): void
    {
        foreach (['capture' => $amount, 'refund' => $refunded] as $operation => $moved) {
            if ((float) $moved > 0) {
                $promise->operations()->create([
                    'operation' => $operation, 'idempotency_key' => "an-earlier-{$operation}", 'amount' => $moved, 'currency' => $promise->authorised_currency,
                    'state' => 'succeeded', 'settled_at' => now(),
                ]);
            }
        }

        $promise->update([
            'captured_amount' => $amount,
            'refunded_amount' => $refunded,
            'status' => ((float) $amount < (float) $promise->authorised_amount ? AttemptStatus::PartlyCaptured : AttemptStatus::Captured)->value,
        ]);
    }

    /**
     * What the screen says about the last request, as `type: sentence`. The messages of the requests before it are in the same session, because
     * a test is one process.
     */
    protected function whatTheOperatorIsTold(): string
    {
        $last = Arr::last((array) session('laravel-toaster-magic::messages', []));

        return $last === null ? 'nothing' : $last['type'] . ': ' . $last['message'];
    }
}
