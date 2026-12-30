<?php

namespace App\Services\Vendor;

use App\Models\Product;
use App\Services\Staff\StaffCountryScope;
use App\Services\Storefront\StorefrontCatalog;
use App\Services\Storefront\StorefrontChoice;
use App\Services\Storefront\StorefrontResolver;

/** The markets a shop sells in, read from where its products stand. A shop belongs to no market of its own; an employee of some countries is told of those only. */
final class MarketsOfTheShops
{
    public function __construct(private readonly StaffCountryScope $countries)
    {
    }

    /**
     * @param iterable<int> $sellerIds
     * @return array<int, list<string>> the markets of each shop that has a product, the one with the most of them first
     */
    public function of(iterable $sellerIds): array
    {
        $sellerIds = collect($sellerIds)->all();

        if ($sellerIds === [] || !StorefrontCatalog::columnReady()) {
            return [];
        }

        return Product::query()
            ->where('added_by', 'seller')->whereIn('user_id', $sellerIds)->whereNotNull(StorefrontCatalog::COLUMN)
            ->select(['user_id', StorefrontCatalog::COLUMN])->selectRaw('COUNT(*) AS how_many')
            ->groupBy('user_id', StorefrontCatalog::COLUMN)->orderByDesc('how_many')->toBase()->get()
            ->groupBy('user_id')
            ->map(fn ($markets): array => $this->countries->narrow(countries: $markets->pluck(StorefrontCatalog::COLUMN)->all()))
            ->all();
    }

    /**
     * Whether a page says where these shops sell. While the shop sells in one country every one of them sells there, and only the products of another country are worth a word.
     *
     * @param list<string> $markets
     */
    public static function areTold(array $markets): bool
    {
        return StorefrontResolver::fromConfig()->isEnabled() || collect($markets)->contains(StorefrontChoice::isTold(...));
    }
}
