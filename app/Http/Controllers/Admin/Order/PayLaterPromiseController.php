<?php

namespace App\Http\Controllers\Admin\Order;

use App\Http\Controllers\Controller;
use App\Http\Middleware\ScopeOrdersToStaffCountries;
use App\Models\BnplPaymentAttempt;
use App\Services\Approvals\RefundApproval;
use App\Services\Payments\Bnpl\BnplOperationResult;
use App\Services\Payments\Bnpl\BnplPromiseDesk;
use App\Services\Payments\Bnpl\BnplSettlement;
use App\Services\Refund\MoneyGivenAnotherWay;
use App\Services\Refund\NotHandedOver;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The buy-now-pay-later payments that need a person, and what can be done about each without its order page, because most of them have no order
 * (D2-09). {@see BnplPromiseDesk} says which they are.
 *
 * Under the permission over orders. An employee who is restricted to countries has none of it: a payment without an order has no order to be
 * judged by. While `gcc.payments.bnpl.mode` is off every one of these addresses is a 404, and nothing is read to say so.
 */
class PayLaterPromiseController extends Controller
{
    use AsksWhatWasNotHandedOver;

    private const PER_PAGE = 25;

    private const MADE_WITH_THE_FORM = ['request_key' => 'required|uuid'];

    public function __construct(private readonly BnplPromiseDesk $desk, private readonly RefundApproval $approval, private readonly BnplSettlement $settlement)
    {
        $this->middleware(ScopeOrdersToStaffCountries::class);
    }

    public function index(): View
    {
        abort_unless($this->desk->isOpen(), 404);

        return view('admin-views.order.pay-later-promises', ['promises' => $this->desk->waiting(self::PER_PAGE)]);
    }

    public function askAgain(string $attempt): RedirectResponse
    {
        $this->desk->askAgain($this->waitingPayment($attempt))
            ? ToastMagic::success(translate('the_order_of_this_payment_is_there_now'))
            : ToastMagic::warning(translate('the_provider_was_asked_and_this_payment_has_no_order_yet'));

        return back();
    }

    public function cancel(Request $request, string $attempt): RedirectResponse
    {
        $waiting = $this->waitingPayment($attempt);
        $asked = $request->validate(self::MADE_WITH_THE_FORM);

        return $this->say($this->desk->giveUp(attempt: $waiting, requestKey: $asked['request_key'], by: auth('admin')->id()));
    }

    public function refund(Request $request, string $attempt): RedirectResponse
    {
        $waiting = $this->waitingPayment($attempt);
        $asked = $request->validate(self::MADE_WITH_THE_FORM + ['amount' => 'required|string|max:32', 'reason' => 'nullable|string|max:255'] + NotHandedOver::RULES);

        $said = NotHandedOver::said(records: $asked[NotHandedOver::RECORDS_FIELD] ?? null, reason: $asked[NotHandedOver::REASON_FIELD] ?? null, by: auth('admin')->id());

        if ($this->desk->wouldAskForTheRefund(attempt: $waiting, amount: $asked['amount'], requestKey: $asked['request_key'])) {
            $judged = $this->settlement->judgeTheRefund(attempt: $waiting, amount: $asked['amount'], said: $said);
            $waits = $judged->refusal === null
                ? $this->approval->whyAPayLaterRefundWaits(request: $request, promise: $waiting, amount: $asked['amount'], judged: $judged)
                : MoneyGivenAnotherWay::inWords(refusal: $judged->refusal);

            if ($waits !== null) {
                ToastMagic::warning($waits);

                return $this->asksAgain($judged);
            }
        }

        return $this->say($this->desk->refund(
            attempt: $waiting,
            amount: $asked['amount'],
            reason: $asked['reason'] ?? null,
            requestKey: $asked['request_key'],
            by: auth('admin')->id(),
            said: $said,
        ));
    }

    private function waitingPayment(string $attempt): BnplPaymentAttempt
    {
        abort_unless($this->desk->isOpen(), 404);

        return $this->desk->find((int) $attempt) ?? abort(404);
    }

    private function say(BnplOperationResult $result): RedirectResponse
    {
        match (true) {
            $result->isDone() && $result->moved => ToastMagic::success($result->inWords()),
            $result->moved, $result->wasAlreadyAsked, $result->isUnanswered => ToastMagic::warning($result->inWords()),
            default => ToastMagic::error($result->inWords()),
        };

        return back();
    }
}
