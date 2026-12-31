<?php

namespace App\Console\Commands;

use App\Models\CustomerMessage;
use App\Services\CustomerMessages\MessageOutbox;
use App\Services\CustomerMessages\OrdersToReview;
use App\Services\CustomerMessages\PriceDrops;
use App\Services\CustomerMessages\StockCameBack;
use Illuminate\Console\Command;

/** Finds what is worth telling customers and no single event says: a price that fell, an order that has been home for some days, a shelf that was filled behind everybody's back. */
class GatherCustomerMessages extends Command
{
    /** What was not said, and why, is kept this long for whoever asks. */
    private const DAYS_UNSENT_ARE_KEPT = 90;

    protected $signature = 'customer-messages:gather';
    protected $description = 'Puts down the messages to customers that no single event raises';

    public function handle(StockCameBack $stock, PriceDrops $prices, OrdersToReview $orders): int
    {
        $stock->sweep();

        if (MessageOutbox::isReady()) {
            $this->info("price drops: {$prices->gather()}, invitations to review: {$orders->gather()}");
            CustomerMessage::query()
                ->whereIn('status', [CustomerMessage::HELD, CustomerMessage::FAILED])
                ->where('created_at', '<', now()->subDays(self::DAYS_UNSENT_ARE_KEPT))
                ->delete();
        }

        return self::SUCCESS;
    }
}
