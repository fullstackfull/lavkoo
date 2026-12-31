<?php

namespace App\Jobs;

use App\Jobs\Concerns\CarriesItsStorefront;
use App\Models\ProductWork;
use App\Services\Catalog\Works\ProductWorks;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Goes on with a work on many products for a minute, and leaves the rest to the next of its kind so no worker is held by one long sheet. */
class GoOnWithAProductWork implements ShouldQueue
{
    use CarriesItsStorefront, Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 170;

    public function __construct(private readonly int $workId)
    {
        $this->carryTheCurrentStorefront();
    }

    public function handle(ProductWorks $works): void
    {
        $work = ProductWork::find($this->workId);
        if ($work && $works->goOn(work: $work, seconds: 60)->isOpen()) {
            self::dispatch($this->workId)->delay(now()->addSeconds(2));
        }
    }
}
