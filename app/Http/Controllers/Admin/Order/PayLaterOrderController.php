<?php

namespace App\Http\Controllers\Admin\Order;

use App\Http\Controllers\Controller;
use App\Http\Middleware\ScopeOrdersToStaffCountries;
use App\Models\Order;
use App\Services\Approvals\RefundApproval;
use App\Services\Payments\Bnpl\BnplOperationResult;
use App\Services\Payments\Bnpl\BnplOrderDesk;
use App\Services\Payments\Bnpl\BnplPaidOrder;
use App\Services\Payments\Bnpl\BnplSettlement;
use App\Services\Refund\MoneyGivenAnotherWay;
use App\Services\Refund\NotHandedOver;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * What an operator does, at the order, with money a buy-now-pay-later provider has promised for it: takes some or all of it, sends some or all of
 * it back, or gives up what is left of a promise nobody owes any more (D2-09, third criterion).
 *
 * Permitted as the refund desk is, by the permission over orders and inside the employee's countries. Each form carries a key made when the page
 * was drawn, so a second click is the same request, and an operator who takes the same amount twice on purpose does it from a page drawn again.
 *
 * An order that was not paid this way has none of these addresses, and while `gcc.payments.bnpl.mode` is off no order has.
 */
class PayLaterOrderController extends Controller
{
    use AsksWhatWasNotHandedOver;

    private const MADE_WITH_THE_FORM = ['request_key' => 'required|uuid'];

    private const AN_AMOUNT = ['amount' => 'required|string|max:32'];

    public function __construct(private readonly BnplOrderDesk $desk, private readonly RefundApproval $approval, private readonly BnplSettlement $settlement)
    {
        $this->middleware(ScopeOrdersToStaffCountries::class);
    }

    public function capture(Request $request, string $id): RedirectResponse
    {
        $paid = $this->orderPaidLater($id);
        $asked = $request->validate(self::MADE_WITH_THE_FORM + self::AN_AMOUNT);

        return $this->say($this->desk->capture(paid: $paid, amount: $asked['amount'], requestKey: $asked['request_key'], by: auth('admin')->id()));
    }

    public function cancel(Request $request, string $id): RedirectResponse
    {
        $paid = $this->orderPaidLater($id);
        $asked = $request->validate(self::MADE_WITH_THE_FORM);

        return $this->say($this->desk->giveUp(paid: $paid, requestKey: $asked['request_key'], by: auth('admin')->id()));
    }

    public function refund(Request $request, string $id): RedirectResponse
    {
        $paid = $this->orderPaidLater($id);
        $asked = $request->validate(self::MADE_WITH_THE_FORM + self::AN_AMOUNT + ['reason' => 'nullable|string|max:255'] + NotHandedOver::RULES);

        $said = NotHandedOver::said(records: $asked[NotHandedOver::RECORDS_FIELD] ?? null, reason: $asked[NotHandedOver::REASON_FIELD] ?? null, by: auth('admin')->id());

        if ($this->desk->wouldAskForTheRefund(paid: $paid, amount: $asked['amount'], requestKey: $asked['request_key'])) {
            $judged = $this->settlement->judgeTheRefund(attempt: $paid->promise, amount: $asked['amount'], said: $said);
            $waits = $judged->refusal === null
                ? $this->approval->whyAPayLaterRefundWaits(request: $request, promise: $paid->promise, amount: $asked['amount'], order: $paid->order, judged: $judged)
                : MoneyGivenAnotherWay::inWords(refusal: $judged->refusal);

            if ($waits !== null) {
                ToastMagic::warning($waits);

                return $this->asksAgain($judged);
            }
        }

        return $this->say($this->desk->refund(
            paid: $paid,
            amount: $asked['amount'],
            reason: $asked['reason'] ?? null,
            requestKey: $asked['request_key'],
            by: auth('admin')->id(),
            said: $said,
        ));
    }

    /** Asked before the form is read, so that an address nobody has says nothing about what it would have wanted. */
    private function orderPaidLater(string $id): BnplPaidOrder
    {
        return $this->desk->open(Order::query()->find($id)) ?? abort(404);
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
