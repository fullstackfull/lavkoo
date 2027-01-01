<?php

namespace App\Http\Middleware;

use App\Services\Payments\Panel\PaymentPanelSwitch;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** The pages of the gateways work only where they are switched on and what they write to is installed; elsewhere the first of them says so. */
class ThePaymentPanelIsReady
{
    public function handle(Request $request, Closure $next): Response
    {
        return PaymentPanelSwitch::isReady() ? $next($request) : redirect()->route('admin.payments.gateways.index');
    }
}
