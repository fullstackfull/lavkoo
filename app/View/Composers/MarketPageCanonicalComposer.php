<?php

namespace App\View\Composers;

use App\Services\Seo\StorefrontSeo;
use Illuminate\Database\Eloquent\Model;
use Illuminate\View\View;

/**
 * Supplies a page served under a market's path with the canonical its own template does not emit (A1-05).
 *
 * Only the product page writes one of its own ({@see ProductSeoSupplementComposer}). Every other page had one only where an operator had
 * typed it, so a category, a brand and a blog post under `/kw` and under `/sa` told a crawler nothing about which address is theirs. The
 * rule is {@see StorefrontSeo::canonicalOfAMarketPage()}, and a page at a bare address is given nothing: its head is the one of today.
 *
 * A page that wrote its own is given nothing either, because two canonicals in one head are worse than none. It has pushed it by the time
 * this partial is rendered, so the head itself is what is asked, and not a list of pages that would have to be kept in step.
 */
class MarketPageCanonicalComposer
{
    private const HEAD_STACK = 'css_or_js';

    public function __construct(private readonly StorefrontSeo $storefront)
    {
    }

    public function compose(View $view): void
    {
        $pageMeta = $view->getData()['robotsMetaContentData'] ?? null;
        $canonical = $this->storefront->canonicalOfAMarketPage(request: request(), pageMeta: $pageMeta instanceof Model ? $pageMeta : null);
        $wroteItsOwn = $canonical !== null && str_contains($view->getFactory()->yieldPushContent(self::HEAD_STACK), 'rel="canonical"');

        $view->with('marketPageCanonical', $wroteItsOwn ? null : $canonical);
    }
}
