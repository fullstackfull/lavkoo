<?php

namespace App\Services\Fulfillment\Providers\M5azn;

use App\Models\ProviderCatalogItem;
use App\Models\ProviderFulfillment;
use App\Models\ProviderFulfillmentItem;
use App\Services\Fulfillment\Support\ProviderConfig;
use App\Services\Fulfillment\Support\RowsOfAnAccount;
use Illuminate\Support\Collection;

/**
 * Where the goods of a parcel come from: the branch's own stock, or abroad. Goods from China go without cash and in parcels of their own.
 *
 * M5AZN names four lists of goods and does not write down which of them come from China. `local` is its own stock; everything else is held to the
 * stricter rule until the company says otherwise.
 */
enum M5aznSupply: string
{
    case OwnStock = 'own_stock';
    case FromAbroad = 'chinese_supply';

    private const OWN_STOCK = 'local';

    /**
     * The supplies the lines of a parcel are of, each once; a null stands for a line nobody knows it of.
     *
     * @return Collection<int, self|null>
     */
    public static function ofParcel(ProviderFulfillment $parcel, ProviderConfig $account): Collection
    {
        return collect(self::ofItems($parcel->items->map(static fn (ProviderFulfillmentItem $line): string => (string) $line->external_product_id)->all(), $account))->unique(strict: true)->values();
    }

    /**
     * @param list<string> $externalIds
     * @return array<string, self|null> by the item, null where nobody knows
     */
    public static function ofItems(array $externalIds, ProviderConfig $account): array
    {
        $types = RowsOfAnAccount::narrow(ProviderCatalogItem::where('provider', $account->provider->code()), $account->listKey())
            ->whereIn('external_id', array_unique($externalIds))
            ->pluck('product_type', 'external_id');

        return collect($externalIds)->unique()->mapWithKeys(static fn (string $id): array => [$id => match ($types[$id] ?? null) {
            null => null,
            self::OWN_STOCK => self::OwnStock,
            default => self::FromAbroad,
        }])->all();
    }
}
