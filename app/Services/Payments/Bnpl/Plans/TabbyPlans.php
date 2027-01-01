<?php

namespace App\Services\Payments\Bnpl\Plans;

use App\Enums\Bnpl\WidgetMount;
use App\Services\Payments\Bnpl\Providers\TabbyProvider;
use App\Services\Payments\Bnpl\Providers\TabbyRegion;

/**
 * Tabby's own promotion, from the platform its merchant is on (docs.tabby.ai/pay-in-4-custom-integration/on-site-messaging, read 2027-01-01).
 *
 * The plan is Tabby's to draw: in Saudi Arabia its four payments come to more than the price, so a price divided by four would be wrong there.
 */
final class TabbyPlans implements GivesPlans
{
    /** Two, in both currencies it documents. */
    private const PLACES = 2;

    public function gateway(): string
    {
        return TabbyProvider::GATEWAY;
    }

    public function asksTheProvider(): bool
    {
        return false;
    }

    public function under(PriceShown $price): ?ProviderWidget
    {
        $region = TabbyRegion::tryFrom((string) $price->account->region);
        $publicKey = $price->account->secret('public_key');
        $merchantCode = $price->merchantCode ?? $price->account->secret('merchant_id');
        $amount = $price->amountWith(places: self::PLACES);

        if ($region === null || blank($publicKey) || blank($merchantCode) || $amount === null || $price->currency !== $region->currency()) {
            return null;
        }

        $language = $price->arabicOrEnglish();

        return new ProviderWidget(
            gateway: $this->gateway(),
            mount: WidgetMount::CONSTRUCTOR,
            script: $region->checkout() . 'tabby-promo.js',
            name: 'TabbyPromo',
            inputs: [
                'currency' => $price->currency,
                'price' => $amount,
                'lang' => $language,
                'source' => $price->place,
                'publicKey' => $publicKey,
                'merchantCode' => $merchantCode,
            ],
            learnMore: $region->checkout() . "promos/product-page/installments/{$language}/?" . http_build_query([
                'price' => $amount,
                'currency' => $price->currency,
                'merchant_code' => $merchantCode,
                'public_key' => $publicKey,
            ]),
        );
    }
}
