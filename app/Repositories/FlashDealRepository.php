<?php

namespace App\Repositories;

use App\Contracts\Repositories\FlashDealRepositoryInterface;
use App\Models\FlashDeal;
use App\Services\Deals\DealsByTheirDays;
use App\Services\Storefront\StorefrontVisibility;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;

class FlashDealRepository implements FlashDealRepositoryInterface
{
    public function __construct(private readonly FlashDeal $flashDeal)
    {
    }

    public function add(array $data): string|object
    {
        return $this->flashDeal->create($data);
    }

    public function getFirstWhere(array $params, array $relations = []): ?Model
    {
        return $this->flashDeal->where($params)->first();
    }


    public function getFirstWhereWithoutGlobalScope(array $params, array $relations = []): ?Model
    {
        $query = $this->flashDeal->withoutGlobalScopes()->where($params)->with($relations);

        return StorefrontVisibility::restrict(query: $query, entityType: FlashDeal::STOREFRONT_ENTITY_TYPE)->first();
    }

    public function getList(array $orderBy = [], array $relations = [], int|string $dataLimit = DEFAULT_DATA_LIMIT, ?int $offset = null): Collection|LengthAwarePaginator
    {
        $query = $this->flashDeal->with($relations)
            ->when(!empty($orderBy), function ($query) use ($orderBy) {
                return $query->orderBy(array_key_first($orderBy),array_values($orderBy)[0]);
            });

        return $dataLimit == 'all' ? $query->get() : $query->paginate($dataLimit);
    }

    public function getListWhere(array $orderBy=[], ?string $searchValue = null, array $filters = [], array $relations = [], int|string $dataLimit = DEFAULT_DATA_LIMIT, ?int $offset = null): Collection|LengthAwarePaginator
    {
        $query = $this->flashDeal
            ->with($relations)
            ->when($searchValue, function ($query) use ($searchValue) {
                $query->where(function ($query) use ($searchValue) {
                    $query->orWhere('title', 'like', "%$searchValue%");
                });
            })
            ->when(isset($filters['flash_deal_id']), function ($query) use ($filters) {
                return $query->where(['flash_deal_id' => $filters['flash_deal_id']]);
            })
            ->when(isset($filters['deal_type']), function ($query) use ($filters) {
                return $query->where(['deal_type' => $filters['deal_type']]);
            })
            ->when(isset($filters['status']), function ($query) use ($filters) {
                return $query->where(['status' => $filters['status']]);
            })
            ->when(!empty($orderBy), function ($query) use ($orderBy) {
                $query->orderBy(array_key_first($orderBy), array_values($orderBy)[0]);
            });

        $filters += ['searchValue' => $searchValue];
        return $dataLimit == 'all' ? $query->get() : $query->paginate($dataLimit)->appends($filters);
    }

    public function update(string $id, array $data): bool
    {
        $flashDeal = $this->flashDeal->find($id);

        return $flashDeal ? $flashDeal->update($data) : false;
    }

    public function delete(array $params): bool
    {
        return $this->flashDeal->where($params)->delete();
    }




    public function getListWithRelations(array $orderBy=[], ?string $searchValue = null, array $filters = [], array $withCount = [], array $relations = [], int|string $dataLimit = DEFAULT_DATA_LIMIT, ?int $offset = null): Collection|LengthAwarePaginator
    {
        $query = $this->flashDeal
            ->with($relations)
            ->when($searchValue, function ($query) use($searchValue){
                $query->where(function ($query) use ($searchValue) {
                    $query->orWhere('title', 'like', "%$searchValue%");
                });
            })
            ->when(isset($filters['deal_type']), function ($query) use ($filters) {
                return $query->where(['deal_type'=>$filters['deal_type']]);
            })
            ->when(in_array($filters['days'] ?? null, DealsByTheirDays::ALL, true), function ($query) use ($filters) {
                return DealsByTheirDays::narrow(deals: $query, days: $filters['days']);
            })
            ->when(isset($withCount['products']), function ($query) use ($withCount) {
                return $query->withCount([$withCount['products']=> function ($query) {
                    return $query->whereHas('product',function ($query){
                        return $query->active();
                    });
                }]);
            })
            ->when(!empty($orderBy), function ($query) use ($orderBy) {
                $query->orderBy(array_key_first($orderBy),array_values($orderBy)[0]);
            });

        $filters += ['searchValue' =>$searchValue];
        return $dataLimit == 'all' ? $query->get() : $query->paginate($dataLimit)->appends($filters);
    }


}
