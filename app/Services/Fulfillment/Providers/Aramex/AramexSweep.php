<?php

namespace App\Services\Fulfillment\Providers\Aramex;

use App\Models\DirectParcel;
use App\Services\Fulfillment\Exceptions\ProviderUnavailableException;
use App\Services\Fulfillment\FulfillmentRecovery;
use App\Services\Fulfillment\Providers\Direct\DirectParcels;
use App\Services\Fulfillment\Providers\Direct\DirectRefusal;
use App\Services\Fulfillment\Providers\Direct\DirectSchema;

/** Aramex sends no notices, so where its parcels are is asked. Until a parcel is made for a direct carrier the database is not asked once. */
class AramexSweep
{
    private const AT_ONCE = 50;

    public function __construct(private readonly FulfillmentRecovery $recovery, private readonly AramexReturns $returns)
    {
    }

    /** @return int how many parcels were asked about */
    public function run(): int
    {
        if (!config('fulfillment.enabled') || !DirectParcels::wereEverMade() || !DirectSchema::ready()) {
            return 0;
        }

        return $this->recovery->pollCarrier(AramexAccount::identity(), self::AT_ONCE) + $this->followReturns();
    }

    private function followReturns(): int
    {
        return DirectParcel::where('provider', AramexAccount::CODE)->where('direction', DirectParcel::RETURN)->whereIn('booking_state', [DirectParcel::MADE, DirectParcel::ASKED])
            ->where('updated_at', '<', now()->subMinutes(30))->where('created_at', '>', now()->subDays(60))->orderBy('updated_at')->limit(self::AT_ONCE)->get()
            ->each(function (DirectParcel $return): void {
                try {
                    $this->returns->refresh($return);
                } catch (ProviderUnavailableException|DirectRefusal) {
                    // An account that is shut stops its own returns only.
                }
                $return->touch();
            })->count();
    }
}
