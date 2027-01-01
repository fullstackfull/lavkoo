<?php

namespace App\Services\Payments\Engine\Routing;

use App\Enums\Payments\GatewayStanding;
use App\Enums\Payments\PaymentMethodKind;
use App\Services\Payments\Engine\Contracts\DescribesGateways;
use App\Services\Payments\Engine\Data\GatewayDescription;

/**
 * The ways to pay that are no gateway: cash, the wallet and a transfer by hand. They are described so that the panel orders, names and hides them with the
 * others. They have no account, and no attempt is ever opened for one.
 */
final class TheShopsOwnWays implements DescribesGateways
{
    /** What the checkout calls each of them, by what the customer pays with. */
    public const KEYS = [
        PaymentMethodKind::CASH_ON_DELIVERY->value => 'cash_on_delivery',
        PaymentMethodKind::SHOP_WALLET->value => 'wallet',
        PaymentMethodKind::MANUAL_TRANSFER->value => 'offline_payment',
    ];

    public function gateways(): iterable
    {
        foreach (self::KEYS as $kind => $key) {
            $kind = PaymentMethodKind::from($kind);

            yield new GatewayDescription(
                key: $key,
                words: $key,
                standing: $kind === PaymentMethodKind::SHOP_WALLET ? GatewayStanding::INTERNAL : GatewayStanding::MANUAL,
                methods: [$kind],
            );
        }
    }

    /** Null for a gateway. */
    public static function kindOf(?GatewayDescription $way): ?PaymentMethodKind
    {
        return $way !== null && in_array($way->standing, [GatewayStanding::MANUAL, GatewayStanding::INTERNAL], true)
            ? array_values(array_filter($way->methods, static fn (PaymentMethodKind $kind): bool => isset(self::KEYS[$kind->value])))[0] ?? null
            : null;
    }
}
