<?php

namespace App\Exceptions;

use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * A payment that names no currency, refused before there is a payment (axis-d:811).
 *
 * An amount without a currency is not an amount of anything, and any currency put in its place would be a guess about somebody's money. A store arrives
 * here when the currency it prices in is a row that is gone or carries no code. Nothing has been written: no payment, no order, no charge.
 *
 * The website is told on the page the customer paid from. The app is answered 403 and never 401, which it reads as the end of the customer's session.
 */
class PaymentNamesNoCurrencyException extends RuntimeException
{
    /** The name every refusal of a payment for its currency carries, so that the app and the due payment of an order can tell it from the others. */
    public const CODE = 'payment-currency';

    public function __construct()
    {
        parent::__construct(translate('this_store_cannot_tell_which_currency_to_charge_this_payment_in'));
    }

    public function render(Request $request): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson() || $request['payment_request_from'] === 'app') {
            return response()->json(['message' => $this->getMessage(), 'errors' => [['code' => self::CODE, 'message' => $this->getMessage()]]], 403);
        }

        Toastr::error($this->getMessage());

        return back();
    }
}
