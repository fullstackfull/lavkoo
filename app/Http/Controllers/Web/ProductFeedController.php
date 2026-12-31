<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\Advertising\ProductFeed;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ProductFeedController extends Controller
{
    public function __invoke(string $name, ProductFeed $feed): BinaryFileResponse
    {
        $path = $feed->pathOf(name: $name);
        abort_if($path === null, 404);

        return response()->file($path, ['Content-Type' => 'application/xml; charset=UTF-8', 'Cache-Control' => 'public, max-age=900', 'X-Robots-Tag' => 'noindex']);
    }
}
