<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Services\Payments\Doors\StartAtTheDoor;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** What unfolds on the payment page under a way that is paid in parts: its plans, to choose one of. It starts nothing. */
class PaymentPlansController extends Controller
{
    public function ofTheBasket(Request $request, StartAtTheDoor $door): Response
    {
        $plans = $door->plansOfTheBasket(request: $request, couponCode: session('coupon_code'), addressId: session('address_id'), withTheSign: true);

        return response(
            content: $plans === [] ? '' : view('web-views.partials._plans-to-choose', ['plans' => $plans])->render(),
            status: $plans === [] ? Response::HTTP_NO_CONTENT : Response::HTTP_OK,
            headers: ['Cache-Control' => 'no-store, private'],
        );
    }
}
