<?php

namespace App\Services\Payments\Panel;

use App\Services\Payments\Engine\Contracts\SettlementProfiles;
use App\Services\Payments\Engine\Data\PaymentContext;
use App\Services\Payments\Engine\Data\RoutingOffer;
use App\Services\Payments\Panel\Contracts\PaymentSettings;
use App\Services\Payments\Panel\Data\PreviewedPayment;
use App\Services\Payments\Panel\Data\SettingsContent;

/** Shows what a payment would be offered by some settings. It calls no provider and starts nothing. */
final class PreviewOfPaying
{
    private const NOT_KNOWN = ['fee' => null, 'net' => null, 'currency' => null];

    public function __construct(private readonly PaymentSettings $settings)
    {
    }

    public function of(SettingsContent $content, PaymentContext $context): PreviewedPayment
    {
        $decision = $this->settings->decideEach(content: $content, contexts: [$context])[0];
        $costs = [];
        foreach ($decision->offers as $offer) {
            $costs[$offer->gateway] = $this->costOf(offer: $offer, context: $context);
        }

        return new PreviewedPayment(context: $context, decision: $decision, costs: $costs);
    }

    /** @return array{fee: ?string, net: ?string, currency: ?string} */
    private function costOf(RoutingOffer $offer, PaymentContext $context): array
    {
        return $offer->assignmentId !== null && $context->amount !== null && app()->bound(SettlementProfiles::class)
            ? app(SettlementProfiles::class)->estimate(assignmentId: $offer->assignmentId, context: $context) + self::NOT_KNOWN
            : self::NOT_KNOWN;
    }
}
