<?php

namespace App\Services\Payments\Engine;

use App\Enums\Payments\PaymentChannel;
use Illuminate\Http\Request;

/**
 * Where the customer of this request stands. An app says which one it is in `X-Platform`; one that says nothing is counted as Android. A client can only
 * narrow by it what it is offered: no channel opens what another one refuses.
 */
final class ChannelOfTheRequest
{
    private const HEADER = 'X-Platform';

    public static function of(Request $request): PaymentChannel
    {
        $isAnApp = $request->is('api/*') || $request->input('payment_request_from') === 'app';
        if (!$isAnApp) {
            return PaymentChannel::WEB;
        }

        return strtolower(trim((string) $request->header(self::HEADER))) === PaymentChannel::IOS->value ? PaymentChannel::IOS : PaymentChannel::ANDROID;
    }

    /** Null where nobody is served: a command, a queue. A rule that names a channel then acts nowhere. */
    public static function value(): ?string
    {
        return app()->runningInConsole() && !app()->runningUnitTests() ? null : self::of(request: request())->value;
    }
}
