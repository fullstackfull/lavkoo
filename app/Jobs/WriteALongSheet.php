<?php

namespace App\Jobs;

use App\Services\Documents\LongSheets;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Writes one long list of a panel. It carries the number of the sheet and nothing of what stands in it. */
final class WriteALongSheet implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $timeout = 1800;

    public int $tries = 1;

    public function __construct(public readonly int $sheetId)
    {
    }

    public function handle(LongSheets $sheets): void
    {
        $sheets->write(id: $this->sheetId);
    }
}
