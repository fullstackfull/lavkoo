<?php

namespace App\Services\Marketplace\ProductReview;

use App\Models\BusinessSetting;
use App\Services\Marketplace\CategoryGovernanceService;
use App\Services\Marketplace\WhatATierBrings;

/** What of the products of its sellers a shop looks at before a customer meets it: every new product, a category, or a part of one that is already sold. */
class WhatIsLookedAt
{
    /** The parts of an approved product that wait for a word when a seller changes them. As shipped none does. */
    public const SETTING = 'product_changes_looked_at';

    public function __construct(private readonly CategoryGovernanceService $categories, private readonly WhatATierBrings $tiers)
    {
    }

    /** @return list<string> */
    public function parts(): array
    {
        $chosen = getWebConfig(name: self::SETTING);
        $chosen = is_string($chosen) ? json_decode($chosen, true) : $chosen;

        return array_values(array_intersect(PartsOfAProduct::ALL, (array) $chosen));
    }

    /** @param list<string>|null $parts */
    public static function choose(?array $parts): void
    {
        BusinessSetting::query()->updateOrCreate(['type' => self::SETTING], ['value' => json_encode(array_values(array_intersect(PartsOfAProduct::ALL, $parts ?? [])))]);
        clearWebConfigCacheKeys();
    }

    /** @param iterable<int|string|null> $categoryIds the category of a product and the ones beneath it */
    public function aCategoryAsksForIt(iterable $categoryIds): bool
    {
        return array_intersect(array_map(intval(...), [...$categoryIds]), $this->categories->moderatedCategories()) !== [];
    }

    /**
     * The `request_status` a product of a seller starts with: 0 waits for the administration, 1 may be sold. Every way a seller adds a product asks here.
     *
     * @param iterable<int|string|null> $categoryIds
     */
    public function firstState(iterable $categoryIds, int $sellerId): int
    {
        return $this->everyNewProductOf($sellerId) || $this->aCategoryAsksForIt($categoryIds) ? 0 : 1;
    }

    /** Whether the shop looks at every new product, of all sellers or of one of this standing. */
    public function everyNewProductOf(int $sellerId): bool
    {
        return getWebConfig(name: 'new_product_approval') == 1 || $this->tiers->newProductsOf($sellerId) !== WhatATierBrings::NOTHING;
    }

    /** @return list<string> the parts a change of this product waits with */
    public function partsThatWait(array $before, array $after): array
    {
        $parts = $this->parts();
        $wasAsked = $this->aCategoryAsksForIt(PartsOfAProduct::categoriesOf($before[PartsOfAProduct::CATEGORY]));
        if (!$wasAsked && $this->aCategoryAsksForIt(PartsOfAProduct::categoriesOf($after[PartsOfAProduct::CATEGORY]))) {
            $parts[] = PartsOfAProduct::CATEGORY;
        }

        return array_values(array_unique($parts));
    }

    /** Whether anything a seller changes could have to wait, so that a shop that looks at nothing saves as it always has. */
    public function looksAtChanges(): bool
    {
        return $this->parts() !== [] || $this->categories->moderatedCategories() !== [];
    }
}
