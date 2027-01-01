<?php

namespace App\Jobs;

use App\Enums\Geography\ListReading;
use App\Models\CarrierPlaceScope;
use App\Services\Geography\Matching\CarrierPlacesWork;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Goes on with the list of one scope for a while, and leaves the rest to the next of its kind so that no worker is held by a long list. */
class ReadThePlacesOfACarrier implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 600;

    public function __construct(private readonly int $scopeId)
    {
    }

    public function handle(CarrierPlacesWork $work): void
    {
        $scope = CarrierPlaceScope::query()->find($this->scopeId);
        // Without a worker a job runs inside the one that sends it, so the schedule goes on with the list instead.
        if ($scope !== null && $work->goOn($scope)?->verdict === ListReading::Reading->value && $this->job?->getConnectionName() !== 'sync') {
            self::dispatch($this->scopeId)->delay(now()->addSeconds(2));
        }
    }
}
