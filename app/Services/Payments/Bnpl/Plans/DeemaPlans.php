<?php

namespace App\Services\Payments\Bnpl\Plans;

use App\Enums\Bnpl\WidgetMount;

/** deema's own widget, which takes Kuwaiti dinars and nothing else (docs.deema.me/docs/deema-widget, read 2027-01-01). */
final class DeemaPlans implements GivesPlans
{
    public const GATEWAY = 'deema';

    private const LIVE = 'https://widget.deema.me';

    private const SANDBOX = 'https://sandbox-widget.deema.me';

    private const CURRENCY = 'KWD';

    private const PLACES = 3;

    public function gateway(): string
    {
        return self::GATEWAY;
    }

    public function asksTheProvider(): bool
    {
        return false;
    }

    public function under(PriceShown $price): ?ProviderWidget
    {
        $publicKey = $price->account->secret('public_key');
        $amount = $price->amountWith(places: self::PLACES);

        if (blank($publicKey) || $amount === null || $price->currency !== self::CURRENCY) {
            return null;
        }

        return new ProviderWidget(
            gateway: $this->gateway(),
            mount: WidgetMount::ELEMENT,
            script: $price->account->isTest() ? self::SANDBOX : self::LIVE,
            name: 'deema-widget',
            inputs: ['amount' => $amount, 'currency' => self::CURRENCY],
            configName: 'deemaWidgetConfiguration',
            config: ['publicKey' => $publicKey],
        );
    }
}
