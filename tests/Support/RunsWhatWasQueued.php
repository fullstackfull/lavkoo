<?php

namespace Tests\Support;

use Illuminate\Pipeline\Pipeline;
use Illuminate\Support\Facades\Queue;

/** A worker, for a test whose queue is faked: a job that was queued is run through its own middleware, which is where it binds its market and takes its locks. */
trait RunsWhatWasQueued
{
    /** @param class-string $jobClass */
    protected function aWorkerRuns(string $jobClass): void
    {
        $queued = Queue::pushed($jobClass);
        $this->assertNotEmpty($queued, "no {$jobClass} was queued");

        foreach ($queued as $job) {
            app(Pipeline::class)->send($job)->through($job->middleware())->then(static fn (object $job): mixed => app()->call([$job, 'handle']));
        }
    }
}
