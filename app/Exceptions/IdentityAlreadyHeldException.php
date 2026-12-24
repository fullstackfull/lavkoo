<?php

namespace App\Exceptions;

use App\Rules\OneAccountPerPhone;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Contracts\Debug\ShouldntReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * An e-mail address or a phone number was about to be stored on a second customer account (A2-01, A2-06).
 *
 * Every form asks before it writes and refuses in its own words. This is what stops the write that got past the form: two requests at one
 * moment, or a path that never asked. It travels out of the transaction the account is written in, so nothing of the account is kept.
 *
 * The answer says that the identity is registered, which is what those paths already say, and never whose it is. `holderId` is for the code
 * that files a paid order under the account that is there.
 */
class IdentityAlreadyHeldException extends RuntimeException implements ShouldntReport
{
    public function __construct(public readonly string $kind, public readonly int $holderId)
    {
        parent::__construct("Another customer account already holds this {$kind}.");
    }

    public function render(Request $request): JsonResponse|RedirectResponse
    {
        $message = OneAccountPerPhone::alreadyRegistered();

        if ($request->is('api/*') || $request->expectsJson()) {
            $error = ['code' => $this->kind, 'error_code' => $this->kind, 'message' => $message];

            return response()->json(['errors' => [$error], 'message' => $message], $request->is('api/*') ? 403 : 422);
        }

        Toastr::error($message);

        return back()->withInput($request->except(['password', 'con_password', 'confirm_password', 'password_confirmation']));
    }
}
