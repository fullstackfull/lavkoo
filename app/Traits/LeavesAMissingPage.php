<?php

namespace App\Traits;

use App\Exceptions\PageOfTheShopIsMissing;
use App\Services\Storefront\StorefrontPathPrefix;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Http\RedirectResponse;

trait LeavesAMissingPage
{
    /**
     * The answer for a page of the shop that is not there: 404 with the page that says so. Whoever has just chosen another market on this very page is led
     * home instead, because the page is there in the market they came from.
     */
    private function answerForAMissingPage(string $word): RedirectResponse
    {
        if ($this->cameHereByChoosingAnotherMarket()) {
            return redirect()->route('home');
        }

        throw new PageOfTheShopIsMissing(word: $word);
    }

    /** Back to where the visitor was, or home when that is the same page in another market: `back()` would then ask for it again for ever, or undo the market just chosen. */
    private function leaveTheMissingPage(): RedirectResponse
    {
        return $this->isTheSamePageAs(address: url()->previous()) ? redirect()->route('home') : back();
    }

    /** Asked of the header and not of the session, which holds the last address asked for, and that is this one when it is opened twice. */
    private function cameHereByChoosingAnotherMarket(): bool
    {
        $before = (string) request()->headers->get('referer');

        return $before !== '' && StorefrontResolver::fromConfig()->isEnabled() && $this->isTheSamePageAs(address: $before);
    }

    private function isTheSamePageAs(string $address): bool
    {
        $paths = app(StorefrontPathPrefix::class);
        $pathOf = static fn (string $url): string => trim($paths->withoutAnyPrefix(path: trim((string) parse_url($url, PHP_URL_PATH), '/')), '/');

        return $pathOf($address) === $pathOf(request()->fullUrl());
    }
}
