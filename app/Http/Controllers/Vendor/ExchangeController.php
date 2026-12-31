<?php

namespace App\Http\Controllers\Vendor;

use App\Enums\LedgerActor;
use App\Exceptions\InsufficientStockException;
use App\Http\Controllers\Controller;
use App\Models\RefundRequest;
use App\Services\Refund\ExchangeOfAReturn;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;

/** A shop sends the other one of an exchange that was accepted. */
class ExchangeController extends Controller
{
    public function __construct(private readonly ExchangeOfAReturn $exchange)
    {
    }

    public function send(string $id): RedirectResponse
    {
        $seller = auth('seller')->id();
        $refund = RefundRequest::query()
            ->whereHas('order', static fn (Builder $order): Builder => $order->where(['seller_is' => 'seller', 'seller_id' => $seller]))
            ->findOrFail($id);

        try {
            $order = $this->exchange->send(refund: $refund, by: LedgerActor::Seller, byId: $seller);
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
