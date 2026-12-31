<?php

namespace App\Jobs;

use App\Jobs\Concerns\CarriesItsStorefront;
use App\Listeners\Concerns\QueuedPushDelivery;
use App\Traits\PushNotificationTrait;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** One notice of the administration on its way to a handful of phones. */
class SendPushToDevices implements ShouldQueue
{
    use CarriesItsStorefront, Dispatchable, InteractsWithQueue, PushNotificationTrait, Queueable, QueuedPushDelivery;

    /** As many as are told within the time of one run when the push service answers none of them. */
    private const PHONES_OF_ONE_RUN = 40;

    /**
     * @param list<string> $tokens
     * @param array<string, mixed> $data
     */
    public function __construct(private readonly array $tokens, private readonly array $data)
    {
        $this->carryTheCurrentStorefront();
    }

    /**
     * @param list<string|null> $tokens
     * @param array<string, mixed> $data
     */
    public static function tell(array $tokens, array $data): void
    {
        foreach (array_chunk(array_values(array_unique(array_filter($tokens))), self::PHONES_OF_ONE_RUN) as $some) {
            self::dispatch(tokens: $some, data: $data)->afterCommit();
        }
    }

    public function handle(): void
    {
        $this->sendPushNotificationToMultipleDevices(tokens: $this->tokens, data: $this->data);
    }
}
