<?php

namespace App\Services\Payments\Bnpl;

use App\Models\BnplPaymentAttempt;
use App\Models\PaymentRequest;
use App\Services\Payments\OneOrderPerPayment;
use App\Services\Payments\PaymentSettlementScope;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * From a verified promise to the order it pays for (D2-09, second criterion).
 *
 * A notification, the customer coming back and the sweep can all arrive with the same good news, so what happens next is decided by the
 * database twice. {@see BnplAuthorisation::claimRelease()} lets one of them mark the payment paid. Then one of them takes the RIGHT TO RUN
 * the payment's success hook, by raising `hook_attempts` from the figure it read, and only a statement that still finds that figure does.
 * The hook is the one every gateway's payment is settled by, so the order is built in the same storefront and the same settlement scope,
 * and it is run outside every transaction, exactly as a browser's return runs it: it opens its own.
 *
 * **`hook_completed_at` says that the order exists**, not that the hook returned. The hook answers nothing, and returns quietly when a
 * basket it can no longer build leaves a paid payment without an order, which is the one case somebody must hear about.
 *
 * **A hook that began and did not finish may be run again only where it builds an order**, and only by {@see finish()}, some time later and
 * a limited number of times. That is safe for the order hook alone: {@see OneOrderPerPayment} has it wait on the payment's own row and find
 * the order an earlier run committed. Any other hook has no such memory, and running one of those twice would pay something out twice, so it
 * is left for a person.
 */
final class BnplOrderRelease
{
    /** Runs of one order hook, the first included, before it is left for a person: a basket that fails three times will fail a fourth. */
    public const MOST_RUNS = 3;

    public const NO_HOOK = 'the_payment_names_no_success_hook_to_run';

    public const NO_ORDER = 'the_success_hook_returned_and_there_is_no_order';

    public function __construct(private readonly BnplAuthorisation $authorisation)
    {
    }

    /**
     * Claim the release of a verified promise and build its order, once whoever calls it and however often.
     *
     * A claim somebody else won is picked up here too when its hook never began, because a process can stop between the two. One that did
     * begin is not touched: it may still be running.
     *
     * @return array{claimed: bool, already: bool, reason: string} what {@see BnplAuthorisation::claimRelease()} answered
     */
    public function release(BnplPaymentAttempt $attempt): array
    {
        $claim = $this->authorisation->claimRelease($attempt);
        $attempt->refresh();

        if ($attempt->hookIsUnfinished() && $attempt->hook_attempts === 0) {
            $this->run($attempt);
        }

        return $claim;
    }

    /** Run an interrupted order hook once more. Called only for an attempt nobody has touched for a while; true when its order exists afterwards. */
    public function finish(BnplPaymentAttempt $attempt): bool
    {
        return $attempt->hook_attempts < self::MOST_RUNS && $this->runOnceMore($attempt);
    }

    /**
     * The same for a person, who has put right what stopped it and may ask as often as it takes: what makes a second run safe is that it finds the
     * order an earlier one built, and not how many there were.
     */
    public function runOnceMore(BnplPaymentAttempt $attempt): bool
    {
        return $attempt->hookIsUnfinished() && $this->buildsAnOrder($attempt->paymentRequest()) && $this->run($attempt);
    }

    private function run(BnplPaymentAttempt $attempt): bool
    {
        if (!$this->takesTheRun($attempt)) {
            return false;
        }

        $payment = $attempt->paymentRequest();
        $hook = (string) $payment?->success_hook;

        if ($hook === '' || !function_exists($hook)) {
            return $this->leaveUnfinished($attempt, self::NO_HOOK);
        }

        try {
            call_user_func($hook, $payment);
        } catch (Throwable $failure) {
            // The kind of failure and where it was, never its message: a failed query carries the customer's address in it.
            return $this->leaveUnfinished($attempt, $failure::class . ' at ' . basename($failure->getFile()) . ':' . $failure->getLine());
        }

        if ($this->buildsAnOrder($payment) && !PaymentSettlementScope::hasOrderFor(transactionId: $payment->transaction_id)) {
            return $this->leaveUnfinished($attempt, self::NO_ORDER);
        }

        $attempt->update(['hook_completed_at' => now(), 'hook_error' => null]);

        return true;
    }

    /** One statement decides who runs: of two that read the same figure, one still finds it. */
    private function takesTheRun(BnplPaymentAttempt $attempt): bool
    {
        $taken = BnplPaymentAttempt::query()
            ->whereKey($attempt->getKey())
            ->whereNotNull('released_at')
            ->whereNull('hook_completed_at')
            ->where('hook_attempts', $attempt->hook_attempts)
            ->update(['hook_attempts' => $attempt->hook_attempts + 1]);

        $attempt->refresh();

        return $taken === 1;
    }

    /** Paid, and no order: left where the sweep finds it, and loud, because the customer is waiting for something. */
    private function leaveUnfinished(BnplPaymentAttempt $attempt, string $why): bool
    {
        $attempt->update(['hook_error' => mb_substr($why, 0, 255)]);

        Log::critical('bnpl.a_released_promise_has_no_order', [
            'attempt' => $attempt->external_identifier,
            'payment_request_id' => $attempt->payment_request_id,
            'runs' => $attempt->hook_attempts,
            'why' => $why,
        ]);

        return false;
    }

    private function buildsAnOrder(?PaymentRequest $payment): bool
    {
        return $payment?->attribute === BnplMode::PAYS_FOR;
    }
}
