<?php

namespace App\Services\Seo;

use App\Services\Localization\LanguageOfAFolder;
use App\Services\Localization\LanguageOfAnAddress;
use App\Services\Storefront\MarketLanguage;
use App\Services\Storefront\StorefrontCatalog;
use App\Services\Storefront\StorefrontContext;
use App\Services\Storefront\StorefrontCountry;
use App\Services\Storefront\StorefrontCurrency;
use App\Services\Storefront\StorefrontPathPrefix;
use App\Services\Storefront\StorefrontResolver;
use App\Services\Storefront\StorefrontSellingGate;
use App\Services\Storefront\StorefrontUrl;
use App\Services\Theme\LocalisedSettings;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\URL;

/**
 * What a search engine is told about one page of one storefront (B-17, B-03).
 *
 * Three answers, one owner:
 *
 *  - the canonical address of the page, which is the page's address in the storefront that served it ({@see StorefrontUrl});
 *  - the hreflang alternates, which are the same page in every storefront that CARRIES it and every published language;
 *  - whether the storefront may be indexed at all.
 *
 * The money a page states is not here. It has one owner too, {@see StorefrontCurrency::money()}, and the offer this builds reads it
 * while a storefront trades in its own currency, so there the price in a JSON-LD offer is the number the page prints and the API
 * answers, never a second calculation of it. Where the platform's own currency settings stand the offer is deliberately the one the
 * page has always published, which is not that number: {@see offer()} says why.
 *
 * A storefront is indexable once it is switched on and may sell: legal texts approved and the currency it trades in present
 * ({@see StorefrontSellingGate}). A market being prepared is reachable to whoever is preparing it and invisible to a crawler.
 * While storefronts are switched off every answer is what the page carries today.
 */
#[Singleton]
final class StorefrontSeo
{
    /** What an offer was published with before a storefront could have money of its own, and still is wherever the platform's own settings stand. */
    private const PLATFORM_OFFER_DECIMALS = 2;

    /** The words of a query that say nothing about the page: which market it is read in, a language it is not shown in, and where the reader came from. */
    private const NOT_PART_OF_THE_PAGE = [
        'storefront', LanguageOfAnAddress::WORD, 'utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term',
        'gclid', 'gbraid', 'wbraid', 'msclkid', 'ttclid', 'fbclid',
    ];

    public function __construct(
        private readonly StorefrontUrl $urls,
        private readonly StorefrontCurrency $currency,
        private readonly StorefrontSellingGate $sellingGate,
        private readonly SitemapHreflangGenerator $hreflang,
        private readonly LanguageOfAnAddress $language,
    ) {
    }

    /** The address a page asks search engines to treat as its own: its address in the storefront that served it. */
    public function canonical(string $url, ?string $country = null): string
    {
        return $this->urls->of(url: $url, country: $country);
    }

    /**
     * The same for a page of which each language has an address, asked for at one of them. It names that address: a search engine passes over an alternate that
     * calls a page in another language its own. The first language is read at the address without a word for it, so that address is its one, whichever of
     * the two was opened.
     */
    public function canonicalInItsLanguage(string $url, Request $request): string
    {
        $servedIn = $this->servedIn($request);
        $address = $this->canonical(url: $url, country: $servedIn);

        if ($this->hasAnAddressForItsLanguage($request)) {
            return $this->withLanguage(url: $address, language: getDefaultLanguage());
        }

        return $servedIn === null ? $this->asLinked(url: $address) : $address;
    }

    /**
     * The same for a list, whose second page is a page of its own. A department stands at its word and at its number, and is narrowed and sorted behind
     * either, so whatever was asked for beside the page of the list leads to the one address.
     */
    public function canonicalOfAList(string $url, Request $request, int $page): string
    {
        return $this->atPage(address: $this->canonicalInItsLanguage(url: $url, request: $request), page: $page);
    }

    /**
     * A page of the shop itself, whose words are written in every language the shop shows, in each of them: the same page of the same list, at the address
     * {@see canonicalOfAList()} names for it there.
     *
     * @return array<string, string> hreflang => absolute URL
     */
    public function alternatesOfAPageOfTheShop(string $url, Request $request, int $page = 1): array
    {
        $market = $this->servedIn($request) ?? StorefrontContext::current()->storefront;
        $alternates = $this->alternates(url: $url, languageCodes: LocalisedSettings::activeLocales(), carriedBy: [$market]);

        return array_map(fn (string $address): string => $this->atPage(address: $address, page: $page), $alternates);
    }

