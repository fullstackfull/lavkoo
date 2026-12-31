<?php

namespace App\Services\Marketplace;

use App\Models\BusinessPage;
use App\Models\SellerAgreement as Agreement;
use App\Models\SellerAgreementText;
use App\Services\Platform\Policy;
use App\Services\Storefront\StorefrontLegalPages;

/**
 * The words a seller sells under: the page of terms the seller ticks when they register. What was agreed to is kept with the words themselves.
 *
 * Whether a seller is asked again when the words change is the owner's rule. As shipped nobody is.
 */
final class SellerAgreement
{
    public const ASKED_AGAIN = 'ask_sellers_again_when_the_words_change';

    private const PAGE = 'terms-and-conditions';

    public function __construct(private readonly Policy $policy)
    {
    }

    /** The page as it stands, or nothing while the owner wrote none. */
    public function page(): ?BusinessPage
    {
        $page = BusinessPage::query()->where(['slug' => self::PAGE, 'status' => 1])->first();

        return trim(strip_tags((string) $page?->description)) === '' ? null : $page;
    }

    public function version(): ?string
    {
        $page = $this->page();

        return $page === null ? null : StorefrontLegalPages::versionOfThePlatformsPage($page);
    }

    /**
     * Kept only when what the seller was shown is what stands there now: nobody is written down as agreeing to words they did not see.
     */
    public function agree(int $sellerId, string $source, ?string $shown): bool
    {
        $page = $shown === null ? null : $this->page();
        if ($page === null || !hash_equals(StorefrontLegalPages::versionOfThePlatformsPage($page), $shown)) {
            return false;
        }

        SellerAgreementText::query()->firstOrCreate(['version' => $shown], ['title' => $page->title, 'words' => trim((string) $page->description)]);
        Agreement::query()->firstOrCreate(['seller_id' => $sellerId, 'version' => $shown], ['source' => $source, 'agreed_at' => now()]);

        return true;
    }

    /** The version this seller has still to agree to, or nothing. */
    public function waitsFor(int $sellerId): ?string
    {
        if (!$this->policy->get(self::ASKED_AGAIN)) {
            return null;
        }

        $version = $this->version();

        return $version === null || Agreement::query()->where(['seller_id' => $sellerId, 'version' => $version])->exists() ? null : $version;
    }

    public function lastOf(int $sellerId): ?Agreement
    {
        return Agreement::query()->where('seller_id', $sellerId)->latest('id')->first();
    }
}
