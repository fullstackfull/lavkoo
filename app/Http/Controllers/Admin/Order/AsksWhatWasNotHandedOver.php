<?php

namespace App\Http\Controllers\Admin\Order;

use App\Services\Refund\MaySendBack;
use Illuminate\Http\RedirectResponse;

/** Back to the form of a refund with what was typed, and with the records a person has to say something about where there are any. */
trait AsksWhatWasNotHandedOver
{
    private function asksAgain(MaySendBack $judged): RedirectResponse
    {
        $shown = $judged->toShow();

        return $shown['records'] === [] || !$judged->isCorrectable() ? back() : back()->withInput()->with(MaySendBack::SHOWN, $shown);
    }
}
