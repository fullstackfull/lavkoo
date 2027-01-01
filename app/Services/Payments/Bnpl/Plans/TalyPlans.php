<?php

namespace App\Services\Payments\Bnpl\Plans;

use App\Enums\Bnpl\WidgetMount;

/**
 * Taly's own widget (docs.taly.io/docs/taly-widget-on-site-messaging, read 2027-01-01). It carries no key. How many payments it draws has to be a plan the
 * merchant has, which Taly says and nobody here knows, so without that number on the account there is nothing to show.
 */
final class TalyPlans implements GivesPlans
{
    public const GATEWAY = 'taly';

    public const NUMBER_OF_PAYMENTS = 'number_of_payments';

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
        $payments = $price->account->secret(self::NUMBER_OF_PAYMENTS);
        $amount = $price->amountWith(places: self::PLACES);

        if (!in_array($payments, ['3', '4'], true) || $amount === null || $price->currency !== self::CURRENCY) {
            return null;
        }

        $language = $price->arabicOrEnglish();

        return new ProviderWidget(
            gateway: $this->gateway(),
            mount: WidgetMount::SCRIPT,
            script: 'https://widget.taly.io/assets/js/taly-widget.js',
            name: null,
            inputs: ['price' => $amount, 'installmenttype' => $payments, 'lang' => $language],
            learnMore: 'https://promo.taly.io/installment-widget?' . http_build_query(['price' => $amount, 'installmenttype' => $payments, 'lang' => $language]),
        );
    }
}
