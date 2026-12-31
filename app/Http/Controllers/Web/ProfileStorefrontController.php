<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Profile\ProfileCollection;
use App\Models\Profile\ProfileLink;
use App\Services\Profiles\Credit\ProfileLinks;
use App\Services\Profiles\ProfileStorefront;
use App\Services\Profiles\ProfileSystem;
use App\Services\Profiles\StorefrontVisit;
use App\Services\Seo\RulesForSearchEngines;
use App\Traits\ShowsAProfile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** The page of somebody as a small shop of its own: its goods, a search among them and the page of one, all of them the products of the shop. While it is closed, none of its addresses is there. */
class ProfileStorefrontController extends Controller
{
    use ShowsAProfile;

    public function show(Request $request, string $kind, string $slug, ProfileSystem $system, ProfileStorefront $storefronts, StorefrontVisit $visit): Response|RedirectResponse
    {
        $isPreview = $this->open(request: $request, system: $system);
        $found = $this->whoIsAt(request: $request, address: "/$kind/$slug", slug: $slug, isPreview: $isPreview, further: '/' . ProfileStorefront::WORD);
        if ($found instanceof RedirectResponse) {
            return $found;
        }
        [$profile, $written] = $found;
        abort_unless($storefronts->isOpen($profile), 404);
        $isPreview || $visit->begin(session: $request->session(), profile: $profile);

        $search = is_string($request->query('q')) ? mb_substr(trim($request->query('q')), 0, 60) : '';
        $page = $this->pageOf($profile, $written, ProfileLink::SHOP);
        // Out of a look at a draft a product leads to its page in the shop: its page in here opens with the small shop.
        $isPreview || $page['lists']->each(static fn (ProfileCollection $list) => $storefronts->inside($profile, $list->products));
        $answer = $this->answer(isPreview: $isPreview, view: 'web-views.profiles.show', data: [
            'smallShop' => $storefronts->frame($page, $search),
            'goods' => $search !== '' || $profile->shop_id !== null ? $storefronts->goods($profile, $search) : null,
            'addressOfThePage' => $storefronts->address($profile),
            'robotsMetaContentData' => $page['robotsMetaContentData']->fill([
                'meta_title' => strtr(translate('the_shop_of_somebody'), [':name' => $page['card']['name']]),
                'index' => $search === '' ? '' : RulesForSearchEngines::HIDDEN,
            ]),
        ] + $page);

        return $search === '' || $isPreview ? $answer : $answer->header('X-Robots-Tag', 'noindex, follow');
    }

    /** The page the shop itself has for this product, inside the small shop. */
    public function product(Request $request, string $kind, string $slug, string $product, ProfileSystem $system, ProfileStorefront $storefronts, StorefrontVisit $visit, ProductDetailsController $details, ProfileLinks $links): Response|RedirectResponse
    {
        abort_unless($system->isShownOn('web'), 404);
        $found = $this->whoIsAt(request: $request, address: "/$kind/$slug", slug: $slug, isPreview: false, further: '/' . ProfileStorefront::WORD . '/' . rawurlencode($product));
        if ($found instanceof RedirectResponse) {
            return $found;
        }
        [$profile] = $found;
        $chosen = $storefronts->isOpen($profile) ? $storefronts->find($profile, $product) : null;
        abort_if($chosen === null, 404);
        $visit->begin(session: $request->session(), profile: $profile);

        $answer = $details->index(slug: $chosen->slug);

        return $answer instanceof RedirectResponse ? $answer : response($answer->with([
            'smallShop' => $storefronts->frame($this->pageOf($profile)) + ['says' => $storefronts->saysOf($profile, $chosen), 'shared' => $links->toShare($profile, ProfileLink::PRODUCT, $chosen->id)],
            'relatedProducts' => $storefronts->beside($profile, $chosen),
            'moreProductFromSeller' => collect(),
        ]));
    }

    public function leave(Request $request, StorefrontVisit $visit): RedirectResponse
    {
        $visit->end($request->session());

        return $request->input('to') === 'home' ? redirect()->route('home') : redirect()->back(fallback: route('shop-cart'));
    }
}
