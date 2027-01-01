<?php

namespace App\Services\Fulfillment\Providers\M5azn;

use App\Enums\Fulfillment\ProviderCode;
use App\Models\ProviderCatalogItem;
use App\Models\ProviderPriceChange;
use App\Models\ProviderProductMapping;
use App\Services\Fulfillment\FieldMapStore;
use App\Services\Fulfillment\Support\PricesOfAnAccount;
use App\Services\Fulfillment\Support\ProductsOfAnAccount;
use App\Services\Fulfillment\Support\ProviderConfig;
use App\Services\Fulfillment\Support\ProviderCurrency;
use App\Services\Fulfillment\Support\RowsOfAnAccount;
use App\Services\Fulfillment\Support\WhatACourierIsPaidIn;
use App\Services\Storefront\StorefrontCurrency;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** What M5AZN supplies to one of its accounts, whether the account of a country or a further one: each item, its cost against our price, and the changes of both. */
final class SuppliedProducts
{
    private const PER_PAGE = 25;

    private const LATEST_CHANGES = 25;

    public function __construct(private readonly ProviderCurrency $currency, private readonly StorefrontCurrency $currencies, private readonly FieldMapStore $fieldMaps)
    {
    }

    /** @return array<string, mixed> what the list of products is drawn from */
    public function of(ProviderConfig $account, string $status, string $asked): array
    {
        $items = $this->itemsOf($account)
            ->when($status !== '', static fn (Builder $query) => $query->where('status', $status))
            ->when($asked !== '', static fn (Builder $query) => $query->where(static fn (Builder $inner) => $inner
                ->where('name', 'like', "%{$asked}%")->orWhere('sku', 'like', "%{$asked}%")->orWhere('external_id', $asked)))
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();
        // What the account is billed in, which is what its costs are stated in (c:350).
        $currency = WhatACourierIsPaidIn::settledBy($account)[0];
        $decimals = $this->currencies->decimalsOf($currency);

        return [
            'rows' => $this->rowsOf($account, $items->getCollection(), $decimals),
            'paginator' => $items,
            'status' => $status,
            'config' => $account,
            'catalogMapVerified' => $this->fieldMaps->forAccount($account->account())->get(ProviderCode::M5azn, M5aznFieldMaps::CATALOG)->verified,
            'priceChanges' => $this->priceChangesOf($account),
            'currency' => $currency,
            'decimals' => $decimals,
            'counts' => $this->itemsOf($account)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
        ];
    }

    /** @return Builder<ProviderCatalogItem> what this account supplies */
    public function itemsOf(ProviderConfig $account): Builder
    {
        return RowsOfAnAccount::narrow(ProviderCatalogItem::where('provider', ProviderCode::M5azn->value), $account->listKey());
    }

    /** @return Builder<ProviderProductMapping> our products this account supplies */
    private function mappingsOf(ProviderConfig $account): Builder
    {
        return RowsOfAnAccount::narrow(ProviderProductMapping::where('provider', ProviderCode::M5azn->value), $account->listKey());
    }

    /**
     * @param Collection<int, ProviderCatalogItem> $items
     * @return Collection<int, array<string, mixed>>
     */
    private function rowsOf(ProviderConfig $account, Collection $items, int $decimals): Collection
    {
        $products = DB::table('products')->whereIn('id', $items->pluck('product_id')->filter())->get()->keyBy('id');
        $mappings = $this->mappingsOf($account)->whereIn('product_id', $items->pluck('product_id')->filter())->get()->groupBy('product_id');

        return $items->map(function (ProviderCatalogItem $item) use ($products, $mappings, $account, $decimals): array {
            $product = $products[$item->product_id] ?? null;
            $mapping = $mappings[$item->product_id][0] ?? null;
            $price = $product === null ? null : $this->sellingPrice(product: $product, account: $account);
            $cost = $mapping?->supplier_cost === null ? null : (float) $mapping->supplier_cost;

            return [
                'item' => $item,
                'product' => $product,
                'mapping' => $mapping,
                'sellingPrice' => $price,
                'cost' => $cost,
                'margin' => $price !== null && $cost !== null ? round($price - $cost, $decimals) : null,
                'marginPercent' => $price !== null && $cost !== null && $price > 0 ? round(($price - $cost) / $price * 100, 1) : null,
            ];
        });
    }

    /** What a product sells for, in the money this account is billed in; nothing where the product is priced in another market's. */
    private function sellingPrice(object $product, ProviderConfig $account): ?float
    {
        return PricesOfAnAccount::of(currency: $this->currency, account: $account, market: ProductsOfAnAccount::marketOf($product))->fromStored($product->unit_price);
    }

    /**
     * The cost and price changes this account reported. A change is filed under the product's mapping, which is what says whose it is; one
     * whose mapping has gone since is the platform-wide account's, as every change was while there was one account.
     *
     * @return Collection<int, ProviderPriceChange>
     */
    private function priceChangesOf(ProviderConfig $account): Collection
    {
        return ProviderPriceChange::where('provider', ProviderCode::M5azn->value)
            ->unless($account->servesEveryShop(), fn (Builder $changes) => $changes->where(fn (Builder $own) => $own
                ->whereIn('mapping_id', $this->mappingsOf($account)->select('id'))
                ->when($account->listKey() === RowsOfAnAccount::PLATFORM_WIDE, static fn (Builder $platformWide) => $platformWide->orWhereNull('mapping_id'))))
            ->latest('id')->limit(self::LATEST_CHANGES)->get();
    }
}
