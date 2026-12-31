<?php

namespace App\Console\Commands;

use App\Services\Seo\PlatformSitemap;
use Illuminate\Console\Command;

/** Writes the map search engines read, so that it holds the products and pages of today without anybody pressing a button. */
class WriteSitemapOfTheDay extends Command
{
    protected $signature = 'sitemap:write';

    protected $description = 'Write the sitemap search engines read, unless the published one was uploaded by hand';

    public function handle(PlatformSitemap $sitemap): int
    {
        $kept = $sitemap->writeOfTheDay();
        $kept === null ? $this->info('The sitemap is written.') : $this->warn($kept);

        return self::SUCCESS;
    }
}
