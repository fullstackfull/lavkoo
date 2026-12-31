<?php

namespace App\Http\Controllers\Vendor;

use App\Http\Controllers\Controller;
use App\Http\Requests\API\v1\SecondLookRequest;
use App\Models\RefundRequest;
use App\Services\Refund\SecondLookAtARefusal;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;

/** The shop says its side of a return that the platform looks at again. */
class SecondLookController extends Controller
{
    public function answer(SecondLookRequest $request, SecondLookAtARefusal $secondLook): RedirectResponse
    {
        $refund = RefundRequest::query()
            ->whereHas('order', static fn (Builder $order): Builder => $order->where(['seller_is' => 'seller', 'seller_id' => auth('seller')->id()]))
            ->findOrFail($request['refund_request_id']);

        $secondLook->answer(refund: $refund, message: $request['message'], images: $request->file('images') ?? [])
            ? ToastMagic::success(translate('the_platform_reads_your_answer_with_the_request'))
            : ToastMagic::warning(translate('this_request_takes_no_answer_any_more'));

        return back();
    }
}
