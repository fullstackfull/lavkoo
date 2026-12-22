<?php

namespace Tests\Support;

use App\Jobs\Fulfillment\ProcessProviderEvent;

/**
 * The second half of a provider's webhook, for a test whose queue is faked: the request stores the event and queues the job that applies it, and a worker
 * runs that job through the job's own middleware. Stands on {@see \Tests\Feature\Fulfillment\TorodTestCase}, whose provider has this address.
 */
trait RunsTheProviderEventsAWorkerWouldRun
{
    use RunsWhatWasQueued;

    protected const PROVIDER_WEBHOOK = '/api/fulfillment-webhooks/torod-point/hook-secret-abcdef/lastmile';

    protected function aWorkerRunsWhatTheWebhookQueued(): void
    {
        $this->aWorkerRuns(ProcessProviderEvent::class);
    }
}
