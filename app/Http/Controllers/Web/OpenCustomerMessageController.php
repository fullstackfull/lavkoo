<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\CustomerMessage;
use App\Services\CustomerMessages\CustomerMessenger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Writes down that a message was opened and goes on to the page it is about. */
class OpenCustomerMessageController extends Controller
{
    public function __invoke(Request $request, int $message, CustomerMessenger $messenger): RedirectResponse|Response
    {
        $found = CustomerMessage::query()->find($message);
        $found?->opened_at === null && $found?->update(['opened_at' => now()]);

        // The app opens the page itself and only says that it did.
        if ($request->expectsJson()) {
            return response()->noContent();
        }

        return redirect()->away(($found === null ? null : $messenger->pageOf(message: $found)) ?? route('home'));
    }
}
