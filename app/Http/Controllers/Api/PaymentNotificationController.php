<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Payments\Gateways\Notifications\Delivery;
use App\Services\Payments\Gateways\Notifications\NotificationsDoor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

/** POST /api/payments/notifications/{gateway}/{account}: the address of one account of one company at one provider. Every refusal is the same flat 401. */
class PaymentNotificationController extends Controller
{
    public function __construct(private readonly NotificationsDoor $door)
    {
    }

    public function receive(Request $request, string $gateway, string $account): JsonResponse
    {
        try {
            $delivery = $this->door->receive(gateway: $gateway, token: $account, delivery: $request);
        } catch (Throwable $failure) {
            Log::error('payments.notification_not_kept', ['gateway' => $gateway, 'exception' => $failure::class]);

            return response()->json(['success' => false], 500);
        }
        if ($delivery === Delivery::REFUSED) {
            Log::warning('payments.notification_refused', ['gateway' => $gateway]);
        }

        return response()->json(['success' => $delivery->httpStatus() === 200], $delivery->httpStatus());
    }
}
