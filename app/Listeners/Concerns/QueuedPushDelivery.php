<?php

namespace App\Listeners\Concerns;

/**
 * A push is tried once by the queue: it carries no name of its own there, so a second run would tell one phone twice. The retry that is counted
 * and written down is the channel's ({@see \App\Services\Notification\SendsWithinABudget}).
 */
trait QueuedPushDelivery
{
    public int $tries = 1;

    public int $timeout = 60;
}
