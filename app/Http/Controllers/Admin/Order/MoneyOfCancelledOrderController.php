<?php

namespace App\Http\Controllers\Admin\Order;

use App\Enums\LedgerActor;
use App\Enums\PagedList;
use App\Http\Controllers\Controller;
use App\Http\Middleware\ScopeOrdersToStaffCountries;
use App\Models\Order;
use App\Services\Approvals\RefundApproval;
use App\Services\Payments\Doors\RefundsAtTheDesk;
use App\Services\Refund\CancellationRefund;
use App\Services\Refund\GivenBack;
use App\Services\Refund\MoneyOwedAfterACancellation;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;

/** The paid orders that were cancelled and whose customers still wait for their money, and how a person says that it went back. */
class MoneyOfCancelledOrderController extends Controller
{
    private const FROM_THE_LIST = 'admin_cancelled_orders';

    private const A_GATEWAY_ANSWERS_WITHIN = 180;

    public function __construct(
        private readonly MoneyOwedAfterACancellation $owed,
        private readonly CancellationRefund $cancellations,
        private readonly RefundApproval $approval,
        private readonly RefundsAtTheDesk $throughTheEngine,
    ) {
        $this->middleware(ScopeOrdersToStaffCountries::class);
    }

    public function index(): View
    {
        return view('admin-views.refund.cancelled-orders', ['throughTheEngine' => $this->throughTheEngine, 'orders' => $this->owed->waiting(perPage: PagedList::sizeOrTheShopsDefault())]);
    }

    public function giveBack(Request $request, string $order): RedirectResponse
    {
        $order = Order::query()->findOrFail($order);
        $told = $request->validate([
            'way' => ['required', Rule::in(MoneyOwedAfterACancellation::WAYS)],
            'note' => ['nullable', 'string', 'max:500', Rule::requiredIf(in_array($request['way'], MoneyOwedAfterACancellation::NEED_A_WORD, true))],
        ]);
        $stored = $told['way'] === MoneyOwedAfterACancellation::NOTHING_IS_OWED ? 0.0 : $this->owed->owedOn($order);

        if ($waits = $this->approval->whyTheMoneyOfACancelledOrderWaits(request: $request, order: $order, way: $told['way'], stored: $stored)) {
            ToastMagic::warning($waits);

            return back();
        }

        // One person at a time gives the money of an order back: a gateway is asked outside every transaction, and the wallet is no second answer meanwhile.
        $isAlone = Cache::lock('money-of-a-cancelled-order-' . $order->id, self::A_GATEWAY_ANSWERS_WITHIN);
        if (!$isAlone->get()) {
            ToastMagic::warning(translate('nothing_was_paid_look_at_this_order_again'));

            return back();
        }

        try {
            $whyNot = $this->whyItIsNotGiven(order: $order, way: $told['way'], stored: $stored);
            match (true) {
                $whyNot !== null => ToastMagic::warning($whyNot),
                $this->isDone(order: $order, way: $told['way'], note: $told['note'] ?? null) => ToastMagic::success(translate('this_order_is_off_the_list')),
                default => ToastMagic::warning(translate('nothing_was_paid_look_at_this_order_again')),
            };
        } finally {
            $isAlone->release();
        }

        return back();
    }

    /**
     * What was paid through the engine goes back through the account that took it before the order leaves the list, and once it is on its way no other way
     * is open. Null where the order may be written down.
     */
    private function whyItIsNotGiven(Order $order, string $way, float $stored): ?string
    {
        $decision = GivenBack::onCancellation(orderId: $order->id);
        if ($way !== MoneyOwedAfterACancellation::THE_WAY_IT_WAS_PAID) {
            return match (true) {
                $this->throughTheEngine->isOnItsWay(what: $decision, order: $order)() => translate('this_money_already_goes_back_through_the_gateway_so_no_other_way_can_be_chosen'),
                $this->throughTheEngine->isMoreThanIsLeft(what: $decision, order: $order, stored: $stored, isWrittenDown: false) => translate('this_is_more_than_what_is_left_to_give_back'),
                default => null,
            };
        }
        $givenBack = $stored <= 0.0 ? null : $this->throughTheEngine->giveBack(what: $decision, order: $order, stored: $stored, by: auth('admin')->id());

        return $givenBack === null || $givenBack->isDone() ? null : $givenBack->inWords();
    }

    private function isDone(Order $order, string $way, ?string $note): bool
    {
        return $way === MoneyOwedAfterACancellation::INTO_THE_WALLET
            ? $this->cancellations->payIntoTheWalletAsAgreed(order: $order, by: LedgerActor::Admin, channel: self::FROM_THE_LIST)->paid > 0.0
            : $this->owed->close(order: $order, way: $way, note: $note, by: auth('admin')->id());
    }
}
