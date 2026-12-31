<?php

namespace App\Http\Controllers\Admin\Order;

use App\Enums\LedgerActor;
use App\Exceptions\InsufficientStockException;
use App\Http\Controllers\Controller;
use App\Http\Middleware\ScopeOrdersToStaffCountries;
use App\Models\RefundRequest;
use App\Services\Refund\ExchangeOfAReturn;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Http\RedirectResponse;

/** The desk of the platform sends the other one of an accepted exchange. */
class ExchangeController extends Controller
{
    public function __construct(private readonly ExchangeOfAReturn $exchange)
    {
        $this->middleware(ScopeOrdersToStaffCountries::class);
    }

    public function send(string $id): RedirectResponse
    {
        try {
            $order = $this->exchange->send(refund: RefundRequest::query()->findOrFail($id), by: LedgerActor::Admin, byId: auth('admin')->id());
        } catch (InsufficientStockException) {
            ToastMagic::error(translate('this_one_is_not_there_any_more_choose_another_or_ask_for_the_money'));

            return back();
        }

        $order === null
            ? ToastMagic::warning(translate('this_exchange_was_answered_already'))
            : ToastMagic::success(translate('another_one_was_sent_with_order') . ' ' . $order->id);

        return back();
    }
}
