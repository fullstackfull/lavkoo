<?php

namespace App\Services\Http;

use Brian2694\Toastr\Facades\Toastr;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * What the person who asked is told when a service outside the platform (a map, a one-time code, a captcha, a licence) cannot be reached and
 * the code that asked it has no answer of its own for that.
 *
 * It was the error page of a crash. An app reads 503 and the usual list of errors; a form goes back to where it was sent from with a word;
 * a page that is only read has nowhere to go back to and stays the error page it was.
 */
final class OutsideServiceDidNotAnswer
{
    public function answer(Request $request): JsonResponse|RedirectResponse|null
    {
        $message = translate('something_went_wrong');

        if ($request->is('api/*') || $request->expectsJson()) {
            return response()->json([
                'status' => 'error',
                'message' => $message,
                'errors' => [['code' => 'service_unavailable', 'message' => $message]],
            ], JsonResponse::HTTP_SERVICE_UNAVAILABLE);
        }

        if ($request->isMethodSafe()) {
            return null;
        }

        $request->routeIs('admin.*', 'vendor.*') ? ToastMagic::error($message) : Toastr::error($message);

        return back();
    }
}
