<?php

namespace App\Services\Fulfillment\OwnGoods;

use App\Enums\Fulfillment\HoldReason;
use App\Models\CarrierParcel;
use App\Models\CarrierParcelStep;
use App\Models\Order;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\Decision\Accounts\VerifiedForCash;
use App\Services\Fulfillment\Exceptions\ProviderUnavailableException;
use App\Services\Fulfillment\Providers\Oto\OtoAccounts;
use App\Services\Fulfillment\ShipmentAccounts;
use App\Services\Fulfillment\Support\ProviderConfig;
use Illuminate\Support\Collection;

/**
 * May the cash of one order be collected at the door more than once? Only under accounts somebody verified for it, and with several companies only where the
 * shop allows that at all. Parcels that all go through OTO keep the rule they have: the platform itself collects, whoever drives.
 */
class CashInSeveralParcels
{
    public function __construct(private readonly UnitsOfAnOrder $units, private readonly ShipmentAccounts $accounts, private readonly VerifiedForCash $verified)
    {
    }

    /** @param string|null $service of the parcel that is not made yet @return string|null a reason of {@see HoldReason}, null where the cash may be collected so */
    public function refusal(Order $order, ProviderConfig $account, float $cash, ?ProviderFulfillment $shipment = null, bool $leavesGoodsBehind = false, ?string $service = null): ?string
    {
        if ($cash <= 0) {
            return null;
        }
        $others = $this->othersThatCollect($order, $shipment);
        $companies = $others->pluck('provider')->push($account->provider->code())->unique();
        if (($others->isEmpty() && !$leavesGoodsBehind) || $companies->all() === [OtoAccounts::CODE]) {
            return null;
        }
        $isAllowed = $this->verified->isVerified($account, $shipment === null ? $service : self::serviceOf($shipment))
            && ($companies->count() === 1 || config('fulfillment.cod.allow_mixed', false))
            && $others->every($this->isVerified(...));

        return $isAllowed ? null : HoldReason::MIXED_COD_BLOCKED;
    }

    /** @return Collection<int, ProviderFulfillment> */
    private function othersThatCollect(Order $order, ?ProviderFulfillment $shipment): Collection
    {
        $ids = $this->units->inParcels((int) $order->id)->pluck('provider_fulfillment_id')->unique()->reject(static fn (int $id): bool => $id === $shipment?->id);

        return ProviderFulfillment::query()->whereIn('id', $ids)->where('cod_amount', '>', 0)
            ->orWhereIn('id', CarrierParcelStep::thatCollect((int) $order->id)->pluck('provider_fulfillment_id'))->get();
    }

    private function isVerified(ProviderFulfillment $parcel): bool
    {
        $carrier = $parcel->providerIdentity();
        try {
            return $carrier !== null && $this->verified->isVerified($this->accounts->toSend(shipment: $parcel, provider: $carrier), self::serviceOf($parcel));
        } catch (ProviderUnavailableException) {
            return false;
        }
    }

    private static function serviceOf(ProviderFulfillment $parcel): ?string
    {
        return CarrierParcelSchema::ready() ? CarrierParcel::where('provider_fulfillment_id', $parcel->id)->value('service') : null;
    }
}