    /** The market whose path the page was asked for under, or null for a page at a bare address. */
    private function servedIn(Request $request): ?string
    {
        $country = $request->attributes->get(StorefrontPathPrefix::SERVED_COUNTRY);

        return is_string($country) ? $country : null;
    }

    private function atPage(string $address, int $page): string
    {
        return $page > 1 ? $address . (str_contains($address, '?') ? '&' : '?') . Arr::query(['page' => $page]) : $address;
    }

    /**
     * The canonical address of a page served under a market's path, or null for a page asked for at a bare address, whose head says what
     * it has always said.
     *
     * Under a path the page is one of several at the same route, so it says which address is its own: `/kw/contacts` is Kuwait's page and
     * no copy of the Saudi one, and `/sa/contacts` is the page at `/contacts`. The query stays, because the category, the brand and the
     * second page of a list are in it.
     *
     * An address an operator typed for the page is its canonical here as at the bare address, in the market the page is served in. The
     * fallback row's is the exception: it is the home page's, and every page without a row of its own is handed it.
     *
     * @param Model|null $pageMeta the row an operator wrote for this page's head, when there is one
     */
    public function canonicalOfAMarketPage(Request $request, ?Model $pageMeta = null): ?string
    {
        $servedIn = $this->servedIn($request);

        if ($servedIn === null) {
            return null;
        }

        $isAnotherPagesRow = $pageMeta?->page_name === StorefrontPageMeta::FALLBACK_PAGE && !$request->routeIs('home');
        $typed = $isAnotherPagesRow ? null : $pageMeta?->canonicals_url;

        return $this->canonical(url: $typed ?: URL::current() . $this->queryOfThePage($request), country: $servedIn);
    }

    /**
     * What was ASKED after the question mark, without the words that are not the page's. Read from the address itself: a list page adds words
     * of its own to the request while it is being built, and an address nobody asked for is no page's address.
     */
    private function queryOfThePage(Request $request): string
    {
        parse_str((string) $request->getQueryString(), $asked);
        $words = $this->hasAnAddressForItsLanguage($request) ? array_diff(self::NOT_PART_OF_THE_PAGE, [LanguageOfAnAddress::WORD]) : self::NOT_PART_OF_THE_PAGE;
        $query = Arr::query(Arr::except($asked, $words));

        return $query === '' ? '' : '?' . $query;
    }

    /**
     * The same page in every storefront that carries it and every published language.
     *
     * $carriedBy is the caller's answer to *which markets carry this page*, never *which markets may be indexed*: a market whose
     * catalogue does not hold a product serves no page for it, so an hreflang naming it points a crawler at a redirect, and the
     * x-default built from the first of them would send every unmatched language there. It has no default, because defaulting it to
     * the indexing gate is exactly the mistake: {@see countriesCarrying()} answers it for a product from the catalogue, and a page
     * every market has of its own — a landing page — passes {@see indexableCountries()} deliberately.
     *
     * One market carrying the page keeps the language-only alternates at that market's own address: the bare address for the default storefront
     * and while the markets are switched off.
     *
     * A tag says the language itself and the address the shop's own code for it: Arabic kept under `sa` or `iq` is `ar` to a crawler, which knows no
     * language by the code of a country. Where a shop keeps one language under two codes, the first of them has the tag. A market that presents only
     * some of the languages names no other, because its pages do not open in it.
     *
     * The language a page opens in for somebody who chose none is read at the bare address and nowhere else, or one page would have two addresses that both
     * claim it. It stands first, and what stands first is what a reader of any other language is sent to (`x-default`).
     *
     * The region of a tag is the COUNTRY a market stands in, because that is what a crawler reads there and a second shop's own code is no
     * region. Two shops of one country cannot both be its page, so the country's own shop keeps the tag.
     *
     * @param list<string> $languageCodes the shop's own codes of the languages it shows
     * @param list<string> $carriedBy the markets whose catalogue holds this page
     *
     * @return array<string, string> hreflang => absolute URL
     */
    public function alternates(string $url, array $languageCodes, array $carriedBy): array
    {
        $languages = array_values(array_filter(array_map(strval(...), $languageCodes), static fn (string $code): bool => trim($code) !== ''));
        $countries = array_values($carriedBy);

        if ($countries === []) {
            return [];
        }

        if (count($countries) === 1) {
            $spoken = $this->spokenIn(country: $countries[0], languages: $languages);

            return count($spoken) > 1
                ? $this->languageOnly(url: $this->urls->of(url: $url, country: $countries[0]), languages: $spoken)
                : [];
        }

        $alternates = [];

        foreach ($countries as $country) {
            $address = $this->urls->of(url: $url, country: $country);

            foreach ($this->spokenIn(country: $country, languages: $languages) as $spoken => $language) {
                // One rule for what a valid hreflang is, the one the sitemap markup already applies, so the page head and the sitemap
                // cannot disagree and a language code the store was given cannot produce a tag a crawler rejects.
                $tag = $this->hreflang->languageCode($spoken . '-' . StorefrontCountry::of($country));

                if ($tag !== null && !(isset($alternates[$tag]) && StorefrontCountry::isASecondShop($country))) {
                    $alternates[$tag] = $this->inLanguage(url: $address, language: $language);
                }
            }
        }

        return $alternates;
    }

