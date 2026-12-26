<?php

namespace App\Traits;

use App\Services\Storefront\StorefrontPathPrefix;
use Illuminate\Http\RedirectResponse;

trait LeavesAMissingPage
{
    /** Back to where the visitor was, or home when that is the same page in another market: `back()` would then ask for it again for ever, or undo the market just chosen. */
    private function leaveTheMissingPage(): RedirectResponse
    {
        $paths = app(StorefrontPathPrefix::class);
        $pathOf = static fn (string $url): string => trim($paths->withoutAnyPrefix(path: trim((string) parse_url($url, PHP_URL_PATH), '/')), '/');

        return $pathOf(url()->previous()) === $pathOf(request()->fullUrl()) ? redirect()->route('home') : back();
    }
}
