<?php

namespace App\Jobs;

use App\Jobs\Concerns\RemembersTheStaffWhoDispatchedIt;
use App\Services\Seo\PlatformSitemap;
use App\Services\Storefront\StorefrontUrl;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\URL;

/**
 * Writes the sitemap on the queue: it walks every page of the shop, which outlives a request.
 *
 * It covers every market and so carries none, and only an employee who may still act for all of them has it done. The address the shop was open at
 * travels with it, because a worker has no request to read one from.
 */
final class WritePlatformSitemap implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, RemembersTheStaffWhoDispatchedIt, SerializesModels;

    public int $timeout = 900;

    public int $tries = 1;

    /** Never a lock left behind by a worker that died while it walked. */
    public int $uniqueFor = 1800;

    public readonly string $address;

    public function __construct(public readonly bool $isPublished)
    {
        $this->address = app(StorefrontUrl::class)->root();
        $this->rememberTheStaffWhoDispatchedIt();
    }

    public function uniqueId(): string
    {
        return $this->isPublished ? 'published' : 'kept';
    }

    public function handle(PlatformSitemap $sitemap): void
    {
        if (!$this->theStaffScopeStillAllowsThis()) {
            return;
        }
        URL::useOrigin($this->address);
        try {
            $sitemap->write(isPublished: $this->isPublished);
        } finally {
            URL::useOrigin(null);
        }
    }
}