    /**
     * The same page in each of these languages in the market in force, for a page that stands in no catalogue, such as a post.
     *
     * @param list<string> $languageCodes the shop's own codes of the languages it is written in
     *
     * @return array<string, string> hreflang => absolute URL
     */
    public function alternatesInTheMarketInForce(string $url, array $languageCodes): array
    {
        return $this->alternates(url: $url, languageCodes: $languageCodes, carriedBy: [StorefrontContext::current()->storefront]);
    }

    /**
     * The markets that carry one product's page, out of the markets a crawler may be told about.
     *
     * Asked of the catalogue, through the same narrowing the storefront's own pages use ({@see StorefrontCatalog::offers()}), so the
     * markets the page declares and the markets whose shop can show the product are one answer rather than two that drift. It reads
     * the product's own country in each market's context and makes no query of its own.
     *
     * @param list<string>|null $countries the markets to choose from; the indexable ones when the caller does not say
     *
     * @return list<string>
     */
    public function countriesCarrying(?Model $product, ?array $countries = null): array
    {
        $countries = array_values($countries ?? $this->indexableCountries());
        $resolver = StorefrontResolver::fromConfig();

        if ($product === null || !$resolver->isEnabled()) {
            return $countries;
        }

        return array_values(array_filter(
            $countries,
            static fn (string $country): bool => (bool) $resolver->contextOfRecordedCountry(countryCode: $country)
                ?->serve(callback: static fn (): bool => StorefrontCatalog::offers(product: $product)),
        ));
    }

    /**
     * The price and the currency a storefront states for an amount, as a schema.org offer carries them. While a storefront trades in
     * its own currency these are the two values the page prints and the customer API answers, because all three read
     * {@see StorefrontCurrency::money()}, and the precision travels with them: a dinar price published to hundredths is a price
     * nobody can pay.
     *
     * While the platform's own currency settings stand — the markets switched off, or a request served from the default storefront —
     * this is the offer the page has always published: the amount as it is stored, the platform's default currency and the two
     * decimals {@see StructuredDataBuilder} has always rounded to. Under the multi-currency model that number is not the number the
     * page prints, and that disagreement is older than the markets; correcting it would move the live Saudi page's published price,
     * so it is pinned where it can be seen rather than changed here
     * ({@see \Tests\Feature\Storefront\StorefrontMoneyAndSeoTest::test_the_published_offer_still_disagrees_with_the_printed_price_under_the_multi_currency_model}).
     *
     * @return array{price: float|string|int|null, currency: string, decimals: int}
     */
    public function offer(string|int|float|null $amount): array
    {
        if ($this->currency->currencyCodeInForce() === null) {
            return ['price' => $amount, 'currency' => (string) getCurrencyCode(), 'decimals' => self::PLATFORM_OFFER_DECIMALS];
        }

        $money = $this->currency->money(amount: $amount);

        return ['price' => $money['amount'], 'currency' => $money['currency'], 'decimals' => $money['decimals']];
    }

