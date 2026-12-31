<?php

namespace App\Http\Controllers\Admin\Order;

use App\Enums\LedgerActor;
use App\Enums\PagedList;
use App\Http\Controllers\Controller;
use App\Http\Middleware\ScopeOrdersToStaffCountries;
use App\Models\Order;
use App\Services\Approvals\RefundApproval;
use App\Services\Refund\CancellationRefund;
use App\Services\Refund\MoneyOwedAfterACancellation;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The paid orders that were cancelled and whose customers still wait for their money, and how a person says that it went back. */
class MoneyOfCancelledOrderController extends Controller
{
    private const FROM_THE_LIST = 'admin_cancelled_orders';

    public function __construct(
        private readonly MoneyOwedAfterACancellation $owed,
        private readonly CancellationRefund $cancellations,
        private readonly RefundApproval $approval,
    ) {
        $this->middleware(ScopeOrdersToStaffCountries::class);
    }

    public function index(): View
    {
        return view('admin-views.refund.cancelled-orders', ['orders' => $this->owed->waiting(perPage: PagedList::sizeOrTheShopsDefault())]);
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

        $this->isDone(order: $order, way: $told['way'], note: $told['note'] ?? null)
            ? ToastMagic::success(translate('this_order_is_off_the_list'))
            : ToastMagic::warning(translate('nothing_was_paid_look_at_this_order_again'));

        return back();
    }

    private function isDone(Order $order, string $way, ?string $note): bool
    {
        return $way === MoneyOwedAfterACancellation::INTO_THE_WALLET
            ? $this->cancellations->payIntoTheWalletAsAgreed(order: $order, by: LedgerActor::Admin, channel: self::FROM_THE_LIST)->paid > 0.0
            : $this->owed->close(order: $order, way: $way, note: $note, by: auth('admin')->id());
    }
}
