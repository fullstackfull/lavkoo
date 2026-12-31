<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\Seo\PublishedSitemap;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class SitemapController extends Controller
{
    public function __construct(
        private readonly PublishedSitemap $published,
    ) {
    }

    /** @param string $market what stands behind the word in the name of the map of another market, its line included */
    public function __invoke(string $market = ''): BinaryFileResponse
    {
        $path = $this->published->newest(name: "sitemap{$market}.xml");
        abort_if($path === null, 404);

        return response()->file($path, ['Content-Type' => 'application/xml; charset=UTF-8', 'Cache-Control' => 'public, max-age=3600']);
    }
}
