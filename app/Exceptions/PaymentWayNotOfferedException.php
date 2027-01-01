<?php

namespace App\Exceptions;

use App\Enums\Payments\ExclusionReason;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * The server decided again when the payment was to start, and the way the customer chose is not offered. The reason is for whoever may see accounts; the
 * customer reads only that it is not available. It is an InvalidArgumentException because every door of a payment answers one of those already.
 */
final class PaymentWayNotOfferedException extends InvalidArgumentException
{
    public const CODE = 'payment_way_not_offered';

    public function __construct(public readonly string $gateway, public readonly ?ExclusionReason $reason)
    {
        parent::__construct(translate('this_payment_method_is_not_available_for_this_order'));
    }

    public function render(Request $request): JsonResponse|RedirectResponse
    {
        return $request->expectsJson() || $request['payment_request_from'] === 'app'
            ? response()->json(['code' => self::CODE, 'message' => $this->getMessage()], 422)
            : back()->with('error', $this->getMessage());
    }
}
