<?php

namespace App\Services\Storefront;

use App\Models\BusinessPage;
use App\Models\StorefrontLegalDocument;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Collection;

/**
 * The business pages a storefront shows (I2-04). The default storefront's pages are the platform's own and are never touched. In any other
 * storefront, a page that stands for a legal document type (gcc.storefronts.legal.page_slugs) shows that storefront's current text in the
 * language the visitor reads the site in, or is not shown at all: never another country's text, never the Saudi text as a stand-in, never
 * a text of another language. A page that stands for no legal document (the about page, the pages an admin adds) is the same everywhere.
 *
 * The page keeps its title, banner and publish switch; only its body is the storefront's text. The default storefront, storefronts that are
 * off, and any request that belongs to no storefront (console, panels) get the platform's own pages.
 *
 * A page that stands for a legal document says which version of it the reader was shown ({@see LEGAL_TEXT}), and whoever shows it sends that back with the order, so that
 * the receipt is of the text the customer read. A storefront's own text has a number. The platform's own pages have none, so theirs is the hash of the words.
 */
final class StorefrontLegalPages
{
    /** What a page says of the legal text it shows: its type, version, storefront and language, in the shape an order sends it back in. */
    public const LEGAL_TEXT = 'legal_text';

    /** The pages the checkout asks the customer to agree to, in the order it links them. The first is linked always, the others where they are published as standard pages. */
    private const PAGES_OF_THE_CHECKOUT = ['terms-and-conditions', 'privacy-policy', 'refund-policy'];

    /** The part of a list's cache key for a visitor whose language the storefront has no texts in. */
    private const NO_LOCALE = 'none';

    public function __construct(
        private readonly StorefrontLegalReadiness $legalReadiness,
        private readonly StorefrontLegalLocale $legalLocale,
    ) {
    }

    /** The page as the storefront shows it, or null when the storefront has no text of its own for it. A missing page stays missing. */
    public function shownInStorefront(?BusinessPage $page): ?BusinessPage
    {
        $country = $this->countryWithOwnTexts();

        return $page === null || $country === null ? $page : $this->withStorefrontText(page: $page, texts: $this->visibleTexts($country));
    }

    /**
     * @param Collection<int, BusinessPage> $pages the platform's published pages
     * @return Collection<int, BusinessPage> the pages the storefront shows
     */
    public function listShownInStorefront(Collection $pages): Collection
    {
        $country = $this->countryWithOwnTexts();
        if ($country === null) {
            return $pages;
        }

        $texts = $this->visibleTexts($country);

        return $pages->map(fn (BusinessPage $page) => $this->withStorefrontText(page: $page, texts: $texts))->filter()->values();
    }

    /**
     * The same pages, the platform's own ones naming their version too. Theirs is named only while an order is asked to carry it, so that a platform that asks for no
     * acceptance answers what it always has; a storefront's own texts are named where they are put in place of the page.
     *
     * @param Collection<int, BusinessPage> $pages
     * @return Collection<int, BusinessPage>
     */
    public function withVersionsNamed(Collection $pages): Collection
    {
        if ($this->countryWithOwnTexts() !== null || AcceptedLegalTexts::typesThatNeedAcceptance() === []) {
            return $pages;
        }

        return $pages->map(fn (BusinessPage $page): BusinessPage => $this->withPlatformVersion(page: $page));
    }

    /**
     * What the website's checkout sends with an order: the texts it links, each with the version shown. A shop that asks for no acceptance reads no page for it.
     *
     * @param Closure(): Collection<int, BusinessPage> $pages the pages the storefront shows
     * @return list<array{type: string, version: string, storefront: string, locale: string}>
     */
    public function textsOfTheCheckout(Closure $pages): array
    {
        if (AcceptedLegalTexts::typesThatNeedAcceptance() === []) {
            return [];
        }

        $named = $this->withVersionsNamed(pages: $pages())->keyBy('slug');
        $texts = [];

        foreach (self::PAGES_OF_THE_CHECKOUT as $position => $slug) {
            $page = $named->get($slug);

            if ($page?->getAttribute(self::LEGAL_TEXT) !== null && ($position === 0 || (int) $page->default_status === 1)) {
                $texts[] = $page->getAttribute(self::LEGAL_TEXT);
            }
        }

        return $texts;
    }

    /** Whether the storefront shows legal texts of its own in place of the platform's pages. */
    public static function showsItsOwnTexts(?string $storefront): bool
    {
        return $storefront !== null && $storefront !== StorefrontResolver::fromConfig()->defaultCountry();
    }

    /** The version of a page that has no number: the hash of its words, by the rule the legal store hashes a text by, so that the two can be compared. */
    public static function versionOfThePlatformsPage(BusinessPage $page): string
    {
        return hash('sha256', trim((string) $page->description));
    }

    /** A link to a business page that keeps the visitor in the storefront: a page opened in a new tab is otherwise served by the default one. */
    public function pageUrl(string $slug): string
    {
        $country = $this->countryWithOwnTexts();

        return route('business-page.view', ['slug' => $slug] + ($country === null ? [] : ['storefront' => $country]));
    }

