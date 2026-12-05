<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * A payment start for a gateway whose support for the market being served has not been CONFIRMED (D2-05).
 *
 * The sibling {@see StorefrontPaymentNotSupportedException} refuses a gateway that cannot take the storefront's
 * CURRENCY -- a fact about the gateway, readable from its own declared list. This one refuses a gateway nobody has
 * confirmed with the provider for this market, which is a fact about a merchant account and is readable from
 * nowhere but the record somebody wrote down ({@see \App\Services\Payments\GatewayCapabilityRegistry}). The two are
 * different refusals and carry different codes, because an operator reading a log has to know which of the two
 * records to go and fix: a gateway's currency list, or a provider confirmation that was never obtained.
 *
 * It refuses only the START of a payment. A payment already started, its callbacks, its settlement and its refund
 * are untouched: money that has moved is not un-moved by a register.
 */
class GatewayNotConfirmedForMarketException extends RuntimeException
{
    public function __construct(
        public readonly string $gateway,
        public readonly string $country,
        public readonly string $currencyCode,
        public readonly string $refusal,
    ) {
        parent::__construct("Gateway [{$gateway}] is not confirmed for market [{$country}] in [{$currencyCode}]: {$refusal}.");
    }

    public function render(Request $request): JsonResponse|RedirectResponse
    {
        $message = translate('payment_method_not_confirmed_for_this_market');

        if ($request->expectsJson()) {
            return response()->json(['code' => 'gateway_not_confirmed_for_this_market', 'message' => $message], 422);
        }

        return back()->with('error', $message);
    }
}
