<?php

namespace App\Repositories;

use App\Enums\PagedList;
use App\Contracts\Repositories\CustomerRepositoryInterface;
use App\Models\CustomerMarketLoyaltyAccount;
use App\Models\User;
use App\Services\Customer\CustomersByTheirOrders;
use App\Services\Marketplace\CustomersASellerMayServe;
use App\Utils\DateRangeFilter;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class CustomerRepository implements CustomerRepositoryInterface
{
    public function __construct(
        private readonly User $user,
    )
    {
    }

    public function add(array $data): string|object
    {
        return $this->user->create($data);
    }

    /** `$servedBySeller` is the shop whose own screen is asking: somebody else's customer is answered as an id nobody has. */
    public function getFirstWhere(array $params, array $relations = [], ?int $servedBySeller = null): ?Model
    {
        $customers = $this->user->with($relations)->where($params);
        app(CustomersASellerMayServe::class)->narrow(customers: $customers, sellerId: $servedBySeller);

        return $customers->first();
    }

    public function getByIdentity(array $filters = []): ?Model
    {
        return $this->user
            ->when(isset($filters['phone']) && $filters['phone'], function ($query) use ($filters) {
                return $query->where(['phone' => $filters['phone']]);
            })
            ->when(isset($filters['email']) && $filters['email'], function ($query) use ($filters) {
                return $query->where(['email' => $filters['email']]);
            })
            ->when(isset($filters['identity']) && $filters['identity'], function ($query) use ($filters) {
                return $query->orWhere(function ($query) use ($filters) {
                    return $query->whereNotNull('email')->where(['email' => $filters['identity']]);
                });
            })
            ->when(isset($filters['identity']) && $filters['identity'], function ($query) use ($filters) {
                return $query->orWhere(function ($query) use ($filters) {
                    return $query->whereNotNull('phone')->where(['phone' => $filters['identity']]);
                });
            })->first();
    }

    public function getList(array $orderBy = [], array $relations = [], int|string $dataLimit = DEFAULT_DATA_LIMIT, ?int $offset = null): Collection|LengthAwarePaginator
    {
        $query = $this->user->with($relations)->when(!empty($orderBy), function ($query) use ($orderBy) {
            $query->orderBy(array_key_first($orderBy), array_values($orderBy)[0]);
        });

        return $dataLimit == 'all' ? $query->get() : $query->paginate($dataLimit);
    }

    public function getListWhere(array $orderBy = [], ?string $searchValue = null, array $filters = [], array $relations = [], int|string $dataLimit = DEFAULT_DATA_LIMIT, ?int $offset = null): Collection|LengthAwarePaginator
    {
        $query = $this->user->with($relations)
            ->when(empty($filters['withCount']), function ($query) use ($filters) {
                $filters = array_filter($filters, function ($key) {
                    return $key !== 'avoid_walking_customer';
                }, ARRAY_FILTER_USE_KEY);
                return $query->where($filters);
            })
            ->when($searchValue, function ($query) use ($searchValue) {
                $query->where(function ($query) use ($searchValue) {
                    $query->orWhere('f_name', 'like', "%$searchValue%")
                        ->orWhere('l_name', 'like', "%$searchValue%")
                        ->orWhere('phone', 'like', "%$searchValue%")
                        ->orWhere('email', 'like', "%$searchValue%");
                });
            })
            ->when(isset($filters['withCount']), function ($query) use ($filters) {
                return $query->withCount($filters['withCount']);
            })
            ->when(isset($filters['avoid_walking_customer']) && $filters['avoid_walking_customer'] == 1, fn ($query) => $query->withoutTheTillsOwnAccount())
            ->when(!empty($orderBy), function ($query) use ($orderBy) {
                $query->orderBy(array_key_first($orderBy), array_values($orderBy)[0]);
            });
        return $dataLimit == 'all' ? $query->get() : $query->paginate($dataLimit)->appends(['searchValue' => $searchValue]);
    }

    public function getCountForDashboard(?Carbon $startDate, ?Carbon $endDate): int
    {
        return $this->user->withoutTheTillsOwnAccount()
            ->when($startDate && $endDate, function ($q) use ($startDate, $endDate) {
                $q->whereBetween('created_at', [$startDate, $endDate]);
            })
            ->count();
    }

    public function getListWhereBetween(array $orderBy = [], ?string $searchValue = null, array $filters = [], array $relations = [], ?string $whereBetween = null, array $whereBetweenFilters = [], int|string|null $takeItem = null, int|string $dataLimit = DEFAULT_DATA_LIMIT, ?int $offset = null, array|object $appends = []): Collection|LengthAwarePaginator
    {
        $orderedBetween = DateRangeFilter::fromMDY(value: $filters['order_date'] ?? null);

        $query = $this->user
            ->with($relations)
            ->when($searchValue, function ($query) use ($searchValue) {
                $query->where(function ($q) use ($searchValue) {
                    $q->orWhere('email', 'like', "%$searchValue%")
                        ->orWhere('phone', 'like', "%$searchValue%")
                        ->orWhere('f_name', 'like', "%$searchValue%")
                        ->orWhere('l_name', 'like', "%$searchValue%")
                        ->orWhereRaw("CONCAT(f_name, ' ', l_name) LIKE ?", ["%$searchValue%"]);
                })->where('email', '!=', 'abc@gm.com');
            })
            ->when($orderedBetween, function ($query) use ($orderedBetween) {
                return $query->whereHas('orders', function ($query) use ($orderedBetween) {
                    $query->whereBetween('created_at', $orderedBetween);
                });
            })
            ->when(isset($filters['is_active']) && in_array($filters['is_active'], ['0', '1']), function ($query) use ($filters) {
                return $query->where('is_active', $filters['is_active']);
            })
            ->when(in_array($filters['buys'] ?? null, CustomersByTheirOrders::ALL, true), function ($query) use ($filters) {
                return CustomersByTheirOrders::narrow(customers: $query, standing: $filters['buys']);
            })
            ->when(!empty($whereBetween) && !empty($whereBetweenFilters), function ($query) use ($whereBetween, $whereBetweenFilters) {
                $query->whereBetween($whereBetween, $whereBetweenFilters);
            })
            ->when(isset($filters['sort_by']) && in_array($filters['sort_by'], ['asc', 'desc']), function ($query) use ($filters) {
                return $query->orderBy('created_at', $filters['sort_by']);
            })
            ->when(isset($filters['sort_by']) && $filters['sort_by'] == 'order_amount', function ($query) use ($filters) {
                return $query->withSum('orders', 'order_amount')->orderBy('orders_sum_order_amount', 'desc');
            })
            ->when(isset($filters['avoid_walking_customer']) && $filters['avoid_walking_customer'] == 1, fn ($query) => $query->withoutTheTillsOwnAccount())
            ->when(!empty($orderBy), function ($query) use ($orderBy) {
                $query->when(isset($orderBy['orders_count']), fn ($query) => $query->withCount('orders'));
                foreach ($orderBy as $column => $direction) {
                    $query->orderBy($column, $direction);
                }
            });

        if (!empty($takeItem) && $dataLimit == 'all') {
            return $query->limit((int) $takeItem)->get();
        } else if (!empty($takeItem) && $dataLimit != 'all') {
            $allResults = $query->limit((int) $takeItem)->get();
            $page = request('page') ?? 1;
            $perPage = PagedList::sizeOrTheShopsDefault(asked: $dataLimit);
            $paginator = new LengthAwarePaginator(
                items: $allResults->forPage($page, $perPage)->values(),
                total: $allResults->count(),
                perPage: $perPage,
                currentPage: $page,
                options: ['path' => request()->url(), 'query' => request()->query()]);
            return $paginator->appends($appends);
        }
        return $dataLimit == 'all' ? $query->get() : $query->paginate($dataLimit)->appends($appends);
    }

    public function getListWhereNotIn(array $ids = [], array $relations = [], int|string $dataLimit = DEFAULT_DATA_LIMIT, ?int $offset = null, ?int $servedBySeller = null): Collection|LengthAwarePaginator
    {
        $customers = $this->user->whereNotIn('id', $ids);
        app(CustomersASellerMayServe::class)->narrow(customers: $customers, sellerId: $servedBySeller);

        return $customers->get();
    }

    public function update(string $id, array $data): bool
    {
        $user = $this->user->find($id);

        return $user ? $user->update($data) : false;
    }

    public function updateWhere(array $params, array $data): bool
    {
        $this->user->where($params)->update($data);
        return true;
    }

    public function updateOrCreate(array $params, array $data): mixed
    {
        return $this->user->updateOrCreate($params, $data);
    }

    public function delete(array $params): bool
    {
        $this->user->where($params)->delete();
        return true;
    }

    /**
     * The picker list of customers: id and a label, for the admin screens and for a seller's.
     *
     * `$servedBySeller` is the shop whose own screen is asking, and the seller screens are the only callers that pass one. Narrowing a
     * SELLER's lookup to the customers that shop may be shown is {@see CustomersASellerMayServe}'s rule and its switch; while that switch
     * is off, and for every admin caller, this reads the whole table exactly as it always has.
     */
    public function getCustomerNameList(object $request, array|object|null $skipIds = [], int|string $dataLimit = DEFAULT_DATA_LIMIT, ?int $servedBySeller = null): object
    {
        $searchValue = searchTerms($request['searchValue'] ?? null);
        $customers = $this->user->with('storage');
        app(CustomersASellerMayServe::class)->narrow(customers: $customers, sellerId: $servedBySeller);

        return $customers
            ->when(!empty($skipIds) && count($skipIds) > 0, function ($query) use ($skipIds) {
                $query->whereNotIn('id', $skipIds);
            })
            ->when(isset($request['avoid_walking_customer']) && $request['avoid_walking_customer'] == 1, fn ($query) => $query->withoutTheTillsOwnAccount())
            ->when($searchValue, function ($query) use ($searchValue) {
                $query->where(function ($query) use ($searchValue) {
                    foreach ($searchValue as $value) {
                        $query->orWhere('f_name', 'like', "%$value%")
                            ->orWhere('l_name', 'like', "%$value%")
                            ->orWhere('phone', 'like', "%$value%");
                    }
                });
            })
            ->when($dataLimit != "all", function ($query) use ($dataLimit) {
                return $query->limit($dataLimit);
            })->get([DB::raw("id, IF(id <> '0', CONCAT(f_name, ' ', COALESCE(l_name, ''), ' (', phone ,')'), CONCAT(f_name, ' ', COALESCE(l_name, ''))) as text")])
            ->each(static fn (User $customer): User => $customer->setAttribute('text', nameForItsReaders($customer->text)));
    }

    /**
     * One statement, so the rows and the two totals they carry describe the same moment. No index covers `loyalty_point`, so the statement
     * reads the whole table twice, once for the totals and once for the rows, and keeps no more than `$dataLimit` rows of it.
     */
    public function getListWithPointsBelowZero(int $dataLimit): Collection
    {
        $inAll = $this->user->newQuery()
            ->where('loyalty_point', '<', 0)
            ->selectRaw('COUNT(*) AS customers_below_zero, SUM(loyalty_point) AS points_below_zero');

        return $this->user
            ->crossJoinSub($inAll, 'in_all')
            ->where('loyalty_point', '<', 0)
            ->orderBy('loyalty_point')
            ->orderBy('id')
            ->limit($dataLimit)
            ->get(['id', 'f_name', 'l_name', 'loyalty_point', 'customers_below_zero', 'points_below_zero']);
    }

    public function getListWithPointsBelowZeroInACountry(int $dataLimit, array $listedMarkets): Collection
    {
        $accounts = CustomerMarketLoyaltyAccount::query()->whereIn('market', $listedMarkets);
        $heldThere = (clone $accounts)->groupBy('customer_id')->selectRaw('customer_id, SUM(points) AS held');

        // What a customer holds outside the listed countries is the one column less what is kept in them.
        $belowZero = $this->user->newQuery()
            ->leftJoinSub($heldThere, 'held_there', 'held_there.customer_id', '=', 'users.id')
            ->whereRaw('ROUND(COALESCE(users.loyalty_point, 0) - COALESCE(held_there.held, 0), 10) < 0')
            ->selectRaw("users.id AS customer_id, '' AS market, ROUND(COALESCE(users.loyalty_point, 0) - COALESCE(held_there.held, 0), 10) AS points")
            ->toBase()
            ->unionAll((clone $accounts)->where('points', '<', 0)->select(['customer_id', 'market', 'points'])->toBase());

        $inAll = DB::query()->fromSub(clone $belowZero, 'counted')
            ->selectRaw('COUNT(DISTINCT counted.customer_id) AS customers_below_zero, SUM(counted.points) AS points_below_zero');

        return $this->user->newQuery()
            ->joinSub($belowZero, 'below_zero', 'below_zero.customer_id', '=', 'users.id')
            ->crossJoinSub($inAll, 'in_all')
            ->orderBy('below_zero.points')
            ->orderBy('users.id')
            ->limit($dataLimit)
            ->get(['users.id', 'f_name', 'l_name', 'below_zero.market', 'below_zero.points', 'customers_below_zero', 'points_below_zero']);
    }

    public function deleteAuthAccessTokens(string|int $id, string|int|null $exceptTokenId = null): bool
    {
        DB::table('oauth_access_tokens')->where('user_id', $id)
            ->when($exceptTokenId !== null, static fn ($query) => $query->where('id', '!=', $exceptTokenId))
            ->delete();
        return true;
    }
}
