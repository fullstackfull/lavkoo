<?php

namespace App\Console\Commands;

use App\Services\CustomerMessages\CustomerMessenger;
use App\Services\CustomerMessages\GroupMessages;
use Illuminate\Console\Command;

class SendCustomerMessages extends Command
{
    protected $signature = 'customer-messages:send {--limit=300 : how many messages one run takes on}';
    protected $description = 'Sends the messages to customers that are waiting, each over the one channel that reaches its reader';

    public function handle(CustomerMessenger $messenger, GroupMessages $groups): int
    {
        $groups->gatherThoseThatAreDue();
        $done = $messenger->sendWaiting(limit: max(1, (int) $this->option('limit')));
        $this->info("sent {$done['sent']}, held back {$done['held']}, failed {$done['failed']}, later {$done['later']}");

        return self::SUCCESS;
    }
}
