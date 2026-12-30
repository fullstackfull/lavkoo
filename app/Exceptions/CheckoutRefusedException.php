<?php

namespace App\Exceptions;

use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Contracts\Debug\ShouldntReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * An order, a payment or a coupon refused at the door, before anything is read or written on its behalf.
 *
 * The app is answered in the shape it shows (`message`, and an `errors` list with the same words); a page that asked without leaving is answered the
 * `status` 0 its scripts read; a form is sent back with the words. It is never a 401: the installed app signs its customer out on one.
 */
class CheckoutRefusedException extends RuntimeException implements ShouldntReport
{
    public function __construct(string $message, public readonly string $reason, public readonly int $status = 403, public readonly ?int $retryAfter = null)
    {
        parent::__construct($message);
    }

    public function render(Request $request): JsonResponse|RedirectResponse
    {
        $message = $this->getMessage();
        $isTheApp = $request->is('api/*') || $request['payment_request_from'] === 'app';

        if (!$isTheApp && $request->ajax()) {
            return response()->json(['status' => 0, 'message' => $message, 'messages' => [$message]]);
        }

        if ($isTheApp || $request->expectsJson()) {
            return response()->json(
                data: ['code' => $this->reason, 'message' => $message, 'errors' => [['code' => $this->reason, 'message' => $message]]],
                status: $this->status,
                headers: $this->retryAfter === null ? [] : ['Retry-After' => $this->retryAfter],
            );
        }

        Toastr::error($message);

        return back()->with('error', $message);
    }
}
