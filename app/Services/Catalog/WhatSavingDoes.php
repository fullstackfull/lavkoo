<?php

namespace App\Services\Catalog;

use App\Models\Product;
use App\Services\Marketplace\CategoryGovernanceService;
use App\Services\Marketplace\ProductReview\WhatIsLookedAt;

/**
 * What becomes of a shop's product once its form is saved, told before it is saved.
 *
 * It says what {@see \App\Services\ProductService} does and decides nothing: a new product of a shop waits for the platform where new products or its category have to be approved and is
 * otherwise kept switched off, a changed one stays where it is, and one the platform sent back is handed to the platform again.
 */
final class WhatSavingDoes
{
    /** It is new and has to be approved first. */
    public const LOOKED_AT = 'looked_at';

    /** Nobody has to approve it; it is switched off until the shop switches it on. */
    public const KEPT_ASIDE = 'kept_aside';

    /** It can be bought today, and so can the change. */
    public const AT_ONCE = 'at_once';

    /** The platform has not decided yet and will read what is saved now. */
    public const STILL_WAITS = 'still_waits';

    /** The platform sent it back; saving hands it over again. */
    public const GOES_BACK = 'goes_back';

    public function __construct(private readonly CategoryGovernanceService $governance, private readonly WhatIsLookedAt $lookedAt)
    {
    }

    /**
     * @param ?Product $product the product that is changed, or nothing for a new one
     * @return array{state: string, alsoLookedAt: list<int>, deliveryWaits: bool, partsLookedAt?: list<string>} alsoLookedAt: the categories in which a new product is looked at although new products are not;
     *                                                                                                             partsLookedAt: what of an approved product waits when it is changed, where the shop looks at anything
     */
    public function of(?Product $product): array
    {
        $state = match (true) {
            $product === null => $this->lookedAt->everyNewProductOf((int) auth('seller')->id()) ? self::LOOKED_AT : self::KEPT_ASIDE,
            (int) $product->request_status === 2 => self::GOES_BACK,
            (int) $product->request_status === 0 => self::STILL_WAITS,
            default => (int) $product->status === 1 ? self::AT_ONCE : self::KEPT_ASIDE,
        };

        $partsLookedAt = $product !== null && (int) $product->request_status === 1 ? $this->lookedAt->parts() : [];

        return [
            'state' => $state,
            'alsoLookedAt' => $product === null && $state === self::KEPT_ASIDE ? $this->governance->moderatedCategories() : [],
            'deliveryWaits' => $product !== null && $product->product_type === 'physical' && getWebConfig(name: 'product_wise_shipping_cost_approval') == 1,
        ] + ($partsLookedAt === [] ? [] : ['partsLookedAt' => $partsLookedAt]);
    }
}
