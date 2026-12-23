<?php

namespace App\Services\Storefront;

use App\Models\StorefrontLegalDocument;
use Carbon\CarbonInterface;

/**
 * The legal text a receipt is about, as it is: a version of a storefront's own document, a page of the platform, or a version the platform cannot find. What is not known is null,
 * and is never filled in from the text in force.
 */
final readonly class LegalTextSeen
{
    /** The version the customer named is the one the storefront shows now. */
    public const IN_FORCE = 'in_force';

    /** It was published for that storefront, and another has taken its place. */
    public const REPLACED = 'replaced';

    /** It was published for that storefront, and has been revoked. */
    public const REVOKED = 'revoked';

    /** The storefront never published such a version. */
    public const UNKNOWN = 'unknown';

    /**
     * @param ?string $versionNamed the version the customer's side named, or null when it named none
     * @param ?string $standing what that version is; null when none was named, where the text shown now is all that can be said
     */
    public function __construct(
        public string $locale,
        public ?StorefrontLegalDocument $document = null,
        public ?string $hash = null,
        public ?string $pageSlug = null,
        public ?CarbonInterface $pageSavedAt = null,
        public ?string $versionNamed = null,
        public ?string $standing = null,
    ) {
    }
}
