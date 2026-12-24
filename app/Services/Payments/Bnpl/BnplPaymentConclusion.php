<?php

namespace App\Services\Payments\Bnpl;

use App\Enums\Bnpl\AttemptStatus;
use App\Enums\Bnpl\Conclusion;
use App\Models\BnplPaymentAttempt;
use App\Models\PaymentRequest;
use App\Services\Payments\PaymentSettlementScope;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * What became of a payment whose customer has just come back from the provider (D2-09, second criterion).
 *
 * The way back is a page opened in a browser: it says which attempt it is about and nothing else that is read. What the customer is told is
 * asked of the provider here, server-to-server, by the same services a notification and the sweep go through -- so whichever of the three comes
 * first builds the order, and the other two find it.
 *
 * **"Paid" is said about an order that exists**, and "refused" only on the provider's own word. Everything between the two is "still being
 * decided": silence, a provider that is thinking, a promise that did not match, a confirmed promise whose order is not there yet. A customer who
 * may have signed for a loan is never told that the payment failed on a guess.
 */
final class BnplPaymentConclusion
{
    public function __construct(
        private readonly BnplAdapters $adapters,
        private readonly BnplAuthorisation $authorisation,
        private readonly BnplOrderRelease $release,
    ) {
    }

    public function of(BnplPaymentAttempt $attempt, PaymentRequest $payment): Conclusion
    {
        if ($this->hasItsOrder($payment)) {
            return Conclusion::Paid;
        }

        $wasOpen = $attempt->statusEnum()->isInFlight();
        $adapter = $this->adapters->of($attempt);
        $answered = $adapter === null ? null : $this->authorisation->verify($attempt, $adapter)?->statusEnum();

        if ($answered?->mayReleaseAnOrder()) {
            $this->release->release($attempt);

            return $this->hasItsOrder($payment->refresh()) ? Conclusion::Paid : Conclusion::Undecided;
        }

        if (!in_array($answered, [AttemptStatus::Failed, AttemptStatus::Expired, AttemptStatus::Cancelled], true) || (int) $payment->is_paid === 1) {
            return Conclusion::Undecided;
        }

        if ($wasOpen) {
            $this->failed($payment);
        }

        return Conclusion::Refused;
    }

    /**
     * The payment did not go through, said once for the reading that closed the attempt, and only when no other attempt at the same payment can
     * still succeed: the failure hook speaks for the payment and not for one try at it.
     */
    public function failed(PaymentRequest $payment): void
    {
        $hook = (string) $payment->failure_hook;
        $mayStillSucceed = (int) $payment->is_paid === 1
            || BnplPaymentAttempt::query()->where('payment_request_id', $payment->id)->inFlight()->whereNotNull('provider_reference')->exists();

        if ($mayStillSucceed || !function_exists($hook)) {
            return;
        }

        try {
            // As an array, which is what the hook reads it as: cast from the model it would name no gateway and no amount.
            call_user_func($hook, $payment->toArray());
        } catch (Throwable $failure) {
            Log::error('bnpl.the_failure_hook_did_not_run', ['payment_request_id' => $payment->id, 'failure' => $failure::class]);
        }
    }

    private function hasItsOrder(PaymentRequest $payment): bool
    {
        return (int) $payment->is_paid === 1 && PaymentSettlementScope::hasOrderFor(transactionId: $payment->transaction_id);
    }
}
