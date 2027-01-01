<?php

namespace App\Exceptions;

use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** The apps are answered with a code and the customer's words; a page is gone back to with them. */
trait AnswersAPaymentThatDidNotStart
{
    private function answer(Request $request, string $code, int $status): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson() || $request->is('api/*') || $request['payment_request_from'] === 'app') {
            return response()->json(['code' => $code, 'message' => $this->getMessage()], $status);
        }
        Toastr::error($this->getMessage());

        return back()->with('error', $this->getMessage());
    }
}
