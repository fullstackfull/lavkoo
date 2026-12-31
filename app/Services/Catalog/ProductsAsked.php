<?php

namespace App\Services\Catalog;

use App\Contracts\Repositories\ProductRepositoryInterface;
use App\Services\Fulfillment\ProductSource;
use App\Utils\ProductManager;
use Illuminate\Http\Request;

/** Which products a request of the product list is about: those that were ticked, or all that its search and filters leave. */
final class ProductsAsked
{
    /** What the list is narrowed by, by the names of its address. */
    public const NAMES = [
        'searchValue', 'shelf', 'filter_product_types', 'product_status', 'filter_brand_ids', 'filter_category_ids', 'filter_sub_category_ids',
        'filter_sub_sub_category_ids', 'filter_storefront_countries', 'filter_fulfillment_sources',
    ];

    public const TICKED = 'chosen';

    public function __construct(private readonly ProductRepositoryInterface $products)
    {
    }

    /** @return array<string, mixed> */
    public static function filters(Request $request, string $type): array
    {
        return [
            'added_by' => $type,
            'status' => $request['status'],
            'request_status' => $request['request_status'],
            'seller_id' => $request['seller_id'],
            'filter_sort_by' => $request['filter_sort_by'] ?? 'latest',
            'filter_category_ids' => $request['filter_category_ids'] ?? [],
            'filter_sub_category_ids' => $request['filter_sub_category_ids'] ?? [],
            'filter_sub_sub_category_ids' => $request['filter_sub_sub_category_ids'] ?? [],
            // The execution source, beside the country (C-01). Empty while the column has not been added, so nothing is narrowed then.
            'fulfillment_sources' => ProductSource::filterOf($request['filter_fulfillment_sources'] ?? null),
            'shelf' => ProductShelf::asked(state: $request['shelf']),
        ];
    }

    /** @return list<int> the shop's own products that are asked for, within the countries of whoever asks */
    public function ofTheShop(Request $request): array
    {
        $ticked = array_values(array_filter(array_map(intval(...), explode(',', (string) $request->input(self::TICKED)))));

        return $ticked !== []
            ? $this->products->getIdsOfTheWebList(filters: ['added_by' => 'in_house'], whereIn: ['id' => $ticked])
            : $this->products->getIdsOfTheWebList(
                searchValue: $request->string('searchValue')->toString() ?: null,
                filters: ['filter_sort_by' => null] + self::filters(request: $request, type: 'in_house'),
                whereIn: ProductManager::getSortFilterWhereInArrays(request: $request),
            );
    }
}
