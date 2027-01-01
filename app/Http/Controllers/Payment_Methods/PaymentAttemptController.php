<?php

namespace App\Http\Controllers\Payment_Methods;

use App\Enums\Payments\PaymentState;
use App\Http\Controllers\Controller;
use App\Models\PaymentAttempt;
use App\Models\PaymentGatewayAccount;
use App\Models\PaymentRequest;
use App\Services\Payments\ConcludesAGatewayReturn;
use App\Services\Payments\Doors\Shown\PageOfAPayment;
use App\Services\Payments\Engine\Attempts\AsksTheProvider;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\NotificationAddress;
use App\Services\Payments\Engine\StartsAPayment;
use App\Traits\Processor;
use Symfony\Component\HttpFoundation\Response;

/**
 * The two pages every connector shares: the one that sends the customer on to the provider, and the one they come back to. Coming back proves nothing; the
 * provider is asked, and the page says what it answered.
 */
final class PaymentAttemptController extends Controller
{
    use Processor;

    public function __construct(private readonly AsksTheProvider $provider, private readonly NotificationAddress $notifications, private readonly PageOfAPayment $page)
    {
    }

    public function start(string $attempt): Response
    {
        $row = PaymentAttempt::query()->findOrFail($attempt);
        $answered = $this->provider->start(
            attemptId: $attempt,
            returnTo: route(StartsAPayment::RETURN, ['attempt' => $attempt]),
            notifyAt: $this->notifications->of(account: PaymentGatewayAccount::query()->findOrFail($row->account_id)),
        );
        $page = $this->provider->pageOf(attempt: $answered);

        return $page === null ? $this->pageOfWhatIsKnown(attempt: $answered) : redirect()->away($page);
    }

    public function return(string $attempt): Response
    {
        $known = PaymentAttempt::query()->findOrFail($attempt)->toAttempt();

        return $this->pageOfWhatIsKnown(attempt: $known->state->isUndecided() ? $this->provider->read(attemptId: $attempt, kind: 'return') : $known);
    }

    private function pageOfWhatIsKnown(Attempt $attempt): Response
    {
        $payment = PaymentRequest::query()->findOrFail($attempt->paymentRequestId);

        return match (true) {
            $attempt->state === PaymentState::COLLECTED,
            $attempt->state === PaymentState::AUTHORISED && (bool) $payment->is_paid => $this->payment_response($payment, ConcludesAGatewayReturn::SUCCESS),
            $this->page->isFor($attempt) => response()->view('payment.shown', $this->page->of(attempt: $attempt, payment: $payment))->header('Cache-Control', 'no-store, private'),
            $attempt->state->isUndecided() => response()->view('payment.myfatoorah-pending', [
                'amount' => $attempt->route->amount,
                'currency' => $attempt->route->currency,
                'reference' => $attempt->id,
                'retryUrl' => route(StartsAPayment::RETURN, ['attempt' => $attempt->id]),
            ]),
            default => $this->payment_response($payment, ConcludesAGatewayReturn::FAIL),
        };
    }
}
