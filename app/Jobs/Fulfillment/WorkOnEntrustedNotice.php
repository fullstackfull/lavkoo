<?php

namespace App\Jobs\Fulfillment;

use App\Jobs\Concerns\CarriesItsStorefront;
use App\Jobs\Concerns\MarketOfTheWork;
use App\Services\Fulfillment\Providers\Entrusted\EntrustedNotices;
use App\Services\Fulfillment\Providers\Entrusted\EntrustedSchema;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Asks a company about the parcel it sent a notice of, after it had its answer. What fails here stays open, and the sweep takes it up again. */
class WorkOnEntrustedNotice implements ShouldQueue
{
    use CarriesItsStorefront, Dispatchable, InteractsWithQueue, KeepsPersonalDataOutOfFailures, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 90;

    public function __construct(public readonly int $noticeId)
    {
        $this->carryTheCurrentStorefront();
    }

    public function handle(EntrustedNotices $notices): void
    {
        $this->withoutPersonalDataInFailures(fn () => $notices->work($this->noticeId));
    }

    /** The market of the order the parcel belongs to: the company's call is served across every country and can say nothing about it. */
    protected function storefrontToServe(): ?string
    {
        $shipmentId = EntrustedSchema::ready() ? app(EntrustedNotices::class)->shipmentOf($this->noticeId) : null;

        return ($shipmentId === null ? null : MarketOfTheWork::ofFulfillment(fulfillmentId: $shipmentId)) ?? $this->storefrontCountry;
    }
}
