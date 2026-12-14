<?php

namespace App\Repositories;

use App\Contracts\Repositories\StockClearanceProductRepositoryInterface;
use App\Models\StockClearanceProduct;
use App\Models\Translation;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;

class StockClearanceProductRepository implements StockClearanceProductRepositoryInterface
{
    public function __construct(
        private readonly StockClearanceProduct $stockClearanceProduct,
        private readonly Translation           $translation,
    )
    {
    }

    public function add(array $data): string|object
    {
        cacheRemoveByType(type: 'business_settings');
        return $this->stockClearanceProduct->create($data);
    }

    public function getFirstWhere(array $params, array $relations = []): ?Model
    {
        return $this->stockClearanceProduct->where($params)->with($relations)->first();
    }

    public function getList(array $orderBy = [], array $relations = [], int|string $dataLimit = DEFAULT_DATA_LIMIT, ?int $offset = null): Collection|LengthAwarePaginator
    {
        $query = $this->stockClearanceProduct->with($relations)
            ->when(!empty($orderBy), function ($query) use ($orderBy) {
                return $query->orderBy(array_key_first($orderBy), array_values($orderBy)[0]);
            });

        // The page the caller asked for, which this method declares and used to drop. Laravel's own resolver reads `page`,
        // and both apps send the page as `offset`, so `paginate($dataLimit)` alone answered page 1 to every scroll. `page`
        // still wins when a caller sends it, which is what the panel's "load more" endpoints send.
        return $dataLimit == 'all' ? $query->get() : $query->paginate($dataLimit, ['*'], 'page', request()->get('page', $offset));
    }

    public function getListWhere(array $orderBy = [], ?string $searchValue = null, array $filters = [], array $relations = [], int|string $dataLimit = DEFAULT_DATA_LIMIT, ?int $offset = null): Collection|LengthAwarePaginator
    {
        $query = $this->stockClearanceProduct->with($relations)
            ->when($searchValue, function ($query) use ($searchValue) {
                $product_ids = $this->translation->where('translationable_type', 'App\Models\Product')
                    ->where('key', 'name')
                    ->where('value', 'like', "%{$searchValue}%")
                    ->pluck('translationable_id');
                return $query->whereHas('product', function ($query) use ($searchValue, $product_ids) {
                    $query->where('name', 'like', "%{$searchValue}%")
                        ->orWhereIn('id', $product_ids);
                });
            })
            ->when(is_array($relations) && in_array('product', $relations), function ($query) {
                return $query->whereHas('product', function ($q) {
                    $q->active();
                });
            })
            ->when(!empty($orderBy), function ($query) use ($orderBy) {
                return $query->orderBy(array_key_first($orderBy), array_values($orderBy)[0]);
            })
            ->when(isset($filters['added_by']), function ($query) use ($filters) {
                return $query->where(['added_by' => $filters['added_by']]);
            })
            ->when(isset($filters['user_id']), function ($query) use ($filters) {
                return $query->where(['user_id' => $filters['user_id']]);
            })
            ->when(isset($filters['theme']), function ($query) use ($filters) {
                return $query->where('theme', $filters['theme']);
            })
            // The market bound of the seller API, in the vocabulary this repository takes (K-09). A clearance row carries no
            // market of its own -- it belongs to the market its product does -- so the bound arrives as the product ids the
            // request's grant reaches. `isset()` is false for null, which is what
            // `SellerMarketScope::productIdsInTheGrant()` answers while a request is not narrowed: no clause at all, and the
            // list every seller reads today.
            ->when(isset($filters['product_ids']), function ($query) use ($filters) {
                return $query->whereIn('product_id', $filters['product_ids']);
            });

        $filters += ['searchValue' => $searchValue];
        return $dataLimit == 'all' ? $query->get() : $query->paginate($dataLimit, ['*'], 'page', request()->get('page', $offset))->appends($filters);
    }

    public function update(string $id, array $data): bool
    {
        cacheRemoveByType(type: 'business_settings');
        return $this->stockClearanceProduct->where('id', $id)->update($data);
    }

    public function updateByParams(array $params, array $data): bool
    {
        cacheRemoveByType(type: 'business_settings');
        return $this->stockClearanceProduct->where($params)->update($data);
    }

    public function updateOrCreate(array $params, array $value): mixed
    {
        cacheRemoveByType(type: 'business_settings');
        return $this->stockClearanceProduct->updateOrCreate($params, $value);
    }

    /**
     * `product_ids` is the market bound and not a column: a list of ids the delete is kept to (K-09).
     *
     * The shop-wide "remove every clearance product" of the seller API passes it, because a token granted one market must not
     * take another market's rows with it; absent, which is every other caller, the delete is exactly the `where` it always was.
     */
    public function delete(array $params): bool
    {
        cacheRemoveByType(type: 'business_settings');
        $productIds = $params['product_ids'] ?? null;
        unset($params['product_ids']);

        return $this->stockClearanceProduct
            ->where($params)
            ->when($productIds !== null, fn ($query) => $query->whereIn('product_id', $productIds))
            ->delete();
    }

}
