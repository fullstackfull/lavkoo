<?php

namespace App\Jobs;

use App\Services\Privacy\CopyOfACustomersData;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Writes the copy of their own data one customer asked for. It carries the number of the account and nothing of the person. */
final class WriteACopyOfACustomersData implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $timeout = 80;

    public int $tries = 2;

    public function __construct(public readonly int $customerId)
    {
    }

    public function handle(CopyOfACustomersData $copy): void
    {
        $copy->write(customerId: $this->customerId);
    }

    /** What failed may be asked for again. */
    public function failed(): void
    {
        app(CopyOfACustomersData::class)->isNoLongerWritten(customerId: $this->customerId);
    }
}
