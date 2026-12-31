<?php

namespace App\Services\Seo;

use App\Services\Localization\LanguageOfAnAddress;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * What a page of the website is to a search engine: a page of the shop, which names its address and the same page in the other languages, or a page of one
 * visitor (a basket, an account, an answer to a search), which is walked through and not shown.
 *
 * A product and a post are not here: each has a head of its own ({@see \App\View\Composers\ProductSeoSupplementComposer}).
 */
final class PagesOfTheWebsite
{
    /** The pages everybody reads the same, by the names of their routes. */
    private const OF_THE_SHOP = [
        'home', 'products', 'category-products', 'brand-products', 'categories', 'brands', 'vendors', 'vendor-shop', 'contacts', 'helpTopic', 'business-page.view',
        'featured-products', 'latest-products', 'best-selling-products', 'top-rated-products', 'most-favorite-products', 'discounted-products',
        'featured-deal-products', 'clearance-sale-products', 'flash-deals', 'frontend.blog.index',
    ];

    /** The pages that are drawn for one visitor. */
    private const OF_ONE_VISITOR = [
        'shop-cart', 'cart.*', 'checkout-*', 'order-placed*', 'payment-*', 'web-payment*', 'pay-offline-*', 'customer.*', 'track-order.*', 'searched-products*', 'search-shop',
        'account-*', 'my-account', 'user-*', 'address-edit', 'wishlists', 'wallet*', 'loyalty', 'refer-earn', 'refund-*', 'chat', 'messages', 'support-ticket.*',
        'product-compare.*', 'generate-invoice', 'digital-product-download*', 'submit-review', 'deliveryman-review', 'marketing.*',
    ];

    /** What each list is searched by. */
    private const WORDS_OF_A_SEARCH = ['name', 'search', 'product_name', 'shop_name'];

    /** The pages that name themselves at their bare address too. */
    private const NAMED_AT_THEIR_OWN_ADDRESS = ['home', 'products'];

    /** A department and a brand stand at their word and at their number, and one that is gone is no page: whoever draws the list says which one it is. */
    private const NAMED_BY_THEIR_CONTROLLER = ['category-products', 'brand-products'];

    public function __construct(
        private readonly StorefrontSeo $storefront,
        private readonly Router        $router,
    ) {
    }

    public function isKeptOutOfTheSearchEngines(Request $request): bool
    {
        return $request->routeIs(...self::OF_ONE_VISITOR) || ($this->isOfTheShop($request) && $this->isTheAnswerToASearch($request));
    }

    /**
     * The canonical address, or null for a page that is open at its own bare address: that one says what it has always said, and only the home and the list of
     * every product name themselves there too.
     *
     * @param string|null $given the address the page's own controller names
     */
    public function canonical(Request $request, ?string $given = null, ?Model $written = null): ?string
    {
        if ($given !== null) {
            return $given;
        }

        $inAMarket = $this->storefront->canonicalOfAMarketPage(request: $request, pageMeta: $written);
        $typed = $this->isAnotherPagesRow(request: $request, written: $written) ? null : $written?->canonicals_url;
        $hasOneAddress = $this->isOfTheShop($request) || $request->routeIs('frontend.blog.details');

        if (filled($typed) || !$hasOneAddress || $request->routeIs(...self::NAMED_BY_THEIR_CONTROLLER) || $this->isKeptOutOfTheSearchEngines($request)) {
            return $inAMarket ?? ($typed ?: null);
        }

        return $inAMarket !== null || $this->asked($request) !== [] || $request->routeIs(...self::NAMED_AT_THEIR_OWN_ADDRESS)
            ? $this->storefront->canonicalOfAList(url: URL::current(), request: $request, page: $this->pageOfTheList($request))
            : null;
    }

    /**
     * The same page in every language the shop shows. An address somebody typed for the page says that the page is a copy of another one, and a copy names nothing.
     *
     * @return array<string, string> hreflang => address
     */
    public function alternates(Request $request, ?string $given = null, ?Model $written = null): array
    {
        $isACopy = filled($written?->canonicals_url) && !$this->isAnotherPagesRow(request: $request, written: $written);

        if ($isACopy || !$this->isOfTheShop($request) || ($given === null && $request->routeIs(...self::NAMED_BY_THEIR_CONTROLLER)) || $this->isKeptOutOfTheSearchEngines($request)) {
            return [];
        }

        return $this->storefront->alternatesOfAPageOfTheShop(
            url: $given === null ? URL::current() : Str::before($given, '?'),
            request: $request,
            page: $this->pageOfTheList($request),
        );
    }

    /** The same of an address nobody has opened, for the map of the shop: an address that leads to no page of the shop is no matter of this one. */
    public function isKeptOutAt(string $address): bool
    {
        $request = $this->opened($address);

        return $request !== null && $this->isKeptOutOfTheSearchEngines($request);
    }

    /** @return array<string, string> hreflang => address, as the head of the page at this address names them in the first market */
    public function inEveryLanguage(string $address): array
    {
        $request = $this->opened($address);

        return $request === null ? [] : $this->alternates(request: $request, given: $address);
    }

    private function opened(string $address): ?Request
    {
        $request = Request::create($address);
        try {
            $route = $this->router->getRoutes()->match($request);
        } catch (HttpExceptionInterface) {
            return null;
        }
        $request->setRouteResolver(static fn (): Route => $route);

        return $request;
    }

    /** The row of the home is handed to every page that has none of its own. */
    public function isAnotherPagesRow(Request $request, ?Model $written): bool
    {
        return $written?->page_name === StorefrontPageMeta::FALLBACK_PAGE && !$request->routeIs('home');
    }

    /** The link that opens this page in one language, for the window the language is chosen in: whatever the page was asked for stays. */
    public function inLanguage(Request $request, string $language): string
    {
        return URL::current() . '?' . Arr::query([LanguageOfAnAddress::WORD => $language] + Arr::except($this->asked($request), [LanguageOfAnAddress::WORD, 'locale']));
    }

    private function isOfTheShop(Request $request): bool
    {
        return $request->routeIs(...self::OF_THE_SHOP);
    }

    private function isTheAnswerToASearch(Request $request): bool
    {
        return array_filter(Arr::only($this->asked($request), self::WORDS_OF_A_SEARCH), filled(...)) !== [];
    }

    private function pageOfTheList(Request $request): int
    {
        return max(1, (int) filter_var($this->asked($request)['page'] ?? 1, FILTER_VALIDATE_INT));
    }

    /**
     * What stands behind the question mark, read from the address itself: a list adds words of its own to the request while it is being built.
     *
     * @return array<string, mixed>
     */
    private function asked(Request $request): array
    {
        parse_str((string) $request->getQueryString(), $asked);

        return $asked;
    }
}