    /** Each storefront and each language it serves has a list of its own. The default storefront keeps the key it has always had. */
    public function listCacheKey(): string
    {
        $country = $this->countryWithOwnTexts();

        return $country === null ? CACHE_FOR_BUSINESS_PAGES_LIST : storefrontCacheKey(key: $this->listKeyIn(locale: $this->visitorLocale($country)));
    }

    /** A list is stale from the moment a scheduled text takes effect, so a storefront's list is not kept past that moment. */
    public function listCacheLifetime(): int|Closure
    {
        $country = $this->countryWithOwnTexts();

        return $country === null ? CACHE_FOR_3_HOURS : fn (): int => $this->secondsBeforeListGoesStale(country: $country);
    }

    /** Every storefront's lists, in every language: the default storefront's own list is left alone. Nothing happens while storefronts are off. */
    public function forgetStorefrontLists(): void
    {
        if (!config('gcc.storefronts.enabled')) {
            return;
        }

        foreach ([...$this->everyServedLocale(), self::NO_LOCALE] as $locale) {
            cacheForgetInEveryStorefront(key: $this->listKeyIn(locale: $locale));
        }
    }

    /** The storefront whose own texts the request is shown, or null when the platform's pages apply: storefronts off, no storefront, the default one. */
    private function countryWithOwnTexts(): ?string
    {
        $country = StorefrontCatalog::storefront();

        return self::showsItsOwnTexts($country) ? $country : null;
    }

    /** The language of the storefront's texts for the code the visitor reads the site in: the code of the session or of the API request. */
    private function visitorLocale(string $country): ?string
    {
        return $this->legalLocale->of(languageCode: (string) getDefaultLanguage(), country: $country);
    }

    /** @return list<string> */
    private function everyServedLocale(): array
    {
        $locales = (array) config('gcc.storefronts.legal.required_locales', []);
        foreach ((array) config('gcc.storefronts.legal.locales_by_country', []) as $countryLocales) {
            $locales = [...$locales, ...(array) $countryLocales];
        }

        return array_values(array_unique(array_map(strtolower(...), $locales)));
    }

    /** @return array<string, StorefrontLegalDocument> the texts the visitor can read, by document type */
    private function visibleTexts(string $country): array
    {
        $locale = $this->visitorLocale($country);

        return $locale === null ? [] : $this->legalReadiness->visibleTextsFor(countryCode: $country, locale: $locale);
    }

    /** @param array<string, StorefrontLegalDocument> $texts */
    private function withStorefrontText(BusinessPage $page, array $texts): ?BusinessPage
    {
        $documentType = array_search($page->slug, (array) config('gcc.storefronts.legal.page_slugs', []), true);

        if ($documentType === false) {
            return $page;
        }

        return isset($texts[$documentType]) ? $this->withText(page: $page, text: $texts[$documentType]) : null;
    }

    /** A copy of the page that is never saved: the platform's own row, and the list cached for the default storefront, keep their text. */
    private function withText(BusinessPage $page, StorefrontLegalDocument $text): BusinessPage
    {
        return $this->copyWith(page: $page, attributes: ['description' => $text->body, self::LEGAL_TEXT => [
            'type' => $text->document_type,
            'version' => (string) $text->version,
            'storefront' => strtoupper($text->country_code),
            'locale' => strtolower($text->locale),
        ]]);
    }

    private function withPlatformVersion(BusinessPage $page): BusinessPage
    {
        $documentType = array_search($page->slug, (array) config('gcc.storefronts.legal.page_slugs', []), true);

        if (!in_array($documentType, AcceptedLegalTexts::typesThatNeedAcceptance(), true)) {
            return $page;
        }

        $storefront = StorefrontResolver::fromConfig()->defaultCountry();

        return $this->copyWith(page: $page, attributes: [self::LEGAL_TEXT => [
            'type' => $documentType,
            'version' => self::versionOfThePlatformsPage($page),
            'storefront' => $storefront,
            'locale' => $this->visitorLocale($storefront) ?? strtolower((string) getDefaultLanguage()),
        ]]);
    }

    /** @param array<string, mixed> $attributes */
    private function copyWith(BusinessPage $page, array $attributes): BusinessPage
    {
        $shown = clone $page;
        $shown->setRawAttributes([...$page->getAttributes(), ...$attributes], sync: true);

        return $shown;
    }

    private function listKeyIn(?string $locale): string
    {
        return CACHE_FOR_BUSINESS_PAGES_LIST . ':' . ($locale ?? self::NO_LOCALE);
    }

    private function secondsBeforeListGoesStale(string $country): int
    {
        $nextTextAt = $this->legalReadiness->nextTextTakesEffectAt(countryCode: $country);

        return $nextTextAt === null ? CACHE_FOR_3_HOURS : max(1, min(CACHE_FOR_3_HOURS, (int) ceil(CarbonImmutable::now()->diffInSeconds($nextTextAt))));
    }
}
