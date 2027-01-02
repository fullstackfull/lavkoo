<?php

namespace App\Jobs\Fulfillment;

use App\Jobs\Concerns\CarriesItsStorefront;
use App\Jobs\Concerns\MarketOfTheWork;
use App\Models\OtoNotification;
use App\Models\OtoParcel;
use App\Services\Fulfillment\Providers\Oto\OtoNotifications;
use App\Services\Fulfillment\Providers\Oto\OtoSchema;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Works on one message of OTO after OTO had its answer. What fails here stays open, and the sweep takes it up again. */
class WorkOnOtoNotification implements ShouldQueue
{
    use CarriesItsStorefront, Dispatchable, InteractsWithQueue, KeepsPersonalDataOutOfFailures, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 90;

    public function __construct(public readonly int $notificationId)
    {
        $this->carryTheCurrentStorefront();
    }

    public function handle(OtoNotifications $notifications): void
    {
        $this->withoutPersonalDataInFailures(fn () => $notifications->work($this->notificationId));
    }

    /** The market of the order the parcel belongs to: OTO's call is served across every country and can say nothing about it. */
    protected function storefrontToServe(): ?string
    {
        $row = OtoSchema::ready() ? OtoNotification::find($this->notificationId, ['oto_account_id', 'order_reference']) : null;
        $shipmentId = $row === null ? null : OtoParcel::where('oto_account_id', $row->oto_account_id)->where('order_number', $row->order_reference)->value('provider_fulfillment_id');

        return ($shipmentId === null ? null : MarketOfTheWork::ofFulfillment(fulfillmentId: $shipmentId)) ?? $this->storefrontCountry;
    }
}