    /** Whether a storefront may be indexed: it is switched on, and it may sell. The whole platform is indexable while storefronts are off. */
    public function isIndexable(?string $country = null): bool
    {
        $resolver = StorefrontResolver::fromConfig();

        if (!$resolver->isEnabled()) {
            return true;
        }

        $code = strtoupper(trim((string) ($country ?? StorefrontContext::current()->storefront)));

        foreach ($resolver->activeStorefronts() as $storefront) {
            if ($storefront['country'] === $code) {
                return $this->sellingGate->maySell(country: $code, currencyCode: $storefront['currency']);
            }
        }

        return false;
    }

    /**
     * The storefronts a crawler may be told about, in configuration order.
     *
     * @return list<string>
     */
    public function indexableCountries(): array
    {
        $resolver = StorefrontResolver::fromConfig();

        return array_values(array_filter(
            array_column($resolver->activeStorefronts(), 'country'),
            fn (string $country): bool => $this->isIndexable(country: $country),
        ));
    }

    /**
     * The address of a page of one market in every language that market presents, for a list that is made for one language at a time.
     *
     * @param list<string> $languageCodes the shop's own codes of the languages it shows
     *
     * @return array<string, string> the shop's own code => absolute URL, without the language where there is only one
     */
    public function addressesInEachLanguage(string $url, string $country, array $languageCodes): array
    {
        $address = $this->urls->of(url: $url, country: $country);
        $spoken = array_values($this->spokenIn(country: $country, languages: array_values($languageCodes)));

        return array_combine($spoken, array_map(fn (string $code): string => count($spoken) > 1 ? $this->withLanguage(url: $address, language: $code) : $address, $spoken));
    }

    /**
     * The same page in one language. A storefront's landing page has no path of its own, so the separator is kept rather than hanging the
     * query off the host; every other page already has one and is left exactly as it was.
     */
    private function withLanguage(string $url, string $language): string
    {
        $separator = (string) parse_url($url, PHP_URL_PATH) === '' ? '/' : '';

        return $url . $separator . '?' . LanguageOfAnAddress::WORD . '=' . $language;
    }

    /** The address of a page in one language: the bare one for the language it opens in by itself. A bare landing page keeps the slash it is linked with. */
    private function inLanguage(string $url, string $language): string
    {
        return $this->isTheFirst(language: $language) ? $this->asLinked(url: $url) : $this->withLanguage(url: $url, language: $language);
    }

    /** A landing page is linked with its slash, which is the same address without it. */
    private function asLinked(string $url): string
    {
        return $url . ((string) parse_url($url, PHP_URL_PATH) === '' ? '/' : '');
    }

    private function isTheFirst(string $language): bool
    {
        return LanguageOfAFolder::of($language) === LanguageOfAFolder::of(LocalisedSettings::defaultLocale());
    }

    /** Whether the page was opened at the address of the language it is shown in, and that language has one beside the bare address. */
    private function hasAnAddressForItsLanguage(Request $request): bool
    {
        return $this->language->isTheOneShown($request) && !$this->isTheFirst(language: getDefaultLanguage());
    }

    /**
     * @param list<string> $languages the shop's own codes
     *
     * @return array<string, string> each language this market presents, as a browser knows it => the shop's own code for it
     */
    private function spokenIn(string $country, array $languages): array
    {
        $presented = StorefrontResolver::fromConfig()->isEnabled() ? MarketLanguage::listOf($country) : [];
        $spoken = [];
        usort($languages, fn (string $one, string $other): int => $this->isTheFirst(language: $other) <=> $this->isTheFirst(language: $one));

        foreach ($presented === [] ? $languages : array_intersect($languages, $presented) as $language) {
            $spoken[LanguageOfAFolder::of($language)] ??= $language;
        }

        return $spoken;
    }

    /**
     * @param array<string, string> $languages the tag of a language => the shop's own code for it
     *
     * @return array<string, string>
     */
    private function languageOnly(string $url, array $languages): array
    {
        return array_map(fn (string $language): string => $this->inLanguage(url: $url, language: $language), $languages);
    }
}
