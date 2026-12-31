<?php

namespace App\Repositories;

use App\Contracts\Repositories\BrandRepositoryInterface;
use App\Models\Brand;
use App\Models\OrderDetail;
use App\Models\Product;
use App\Models\Translation;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;

class BrandRepository implements BrandRepositoryInterface
{
    public function __construct(
        private readonly Brand $brand,
        private readonly Translation      $translation,
    )
    {
    }

    public function add(array $data): string|object
    {
        return $this->brand->create($data);
    }

    public function getFirstWhere(array $params, array $relations = []): ?Model
    {
        return $this->brand->withoutGlobalScope('translate')->with($relations)->where($params)->first();
    }

    public function getList(array $orderBy = [], array $relations = [], int|string $dataLimit = DEFAULT_DATA_LIMIT, ?int $offset = null): Collection|LengthAwarePaginator
    {
        $query = $this->brand->with($relations)
            ->when(!empty($orderBy), function ($query) use ($orderBy) {
                return $query->orderBy(array_key_first($orderBy), array_values($orderBy)[0]);
            });

        return $dataLimit == 'all' ? $query->get() : $query->paginate($dataLimit);
    }

    public function getListWhere(array $orderBy = [], ?string $searchValue = null, array $filters = [], array $relations = [], int|string $dataLimit = DEFAULT_DATA_LIMIT, ?int $offset = null): Collection|LengthAwarePaginator
    {
        $query = $this->brand->when(!empty($relations), function ($query) use ($relations) {
            $query->with($relations);
        })->withCount('brandAllProducts')->when($searchValue, function ($query) use ($searchValue) {
            $brandIds = $this->translation
                ->where('translationable_type', 'App\Models\Brand')
                ->where('key', 'name')
                ->where('value', 'like', "%{$searchValue}%")
                ->pluck('translationable_id')
                ->toArray();

            $query->where(function ($q) use ($searchValue, $brandIds) {
                $q->where('name', 'like', "%{$searchValue}%")
                    ->orWhere('id', $searchValue)
                    ->orWhereIn('id', $brandIds);
            });

        })
            ->when(isset($filters['with_order_lines_count']), function ($query) {
                $query->addSelect(['order_lines_count' => OrderDetail::query()->selectRaw('count(*)')
                    ->whereIn('product_id', Product::query()->withoutGlobalScope('translate')->select('id')->whereColumn('products.brand_id', 'brands.id'))]);
            })
            ->when(isset($filters['name']), function ($query) use ($filters) {
                return $query->where(['name' => $filters['name']]);
            })
            ->when(isset($filters['status']), function ($query) use ($filters) {
                return $query->where(['status' => $filters['status']]);
            })
            ->when(!empty($orderBy), function ($query) use ($orderBy) {
                $query->orderBy(array_key_first($orderBy), array_values($orderBy)[0]);
            });
        $filters += ['searchValue' => $searchValue];
        return $dataLimit == 'all' ? $query->get() : $query->paginate($dataLimit)->appends(Arr::except($filters, 'with_order_lines_count'));
    }

    public function getListWhereIn(array $orderBy = [], ?string $searchValue = null, array $filters = [], array $whereIn = [], array $relations = [], array $nullFields = [], int|string $dataLimit = DEFAULT_DATA_LIMIT, ?int $offset = null): Collection|LengthAwarePaginator
    {
        $query = $this->brand
            ->withCount('brandAllProducts')->when($searchValue, function ($query) use ($searchValue) {
                $query->where(function ($query) use ($searchValue) {
                    $query->Where('name', 'like', "%$searchValue%")->orWhere('id', $searchValue);
                });
            })
            ->when(isset($filters['name']), function ($query) use ($filters) {
                return $query->where(['name' => $filters['name']]);
            })
            ->when(isset($filters['status']), function ($query) use ($filters) {
                return $query->where(['status' => $filters['status']]);
            })
            ->when(!empty($whereIn), function ($query) use ($whereIn) {
                foreach ($whereIn as $key => $filterIndex) {
                    $query->whereIn($key, $filterIndex);
                }
            })
            ->when(!empty($nullFields), function ($query) use ($nullFields) {
                return $query->whereNull($nullFields);
            })
            ->when(!empty($orderBy), function ($query) use ($orderBy) {
                $query->orderBy(array_key_first($orderBy), array_values($orderBy)[0]);
            });

        $filters += ['searchValue' => $searchValue];
        return $dataLimit == 'all' ? $query->get() : $query->paginate($dataLimit)->appends($filters);
    }

    public function update(string $id, array $data): bool
    {
        $brand = $this->brand->find($id);

        return $brand ? $brand->update($data) : false;
    }

    public function delete(array $params): bool
    {
        $this->brand->where($params)->get()->each->delete();
        return true;
    }

}
