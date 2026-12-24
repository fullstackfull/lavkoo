<?php

namespace App\Services\Storefront;

use App\Models\BusinessPage;
use App\Models\StorefrontLegalDocument;
use Illuminate\Container\Attributes\Singleton;

/**
 * Finds the text a receipt is about, by the rule the page itself was shown by ({@see StorefrontLegalPages}): the default storefront shows the platform's own pages and every other
 * storefront its own documents, so a receipt never names a document of a storefront that shows a page.
 *
 * A version the customer's side named is looked for among the versions published for that storefront. Found, it is recorded with what it is today: in force, replaced or
 * revoked. Not found, it is recorded as unknown, under the words it was named with. A client that names none is answered as before: the text shown now, and only one that
 * is shown -- a text the page hides was read by nobody.
 */
#[Singleton]
final class LegalTextTheCustomerSaw
{
    public function __construct(private readonly StorefrontLegalReadiness $readiness)
    {
    }

    /** Null when no version was named and the storefront shows no such text. */
    public function find(string $country, string $documentType, string $locale, ?string $versionNamed = null): ?LegalTextSeen
    {
        $country = strtoupper(trim($country));
        $locale = strtolower($locale);

        return StorefrontLegalPages::showsItsOwnTexts($country)
            ? $this->documentOf(country: $country, documentType: $documentType, locale: $locale, versionNamed: $versionNamed)
            : $this->pageOfThePlatform(country: $country, documentType: $documentType, locale: $locale, versionNamed: $versionNamed);
    }

    private function documentOf(string $country, string $documentType, string $locale, ?string $versionNamed): ?LegalTextSeen
    {
        $shownNow = $this->readiness->visibleTextsFor(countryCode: $country, locale: $locale)[$documentType] ?? null;

        if ($versionNamed === null) {
            return $shownNow === null ? null : new LegalTextSeen(locale: $locale, document: $shownNow, hash: $shownNow->body_hash);
        }

        $named = preg_match('/^[1-9][0-9]{0,8}$/', $versionNamed) === 1
            ? $this->readiness->shownVersionOf(countryCode: $country, documentType: $documentType, locale: $locale, version: (int) $versionNamed)
            : null;

        return new LegalTextSeen(
            locale: $locale,
            document: $named,
            hash: $named?->body_hash,
            versionNamed: $versionNamed,
            standing: $named !== null && $named->id === $shownNow?->id ? LegalTextSeen::IN_FORCE : $this->standingOfAnOlder($named),
        );
    }

    /** A page of the platform carries no number, so its version is the hash of its words, and the legal store is asked whether it keeps a numbered copy of the same words. */
    private function pageOfThePlatform(string $country, string $documentType, string $locale, ?string $versionNamed): ?LegalTextSeen
    {
        $page = $this->publishedPageOf($documentType);
        $versionNow = $page === null ? null : StorefrontLegalPages::versionOfThePlatformsPage($page);
        $isThePageNow = $versionNow !== null && ($versionNamed === null || $versionNamed === $versionNow);

        if ($versionNamed === null && !$isThePageNow) {
            return null;
        }

        $kept = $this->readiness->shownTextWithHash(countryCode: $country, documentType: $documentType, hash: $versionNamed ?? $versionNow);

        return new LegalTextSeen(
            locale: $locale,
            document: $kept,
            hash: $isThePageNow ? $versionNow : $kept?->body_hash,
            pageSlug: $page?->slug,
            pageSavedAt: $isThePageNow ? $page->updated_at : null,
            versionNamed: $versionNamed,
            standing: match (true) {
                $versionNamed === null => null,
                $isThePageNow => LegalTextSeen::IN_FORCE,
                default => $this->standingOfAnOlder($kept),
            },
        );
    }

    private function publishedPageOf(string $documentType): ?BusinessPage
    {
        $slug = config('gcc.storefronts.legal.page_slugs')[$documentType] ?? null;
        $page = $slug === null ? null : BusinessPage::query()->where(['slug' => $slug, 'status' => 1])->first();

        return trim((string) $page?->description) === '' ? null : $page;
    }

    private function standingOfAnOlder(?StorefrontLegalDocument $text): string
    {
        return match (true) {
            $text === null => LegalTextSeen::UNKNOWN,
            $text->revoked_at !== null => LegalTextSeen::REVOKED,
            default => LegalTextSeen::REPLACED,
        };
    }
}
