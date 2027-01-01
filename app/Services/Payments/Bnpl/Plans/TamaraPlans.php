<?php

namespace App\Services\Payments\Bnpl\Plans;

use App\Enums\Bnpl\WidgetMount;
use App\Services\Payments\Bnpl\Providers\TamaraCountry;
use App\Services\Payments\Bnpl\Providers\TamaraProvider;

/**
 * Tamara's own summary widget, of the environment of the account (docs.tamara.co, "Tamara Summary widget", read 2027-01-01).
 *
 * It is told a country and no currency, and counts in the money of that country. So it is shown only for a price in that money.
 */
final class TamaraPlans implements GivesPlans
{
    private const LIVE = 'https://cdn.tamara.co/widget-v2/';

    private const SANDBOX = 'https://cdn-sandbox.tamara.co/widget-v2/';

    /** One line with the logo and "learn more", the kind Tamara shows for a product and for a cart. */
    private const INLINE_TYPE = '2';

    public function gateway(): string
    {
        return TamaraProvider::GATEWAY;
    }

    public function asksTheProvider(): bool
    {
        return false;
    }

    public function under(PriceShown $price): ?ProviderWidget
    {
        $country = TamaraCountry::tryFrom(strtoupper($price->orderCountry));
        $publicKey = $price->account->secret('public_key');
        $amount = $country === null ? null : $price->amountWith(places: $country->places());

        if ($country === null || blank($publicKey) || $amount === null || $price->currency !== $country->currency()) {
            return null;
        }

        $host = $price->account->isTest() ? self::SANDBOX : self::LIVE;
        $language = $price->arabicOrEnglish();

        return new ProviderWidget(
            gateway: $this->gateway(),
            mount: WidgetMount::ELEMENT,
            script: $host . 'tamara-widget.js',
            name: 'tamara-widget',
            inputs: ['type' => 'tamara-summary', 'amount' => $amount, 'inline-type' => self::INLINE_TYPE],
            configName: 'tamaraWidgetConfig',
            config: ['lang' => $language, 'country' => $country->value, 'publicKey' => $publicKey],
            learnMore: $host . 'tamara-widget.html?' . http_build_query([
                'lang' => $language,
                'public_key' => $publicKey,
                'country' => $country->value,
                'amount' => $amount,
                'inline_type' => self::INLINE_TYPE,
            ]),
        );
    }
}
