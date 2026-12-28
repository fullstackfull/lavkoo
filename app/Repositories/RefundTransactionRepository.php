<?php

namespace App\Repositories;

use App\Contracts\Repositories\RefundTransactionRepositoryInterface;
use App\Models\RefundTransaction;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection as SupportCollection;

class RefundTransactionRepository implements RefundTransactionRepositoryInterface
{
    public function __construct(
        private readonly RefundTransaction $refundTransaction,
    )
    {
    }

    public function add(array $data): string|object
    {
        return $this->refundTransaction->create($data);
    }

    public function getFirstWhere(array $params, array $relations = []): ?Model
    {
        return $this->refundTransaction->where($params)->with($relations)->first();
    }

    public function getList(array $orderBy = [], array $relations = [], int|string $dataLimit = DEFAULT_DATA_LIMIT, ?int $offset = null): Collection|LengthAwarePaginator
    {
        $query = $this->refundTransaction->with($relations)
            ->when(!empty($orderBy), function ($query) use ($orderBy) {
                return $query->orderBy(array_key_first($orderBy),array_values($orderBy)[0]);
            });

        return $dataLimit == 'all' ? $query->get() : $query->paginate($dataLimit);
    }

    public function getListWhere(array $orderBy = [], ?string $searchValue = null, array $filters = [], array $relations = [], int|string $dataLimit = DEFAULT_DATA_LIMIT, ?int $offset = null): Collection|LengthAwarePaginator
    {
        $query = $this->narrowed(searchValue: $searchValue, filters: $filters)->with($relations)
            ->when(!empty($orderBy), function ($query) use ($orderBy) {
                $query->orderBy(key($orderBy),current($orderBy));
            });
        $filters += ['searchValue' => $searchValue];
        return $dataLimit == 'all' ? $query->get() : $query->paginate($dataLimit)->appends($filters);
    }

    public function getSumsByDay(?string $searchValue = null, array $filters = []): SupportCollection
    {
        return $this->narrowed(searchValue: $searchValue, filters: $filters)
            ->selectRaw('currency_code, currency_rate, payment_method, DATE(created_at) as day, SUM(amount) as amount, COUNT(*) as refunds')
            ->groupBy('currency_code', 'currency_rate', 'payment_method', 'day')
            ->toBase()->get();
    }

    private function narrowed(?string $searchValue, array $filters): Builder
    {
        return $this->refundTransaction->newQuery()
            ->when(isset($filters['payment_method']),function ($query)use($filters){
                return $query->where('payment_method',$filters['payment_method']);
            })
            ->when($searchValue, function ($query) use ($searchValue) {
                $keywords = explode(' ', $searchValue);
                $query->where(function ($q) use ($keywords, $searchValue) {
                    foreach ($keywords as $value) {
                        $q->orWhere('order_id', 'like', "%{$value}%")
                            ->orWhere('refund_id', 'like', "%{$value}%");
                    }
                    $q->orWhereHas('orderDetails.product', function ($product) use ($keywords) {
                        foreach ($keywords as $value) {
                            $product->where('name', 'like', "%{$value}%");
                        }
                    });
                });
            });
    }

    public function getListWhereHas(array $orderBy = [], ?string $searchValue = null, array $filters = [], ?string $whereHas = null, array $whereHasFilters = [], array $relations = [], int|string $dataLimit = DEFAULT_DATA_LIMIT, ?int $offset = null): Collection|LengthAwarePaginator
    {
        $query = $this->refundTransaction->whereHas($whereHas, function ($query) use ($whereHasFilters) {
                return $query->when(isset($whereHasFilters['seller_is']) && $whereHasFilters['seller_is'] == 'admin', function ($query) use ($whereHasFilters) {
                    return $query->where(['seller_is' => $whereHasFilters['seller_is']]);
                })->when(isset($whereHasFilters['seller_is']) && $whereHasFilters['seller_is'] == 'seller', function ($query) use ($whereHasFilters) {
                    return $query->where(['seller_is' => $whereHasFilters['seller_is']]);
                });
            })
            ->when(isset($searchValue), function ($query) use ($searchValue) {
                $key = explode(' ', $searchValue);
                $query->where(function ($subQuery) use ($key) {
                    foreach ($key as $value) {
                        $subQuery->orWhere('order_id', 'like', "%{$value}%")
                            ->orWhere('id', 'like', "%{$value}%");
                    }
                });
            })
            ->when(isset($filters['status']), function ($query) use ($filters) {
                $query->where(['status' => $filters['status']]);
            })
            ->orderBy(key($orderBy), current($orderBy));

        $filters += ['searchValue' => $searchValue];
        return $dataLimit == 'all' ? $query->get() : $query->paginate($dataLimit)->appends($filters);
    }

    public function getFirstWhereHas(array $params, ?string $whereHas = null, array $whereHasFilters = [], array $relations = []): ?Model
    {
        return $this->refundTransaction->whereHas($whereHas, function ($query) use ($whereHasFilters) {
            $query->where($whereHasFilters);
        })->where($params)->first();
    }

    public function update(string $id, array $data): bool
    {
        $refundTransaction = $this->refundTransaction->find($id);

        return $refundTransaction ? $refundTransaction->update($data) : false;
    }

    public function updateWhere(array $params, array $data): bool
    {
        $this->refundTransaction->where($params)->update($data);
        return true;
    }

    public function delete(array $params): bool
    {
        $this->refundTransaction->where($params)->delete();
        return true;
    }
}
