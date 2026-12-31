<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\API\v1\SecondLookRequest;
use App\Models\RefundRequest;
use App\Services\Refund\SecondLookAtARefusal;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Http\RedirectResponse;

/** The customer asks the platform, from the page of the return, to look at it again. */
class SecondLookController extends Controller
{
    public function ask(SecondLookRequest $request, SecondLookAtARefusal $secondLook): RedirectResponse
    {
        $refund = RefundRequest::query()->where('customer_id', auth('customer')->id())->findOrFail($request['refund_request_id']);

        $secondLook->ask(refund: $refund, message: $request['message'], images: $request->file('images') ?? []) === null
            ? Toastr::error(translate('this_return_cannot_be_looked_at_again'))
            : Toastr::success(translate('the_platform_looks_at_your_return_again'));

        return redirect()->route('refund-details', ['id' => $refund->order_details_id]);
    }
}
