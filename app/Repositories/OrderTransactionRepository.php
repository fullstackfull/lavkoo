<?php

namespace App\Repositories;

use App\Contracts\Repositories\OrderTransactionRepositoryInterface;
use App\Models\OrderTransaction;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection as BaseCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class OrderTransactionRepository implements OrderTransactionRepositoryInterface
{
    public function __construct(private readonly OrderTransaction $orderTransaction)
    {
    }

    public function getByStatusExcept(string $status, array $relations = [], int $paginateBy = DEFAULT_DATA_LIMIT): Collection|array|LengthAwarePaginator
    {
        return $this->orderTransaction->with($relations)->whereNotIn('status', [$status])->paginate($paginateBy);
    }


    public function add(array $data): string|object
    {
        return $this->orderTransaction->create($data);
    }

    public function getFirstWhere(array $params, array $relations = []): ?Model
    {
        return $this->orderTransaction->with($relations)->where($params)->first();
    }

    public function getList(array $orderBy = [], array $relations = [], int|string $dataLimit = DEFAULT_DATA_LIMIT, ?int $offset = null): Collection|LengthAwarePaginator
    {
        $query = $this->orderTransaction->with($relations)->when(!empty($orderBy), function ($query) use ($orderBy) {
            $query->orderBy(array_key_first($orderBy), array_values($orderBy)[0]);
        });

        return $dataLimit == 'all' ? $query->get() : $query->paginate($dataLimit);
    }

    public function getListWhere(array $orderBy = [], ?string $searchValue = null, array $filters = [], array $relations = [], int|string $dataLimit = DEFAULT_DATA_LIMIT, ?int $offset = null): Collection|LengthAwarePaginator
    {
        $query = $this->askedFor(searchValue: $searchValue, filters: $filters)->with($relations)
            ->when(!empty($orderBy), function ($query) use ($orderBy) {
                $query->orderBy(array_key_first($orderBy), array_values($orderBy)[0]);
            });
        unset($filters['created_between']);
        $filters += ['searchValue' => $searchValue];
        return $dataLimit == 'all' ? $query->get() : $query->paginate($dataLimit)->appends($filters);
    }

    public function getSumsByCurrency(?string $searchValue = null, array $filters = []): BaseCollection
    {
        $whatMoneyItIs = Schema::hasColumns($this->orderTransaction->getTable(), ['currency_code', 'currency_rate']) ? ['currency_code', 'currency_rate'] : [];

        return $this->askedFor(searchValue: $searchValue, filters: $filters)->toBase()
            ->select($whatMoneyItIs)
            ->selectRaw('COUNT(*) AS sales, SUM(order_amount) AS order_amount, SUM(seller_amount) AS seller_amount, SUM(admin_commission) AS admin_commission, SUM(delivery_charge) AS delivery_charge, SUM(tax) AS tax')
            ->when($whatMoneyItIs, fn ($query) => $query->groupBy($whatMoneyItIs))
            ->orderByDesc('sales')
            ->get()
            ->where('sales', '>', 0)
            ->values();
    }

    private function askedFor(?string $searchValue, array $filters): Builder
    {
        return $this->orderTransaction->newQuery()
            ->when(isset($filters['seller_is']), function ($query) use ($filters) {
                return $query->where('seller_is', $filters['seller_is']);
            })
            ->when(isset($filters['seller_id']), function ($query) use ($filters) {
                return $query->where('seller_id', $filters['seller_id']);
            })
            ->when(isset($filters['customer_id']) && $filters['customer_id'] != 'all', function ($query) use ($filters) {
                return $query->where('customer_id', $filters['customer_id']);
            })
            ->when(isset($filters['status']) && $filters['status'] != 'all', function ($query) use ($filters) {
                return $query->where('status', $filters['status']);
            })
            ->when(isset($filters['created_between']), function ($query) use ($filters) {
                return $query->whereBetween('created_at', $filters['created_between']);
            })
            ->when($searchValue, function ($query) use ($searchValue) {
                $query->where(function ($query) use ($searchValue) {
                    $query->where('order_id', 'like', "%$searchValue%")
                        ->orWhere('transaction_id', 'like', "%$searchValue%");
                });
            });
    }

    /**
     * The date expressions each grouping may select, and they are exactly the expressions it groups by.
     *
     * This used to select all four (year, month, day and the day's name) whatever the grouping, which a server with
     * ONLY_FULL_GROUP_BY refuses with error 1055 on `order_transactions.created_at` -- and which left the unselected
     * parts functionally undetermined on a server that answers anyway. Nothing reads them: every caller hands the rows
     * to {@see \App\Services\DashboardService::getDateWiseAmount()} (or its USD twin), which reads `sums` and the one
     * key it grouped by. So the columns are the group's own, and the figures are the same figures.
     */
    private const DATE_PARTS_OF_GROUPING = [
        'month' => 'YEAR(created_at) year, MONTH(created_at) month',
        'day' => 'MONTH(created_at) month, DAY(created_at) day',
        'day_of_week' => 'DAYNAME(created_at) day_of_week',
    ];

    /** @var array<string, list<string>> the aliases above, which is what the GROUP BY names */
    private const COLUMNS_OF_GROUPING = [
        'month' => ['year', 'month'],
        'day' => ['month', 'day'],
        'day_of_week' => ['day_of_week'],
    ];

    public function getListWhereBetween(array $filters = [], ?string $selectColumn = null, ?string $whereBetween = null, ?string $groupBy = null, array $whereBetweenFilters = [], array $relations = [], int|string $dataLimit = DEFAULT_DATA_LIMIT, ?int $offset = null): Collection|LengthAwarePaginator
    {
        $groupColumns = self::COLUMNS_OF_GROUPING[$groupBy] ?? [];

        return $this->orderTransaction->with($relations)->where($filters)
            ->when($selectColumn == 'seller_amount', function ($query) use ($groupBy) {
                $query->select($this->sumOfTheGroup(sum: 'IFNULL(sum(seller_amount),0) as sums', groupBy: $groupBy));
            })
            ->when($selectColumn == 'admin_commission', function ($query) use ($groupBy) {
                $query->select($this->sumOfTheGroup(sum: 'IFNULL(sum(admin_commission),0) as sums', groupBy: $groupBy));
            })
            ->whereBetween($whereBetween, $whereBetweenFilters)
            ->when($groupColumns, function ($query) use ($groupColumns) {
                return $query->groupBy($groupColumns);
            })
            ->get();
    }

    /** @return list<\Illuminate\Contracts\Database\Query\Expression> the aggregate, and the date parts of this grouping and no others */
    private function sumOfTheGroup(string $sum, ?string $groupBy): array
    {
        $dateParts = self::DATE_PARTS_OF_GROUPING[$groupBy] ?? null;

        return $dateParts === null ? [DB::raw($sum)] : [DB::raw($sum), DB::raw($dateParts)];
    }

    public function update(string $id, array $data): bool
    {
        return $this->orderTransaction->where(['id' => $id])->update($data);
    }

    public function delete(array $params): bool
    {
        $this->orderTransaction->where($params)->delete();
        return true;
    }

    public function getCommissionEarningStatisticsData(?string $sellerIs = null, array $dataRange = [], array $groupBy = [], int $dateStart = 1, int $dateEnd = 12): array
    {
        $commissionEarningStatisticsData = [];
        $commissionEarnings = $this->orderTransaction
            ->when(isset($sellerIs), function ($query) use ($sellerIs) {
                return $query->where('seller_is', $sellerIs);
            })
            ->where(['status' => 'disburse'])
            ->select(DB::raw('IFNULL(sum(admin_commission),0) as sums'),
                DB::raw('YEAR(created_at) year, MONTH(created_at) month, DAY(created_at) day')
            )
            ->when($dataRange, function ($query) use ($dataRange) {
                return $query->whereBetween('created_at', [$dataRange['from'], $dataRange['to']]);
            })
            ->when($groupBy, function ($query) use ($groupBy) {
                return $query->groupby($groupBy);
            })->get()->toArray();

        if (in_array('day', $groupBy)) {
            for ($inc = $dateStart; $inc <= $dateEnd; $inc++) {
                $commissionEarningStatisticsData[$inc] = 0;
                foreach ($commissionEarnings as $match) {
                    if ($match['day'] == $inc) {
                        $commissionEarningStatisticsData[$inc] = $match['sums'];
                    }
                }
            }
        } else {
            for ($inc = $dateStart; $inc <= $dateEnd; $inc++) {
                $commissionEarningStatisticsData[$inc] = 0;
                foreach ($commissionEarnings as $match) {
                    if ($match['month'] == $inc) {
                        $commissionEarningStatisticsData[$inc] = $match['sums'];
                    }
                }
            }
        }

        return $commissionEarningStatisticsData;
    }

    public function getEarningStatisticsData(?string $sellerIs = null, array $dataRange = [], array $groupBy = [], int $dateStart = 1, int $dateEnd = 12): array
    {
        $inhouseEarningStatisticsData = [];
        $inhouseEarnings = $this->orderTransaction
            ->when(isset($sellerIs), function ($query) use ($sellerIs) {
                return $query->where('seller_is', $sellerIs);
            })
            ->where(['status' => 'disburse'])
            ->select(DB::raw('IFNULL(sum(seller_amount),0) as sums'),
                DB::raw('YEAR(created_at) year, MONTH(created_at) month, DAY(created_at) day')
            )
            ->when($dataRange, function ($query) use ($dataRange) {
                return $query->whereBetween('created_at', [$dataRange['from'], $dataRange['to']]);
            })
            ->when($groupBy, function ($query) use ($groupBy) {
                return $query->groupby($groupBy);
            })
            ->get()
            ->toArray();

        if (in_array('day', $groupBy)) {
            for ($inc = $dateStart; $inc <= $dateEnd; $inc++) {
                $inhouseEarningStatisticsData[$inc] = 0;
                foreach ($inhouseEarnings as $match) {
                    if ($match['day'] == $inc) {
                        $inhouseEarningStatisticsData[$inc] = $match['sums'];
                    }
                }
            }
        } else {
            for ($inc = $dateStart; $inc <= 12; $inc++) {
                $inhouseEarningStatisticsData[$inc] = 0;
                foreach ($inhouseEarnings as $match) {
                    if ($match['month'] == $inc) {
                        $inhouseEarningStatisticsData[$inc] = $match['sums'];
                    }
                }
            }
        }

        return $inhouseEarningStatisticsData;
    }


}
