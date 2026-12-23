<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class CashCollectEvent
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /**
     * @param string|null $currencyCode the currency handed over, or null for the platform's own money
     */
    public function __construct(
        public string $key,
        public string $type,
        public string $lang,
        public float $amount,
        public string $fcmToken,
        public ?string $currencyCode = null,
    ) {
        //
    }

    /**
     * Get the channels the event should broadcast on.
     *
     * @return array<int, Channel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('channel-name'),
        ];
    }
}
