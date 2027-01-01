<?php

namespace App\Services\Fulfillment\Providers\Direct;

use App\Enums\Fulfillment\CarrierOperation;
use App\Enums\Fulfillment\FulfillmentStatus;
use App\Models\DirectErrand;
use App\Models\DirectParcel;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\Decision\Accounts\CarrierAccountBook;
use App\Services\Fulfillment\Exceptions\ProviderUnavailableException;
use App\Services\Fulfillment\FulfillmentRecovery;
use App\Services\Fulfillment\ShipmentTracker;
use App\Services\Fulfillment\Support\ProviderConfig;

/** What nobody told us is asked for: notices not worked on yet, parcels nothing was heard of, errands on their way. A shop without such an account asks nothing. */
class DirectSweep
{
    private const AT_ONCE = 50;
    private const MINUTES_BETWEEN = 30;
    private const ON_ITS_WAY = [
        FulfillmentStatus::Submitted, FulfillmentStatus::Processing, FulfillmentStatus::InTransit, FulfillmentStatus::OutForDelivery,
        FulfillmentStatus::DeliveryPostponed, FulfillmentStatus::DeliveryFailed, FulfillmentStatus::PartiallyDelivered, FulfillmentStatus::NeedsAttention,
    ];

    public function __construct(
        private readonly DirectCompanies $companies,
        private readonly DirectNotices $notices,
        private readonly DirectErrands $errands,
        private readonly DirectBooking $booking,
        private readonly FulfillmentRecovery $recovery,
        private readonly ShipmentTracker $tracker,
    ) {
    }

    /** @return int how many things were looked at */
    public function run(): int
    {
        if (!config('fulfillment.enabled') || !DirectCompanies::wereEverOpened() || !DirectSchema::ready()) {
            return 0;
        }
        $looked = $this->notices->workOnWaiting(self::AT_ONCE) + $this->followErrands();
        foreach (DirectCompanies::codes() as $code) {
            $ofMany = array_filter(DirectCompanies::servicesOf($code), static fn (DirectService $service): bool => is_subclass_of(config("fulfillment.providers.{$code}.desks.{$service->value}"), ReadsManyAtOnce::class));
            if ($ofMany === []) {
                $looked += $this->recovery->pollCarrier(DirectCompanies::identity($code), self::AT_ONCE);
                continue;
            }
            foreach (CarrierAccountBook::of($code)->accounts() as $account) {
                foreach ($ofMany as $service) {
                    $looked += $this->readMany($this->companies->accountOrRefuse((int) $account->accountId, $service));
                }
            }
        }

        return $looked;
    }

    private function readMany(ProviderConfig $account): int
    {
        $desk = $this->companies->desk($account);
        if (!$this->companies->isOpen($account, CarrierOperation::Track)) {
            return 0;
        }
        $open = DirectParcel::where('carrier_account_id', $account->accountId)->where('service', $account->string('service'))->where('state', DirectParcel::MADE)->whereIn('provider_fulfillment_id', ProviderFulfillment::query()->select('id')
            ->whereIn('status', array_column(self::ON_ITS_WAY, 'value'))
            ->where(static fn ($due) => $due->whereNull('last_synced_at')->orWhere('last_synced_at', '<', now()->subMinutes(self::MINUTES_BETWEEN))))
            ->orderBy('status_read_at')->orderBy('id')->limit($desk->mostAtOnce())->get();
        if ($open->isEmpty()) {
            return 0;
        }
        $asked = now();
        try {
            $seen = $desk->lookAtMany($open, $account);
        } catch (ProviderUnavailableException) {
            return 0;
        }
        if ($seen === []) {
            return 0;
        }
        foreach ($open as $parcel) {
            $facts = $seen[$parcel->provider_fulfillment_id] ?? null;
            ProviderFulfillment::whereKey($parcel->provider_fulfillment_id)->update(['last_synced_at' => now()]);
            if ($facts === null) {
                continue;
            }
            $this->booking->learn($parcel, $facts);
            $status = $desk->statusOf($facts->word);
            $status === null
                ? $this->tracker->noteUnmappedStatus($parcel->provider_fulfillment_id, $facts->word)
                : $this->tracker->applyProviderStatus($parcel->provider_fulfillment_id, $status, $asked, 'poll', $facts->word);
        }

        return $open->count();
    }

    private function followErrands(): int
    {
        return DirectErrand::whereIn('state', [DirectErrand::ASKED, DirectErrand::MADE])->where('updated_at', '<', now()->subMinutes(self::MINUTES_BETWEEN))
            ->where(static fn ($open) => $open->whereNull('status')->orWhereNotIn('status', [FulfillmentStatus::Delivered->value, FulfillmentStatus::Returned->value, FulfillmentStatus::Cancelled->value]))
            ->orderBy('updated_at')->limit(self::AT_ONCE)->get()->each(function (DirectErrand $errand): void {
                try {
                    $this->errands->refresh($errand);
                } catch (ProviderUnavailableException|DirectRefusal) {
                    // One account that is shut does not stop the others; the errand waits for the next round.
                }
                $errand->touch();
            })->count();
    }
}
