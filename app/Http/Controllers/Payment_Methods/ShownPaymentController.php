<?php

namespace App\Http\Controllers\Payment_Methods;

use App\Enums\Payments\PaymentState;
use App\Exceptions\PaymentIsStillDecidedException;
use App\Exceptions\PaymentWayNotOfferedException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Payments\AnotherFormOfAPaymentRequest;
use App\Models\PaymentAttempt;
use App\Models\PaymentRequest;
use App\Services\Payments\ConcludesAGatewayReturn;
use App\Services\Payments\Doors\Shown\FormsOfAPayment;
use App\Services\Payments\Doors\Shown\PageOfAPayment;
use App\Services\Payments\Doors\WordsOfAPayment;
use App\Services\Payments\Engine\Attempts\AsksTheProvider;
use App\Services\Payments\Engine\Data\ShownToPay;
use App\Traits\Processor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** What the page of a payment outside the shop asks while it is open. The page itself is drawn by {@see PaymentAttemptController}. */
final class ShownPaymentController extends Controller
{
    use Processor;

    public function __construct(private readonly AsksTheProvider $provider, private readonly FormsOfAPayment $forms)
    {
    }

    /** What the shop knows; the provider is asked only where the customer is back in front of the page or the time they were given is over. */
    public function state(Request $request, string $attempt): JsonResponse
    {
        $known = PaymentAttempt::query()->findOrFail($attempt)->toAttempt();
        if ($request->boolean('ask') && $known->state->isUndecided()) {
            $known = $this->provider->read(attemptId: $attempt, kind: 'return');
        }

        return response()->json(data: ['state' => WordsOfAPayment::forTheCustomer($known->state)], headers: ['Cache-Control' => 'no-store, private']);
    }

    /** The QR instead of the request, or the request instead of the QR: one of them stands afterwards. */
    public function giveInstead(AnotherFormOfAPaymentRequest $request, string $attempt): RedirectResponse
    {
        $known = PaymentAttempt::query()->findOrFail($attempt)->toAttempt();
        $as = (string) $request->validated('as');
        // Asked first: what was paid a moment ago is not ended, and nothing is opened beside it.
        $known = $known->state->isUndecided() ? $this->provider->read(attemptId: $attempt, kind: 'return') : $known;
        $back = redirect()->to(PageOfAPayment::addressOf($known));
        if ($known->state !== PaymentState::WAITING || !in_array($as, $this->forms->othersOf($known), true)) {
            return $back;
        }

        try {
            return redirect()->to($this->forms->goOver(attempt: $known, address: $as === ShownToPay::REQUEST_SENT ? $request->validated('address') : null));
        } catch (PaymentIsStillDecidedException|PaymentWayNotOfferedException) {
            return $back->with('error', translate('it_could_not_be_changed_what_you_see_here_still_stands'));
        }
    }

    /** The app closes its window on the page the shop ends every payment on. */
    public function leave(string $attempt): Response
    {
        $known = PaymentAttempt::query()->findOrFail($attempt)->toAttempt();

        return $known->state->isUndecided() || $known->state->isMoneyTaken()
            ? redirect()->to(PageOfAPayment::addressOf($known))
            : $this->payment_response(PaymentRequest::query()->findOrFail($known->paymentRequestId), ConcludesAGatewayReturn::FAIL);
    }
}
