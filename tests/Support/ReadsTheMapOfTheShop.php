<?php

namespace Tests\Support;

use App\Services\Seo\PlatformSitemap;
use Illuminate\Support\Facades\Artisan;
use Spatie\Sitemap\Sitemap;
use Spatie\Sitemap\SitemapGenerator;

trait ReadsTheMapOfTheShop
{
    /** The map the panel writes, without the walk through the pages of the shop. */
    private function mapOfTheShop(): string
    {
        $this->nobodyWalks();
        $file = storage_path('app/public/sitemap/' . app(PlatformSitemap::class)->write(isPublished: false));
        $map = (string) file_get_contents($file);
        unlink($file);

        return $map;
    }

    private function nobodyWalks(): void
    {
        Artisan::shouldReceive('call')->with('file:permission');
        $this->app->bind(SitemapGenerator::class, fn () => new class extends SitemapGenerator {
            public function __construct()
            {
            }

            public function setUrl(string $urlToBeCrawled): static
            {
                return $this;
            }

            public function getSitemap(): Sitemap
            {
                return new Sitemap();
            }
        });
    }
}
