<?php

namespace App\Services\Fulfillment\Providers\M5azn;

use App\Enums\Fulfillment\HoldReason;
use App\Enums\Fulfillment\PaymentMode;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\Data\PreflightResult;
use App\Services\Fulfillment\Decision\Accounts\DecisionRecords;
use App\Services\Fulfillment\Decision\Accounts\StandingOfAccounts;
use App\Services\Fulfillment\Decision\Data\Reason;
use App\Services\Fulfillment\Decision\Data\RoadAnswer;
use App\Services\Fulfillment\ProviderStorefrontCountry;
use App\Services\Fulfillment\Support\CurrencyCode;
use App\Services\Fulfillment\Support\DestinationCountry;
use App\Services\Fulfillment\Support\ProviderConfig;

/**
 * Whether a parcel may leave on the account it was placed under: the account goes on, its road is open, its goods may travel together, and cash is taken on
 * this road, for these goods, in the money the account collects.
 *
 * In a shop that never wrote an account down nothing is asked and nothing is refused here. The account that stood before answers by what the owner wrote
 * about it, and as it always did where nothing is written.
 */
final readonly class M5aznParcelRules
{
    public function __construct(private StandingOfAccounts $standing)
    {
    }

    public function whyItMayNotLeave(ProviderFulfillment $parcel, ProviderConfig $account): ?PreflightResult
    {
        if (!DecisionRecords::began()) {
            return null;
        }

        $standing = $this->standing->ofConfig($account);
        $stopped = $account->isFurther() ? $standing->whyItCannotBook() : [];
        if ($stopped !== []) {
            return PreflightResult::hold(HoldReason::PROVIDER_NOT_READY, self::inWords($stopped));
        }

        $supplies = $account->isFurther() ? M5aznSupply::ofParcel(parcel: $parcel, account: $account) : collect();
        if ($supplies->count() > 1) {
            return PreflightResult::hold(HoldReason::PROVIDER_NOT_READY, translate('m5azn_goods_of_two_supplies_go_in_parcels_of_their_own'));
        }

        $from = ProviderStorefrontCountry::ofAccount(country: $account->country, settings: $account->settings());
        $road = $standing->road(from: $from, to: DestinationCountry::deliveryOf($parcel->order_id) ?? $from, service: $supplies->first()?->value);
        if (!$road->isOpen) {
            return PreflightResult::hold(HoldReason::ROUTE_UNSUPPORTED, self::inWords($road->reasons));
        }
        if ($parcel->payment_mode !== PaymentMode::CashOnDelivery) {
            return null;
        }
        if (!$road->takesCash) {
            return PreflightResult::hold(HoldReason::ROUTE_UNSUPPORTED, self::inWords($road->cashReasons));
        }

        return $account->isFurther() ? $this->whyThisCashIsNotTaken($parcel, $supplies->first(), $road) : null;
    }

    private function whyThisCashIsNotTaken(ProviderFulfillment $parcel, ?M5aznSupply $supply, RoadAnswer $road): ?PreflightResult
    {
        return match (true) {
            $supply !== M5aznSupply::OwnStock => PreflightResult::hold(HoldReason::ROUTE_UNSUPPORTED, translate('m5azn_takes_no_cash_for_these_goods')),
            $road->cashCurrency === null, CurrencyCode::canonical($road->cashCurrency) !== CurrencyCode::canonical($parcel->currency) => PreflightResult::hold(HoldReason::CURRENCY_UNCONVERTIBLE, translate('m5azn_collects_cash_in_another_currency')),
            $road->mostCash !== null && (float) $parcel->cod_amount > (float) $road->mostCash => PreflightResult::hold(HoldReason::ROUTE_UNSUPPORTED, translate('m5azn_takes_less_cash_than_this_on_this_road')),
            default => null,
        };
    }

    /** @param list<Reason> $reasons */
    private static function inWords(array $reasons): string
    {
        return implode(' ', array_map(static fn (Reason $reason): string => $reason->text(), $reasons));
    }
}
