<?php

namespace App\Repositories;

use App\Contracts\Repositories\CouponRepositoryInterface;
use App\Models\Coupon;
use App\Services\Coupon\CouponsByTheirDays;
use App\Services\Coupon\CouponsOfAShop;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;

class CouponRepository implements CouponRepositoryInterface
{
    public function __construct(private readonly Coupon $coupon)
    {
    }

    public function add(array $data): string|object
    {
        cacheRemoveByType(type: 'shops');
        return $this->coupon->newInstance()->create($data);
    }

    public function getFirstWhere(array $params, array $relations = []): ?Model
    {
        return $this->coupon->with($relations)->where($params)->first();
    }

    public function getFirstWhereFilters(array $filters = [], array $relations = []): ?Model
    {
        return $this->coupon->with($relations)
            ->when(isset($filters['added_by']), function ($query) use ($filters) {
                $query->where('added_by', $filters['added_by']);
            })
            ->when(isset($filters['code']), function ($query) use ($filters) {
                $query->where('code', $filters['code']);
            })
            ->when(isset($filters['coupon_bearer']), function ($query) use ($filters) {
                $query->where('coupon_bearer', $filters['coupon_bearer']);
            })
            ->when(isset($filters['limit']), function ($query) use ($filters) {
                $query->where('limit', '>', $filters['limit']);
            })
            ->when(isset($filters['status']), function ($query) use ($filters) {
                $query->where('status', $filters['status']);
            })
            ->when(isset($filters['start_date']), function ($query) use ($filters) {
                $query->whereDate('start_date', '<=', $filters['start_date']);
            })
            ->when(isset($filters['expire_date']), function ($query) use ($filters) {
                $query->whereDate('expire_date', '>=', $filters['expire_date']);
            })
            ->first();
    }

    public function getList(array $orderBy = [], array $relations = [], int|string $dataLimit = DEFAULT_DATA_LIMIT, ?int $offset = null): Collection|LengthAwarePaginator
    {
        $query = $this->coupon->with($relations)
            ->when(!empty($orderBy), function ($query) use ($orderBy) {
                return $query->orderBy(array_key_first($orderBy), array_values($orderBy)[0]);
            });

        return $dataLimit == 'all' ? $query->get() : $query->paginate($dataLimit);
    }

    public function getListWhere(array $orderBy = [], ?string $searchValue = null, array $filters = [], array $relations = [], int|string $dataLimit = DEFAULT_DATA_LIMIT, ?int $offset = null): Collection|LengthAwarePaginator
    {
        $query = $this->coupon->with($relations)
            ->when(!empty($searchValue), function ($query) use ($searchValue) {
                return $query->where(function ($query) use ($searchValue) {
                    return $query->orWhere('title', 'like', "%{$searchValue}%")
                        ->orWhere('code', 'like', "%{$searchValue}%")
                        ->orWhere('discount_type', 'like', "%{$searchValue}%");
                });
            })
            ->when(isset($filters['added_by']) && $filters['added_by'] == 'seller', function ($query) use ($filters) {
                return CouponsOfAShop::narrowToItsList(coupons: $query, sellerId: $filters['vendorId']);
            })
            ->when(isset($filters['added_by']) && $filters['added_by'] == 'admin', function ($query) use ($filters) {
                return $query->where(['added_by' => $filters['added_by']]);
            })
            ->when(array_key_exists(key: 'id', array: $filters), function ($query) use ($filters) {
                return $query->where('id', $filters['id']);
            })
            ->when(isset($filters['status']), function ($query) use ($filters) {
                return $query->where('status', $filters['status']);
            })
            ->when(in_array($filters['days'] ?? null, CouponsByTheirDays::ALL, true), function ($query) use ($filters) {
                return CouponsByTheirDays::narrow(coupons: $query, days: $filters['days']);
            })
            ->withCount('order')
            ->when(!empty($orderBy), function ($query) use ($orderBy) {
                foreach ($orderBy as $column => $direction) {
                    $query->orderBy($column, $direction);
                }
            });
        $filters += ['searchValue' => $searchValue];
        return $dataLimit == 'all' ? $query->get() : $query->paginate($dataLimit)->appends($filters);
    }

    public function update(string $id, array $data): bool
    {
        cacheRemoveByType(type: 'shops');
        return $this->coupon->where('id', $id)->update($data);
    }

    public function delete(array $params): bool
    {
        cacheRemoveByType(type: 'shops');
        return $this->coupon->where($params)->delete();
    }
}
