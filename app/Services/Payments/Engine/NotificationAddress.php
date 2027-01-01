<?php

namespace App\Services\Payments\Engine;

use App\Models\PaymentGatewayAccount;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Support\Facades\Route;

/**
 * Where the provider of an account says what became of a payment. The door belongs to the part "Gateways", which registers it under this name with the
 * parameters `gateway` and `account`, the unguessable word of the account. Empty until it does, and a connector then sends none.
 */
#[Singleton]
final class NotificationAddress
{
    public const ROUTE = 'payments.notify';

    public function of(PaymentGatewayAccount $account): string
    {
        return Route::has(self::ROUTE)
            ? route(self::ROUTE, ['gateway' => $account->gateway, 'account' => $account->webhook_path_token])
            : '';
    }
}
