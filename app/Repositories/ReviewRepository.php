<?php

namespace App\Repositories;

use App\Contracts\Repositories\ReviewRepositoryInterface;
use App\Models\Review;
use App\Utils\DateRangeFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;

class ReviewRepository implements ReviewRepositoryInterface
{

    public function __construct(private readonly Review $review)
    {
    }

    public function add(array $data): string|object
    {
        return $this->review->create($data);
    }

    public function getFirstWhere(array $params, array $relations = []): ?Model
    {
        return $this->review->where($params)->with($relations)->first();
    }

    public function getList(array $orderBy = [], array $relations = [], int|string $dataLimit = DEFAULT_DATA_LIMIT, ?int $offset = null): Collection|LengthAwarePaginator
    {
        $query = $this->review->with($relations)->when(!empty($orderBy), function ($query) use ($orderBy) {
            $query->orderBy(array_key_first($orderBy), array_values($orderBy)[0]);
        });

        return $dataLimit == 'all' ? $query->get() : $query->paginate($dataLimit);
    }

    public function getListWhere(array $orderBy = [], ?string $searchValue = null, array $filters = [], array $relations = [], int|string $dataLimit = DEFAULT_DATA_LIMIT, ?int $offset = null): Collection|LengthAwarePaginator
    {
        $query = $this->review->with($relations)
            ->when(!empty($searchValue), function ($query) use ($searchValue) {
                $query->where(function ($query) use ($searchValue) {
                    return $query->whereHas('order', function ($query) use ($searchValue) {
                        return $query->where('id', 'like', "%{$searchValue}%");
                    })->orWhere(function ($query) use ($searchValue) {
                        return $query->where('id', 'like', "%{$searchValue}%");
                    });
                });
            })
            ->when(isset($filters['from']) && !empty($filters['from']) && isset($filters['to']) && !empty($filters['to']), function ($query) use ($filters) {
                    return $query->whereBetween('created_at', [trim($filters['from']) . ' 00:00:00', trim($filters['to']) . ' 23:59:59']);
                }
            )->when(isset($filters['from']) && !empty($filters['from']) && (empty($filters['to']) || !isset($filters['to'])), function ($query) use ($filters) {
                    return $query->where('created_at', '>=', trim($filters['from']) . ' 00:00:00');
                }
            )->when(isset($filters['to']) && !empty($filters['to']) && (empty($filters['from']) || !isset($filters['from'])), function ($query) use ($filters) {
                    return $query->where('created_at', '<=', trim($filters['to']) . ' 23:59:59');
                }
            )->when(isset($filters['rating']), function ($query) use ($filters) {
                $query->where(['rating' => $filters['rating']]);
            })
            ->when(isset($filters['delivery_man_id']), function ($query) use ($filters) {
                $query->where(['delivery_man_id' => $filters['delivery_man_id']]);
            })
            ->when(isset($filters['whereNull']), function ($query) use ($filters) {
                $query->whereNull($filters['whereNull']['column']);
            })
            ->when(isset($filters['product_id']) && $filters['product_id'] != 0, function ($query) use ($filters) {
                $query->where(['product_id' => $filters['product_id']]);
            })
            ->when(isset($filters['customer_id']) && $filters['customer_id'] != 'all', function ($query) use ($filters) {
                $query->where(['customer_id' => $filters['customer_id']]);
            })
            ->when(isset($filters['order_id']) && $filters['order_id'] != 'all', function ($query) use ($filters) {
                $query->where(['order_id' => $filters['order_id']]);
            })
            ->when(isset($filters['status']), function ($query) use ($filters) {
                $query->where(['status' => $filters['status']]);
            })
            ->when(!empty($orderBy), function ($query) use ($orderBy) {
                $query->orderBy(array_key_first($orderBy), array_values($orderBy)[0]);
            });

        return $dataLimit == 'all' ? $query->get() : $query->paginate($dataLimit)->appends(['searchValue' => $searchValue]);
    }

    public function getListWhereIn(bool $globalScope = true, array $orderBy = [], ?string $searchValue = null, array $filters = [], array $whereInFilters = [], array $relations = [], array $nullFields = [], int|string $dataLimit = DEFAULT_DATA_LIMIT, ?int $offset = null): Collection|LengthAwarePaginator
    {
        $query = $this->matching(globalScope: $globalScope, searchValue: $searchValue, filters: $filters, whereInFilters: $whereInFilters, nullFields: $nullFields)
            ->with($relations)
            ->when(!empty($orderBy), function ($query) use ($orderBy) {
                return $query->orderBy(array_key_first($orderBy), array_values($orderBy)[0]);
            });

        $filters += ['searchValue' => $searchValue];
        return $dataLimit == 'all' ? $query->get() : $query->paginate($dataLimit)->appends($filters);
    }

    public function countByRating(?string $searchValue = null, array $filters = [], array $whereInFilters = [], array $nullFields = []): array
    {
        $given = $this->matching(globalScope: false, searchValue: $searchValue, filters: $filters, whereInFilters: $whereInFilters, nullFields: $nullFields)
            ->toBase()->selectRaw('rating, COUNT(*) AS many')->groupBy('rating')->pluck('many', 'rating');

        $stars = array_fill_keys([5, 4, 3, 2, 1], 0);
        foreach ($given as $star => $many) {
            // The column is a decimal, so five stars come back as "5.00000000".
            if (isset($stars[(int) $star])) {
                $stars[(int) $star] += (int) $many;
            }
        }

        return $stars;
    }

    public function getTotalAndAverage(array $filters): array
    {
        $given = $this->matching(globalScope: true, searchValue: null, filters: $filters, whereInFilters: [], nullFields: [])
            ->toBase()->selectRaw('COUNT(*) AS total, AVG(CASE WHEN status = 1 THEN rating END) AS average')->first();

        return ['total' => (int) $given->total, 'average' => (float) $given->average];
    }

    /** The reviews that were asked for, before they are ordered, counted or cut into pages. */
    private function matching(bool $globalScope, ?string $searchValue, array $filters, array $whereInFilters, array $nullFields): Builder
    {
        return $this->review->newQuery()
            ->when(isset($filters['added_by']) && $filters['added_by'] == 'seller', function ($query) use ($filters) {
                return $query->whereHas('product', function ($query) use ($filters) {
                    return $query->where('added_by', $filters['added_by']);
                });
            })
            ->when(!$globalScope, function ($query) {
                // Only the scope this flag was written for ('active', which already no-ops in a panel), named rather than "every scope
                // there is": `withoutGlobalScopes()` also strips the ones added later, and the staff country scope of the reviews is one
                // of those (GCC-14c, slice 5). A security narrowing a repository silently removes is a narrowing that is not there.
                return $query->withoutGlobalScope('active');
            })
            // The products and the customers a search found are further ways for a review to match it, beside its number, its words and the
            // names; without a search they are what the list is limited to.
            ->when(empty($searchValue), function ($query) use ($whereInFilters) {
                return $query
                    ->when(!empty($whereInFilters['product_id']), fn ($query) => $query->whereIn('product_id', $whereInFilters['product_id']))
                    ->when(!empty($whereInFilters['customer_id']), fn ($query) => $query->whereIn('customer_id', $whereInFilters['customer_id']))
                    ->when(isset($whereInFilters['product_id'], $whereInFilters['customer_id']) && empty($whereInFilters['product_id']) && empty($whereInFilters['customer_id']), fn ($query) => $query->where('id', null));
            })
            ->tap(fn (Builder $query) => DateRangeFilter::keepDays(query: $query, from: $filters['from'] ?? null, to: $filters['to'] ?? null))
            ->when(isset($filters['product_id']) && $filters['product_id'] != 0, function ($query) use ($filters) {
                return $query->where('product_id', $filters['product_id']);
            })
            ->when(isset($filters['customer_id']) && $filters['customer_id'] != 'all', function ($query) use ($filters) {
                return $query->where('customer_id', $filters['customer_id']);
            })
            ->when(isset($filters['product_user_id']), function ($query) use ($filters) {
                // A scope of this one query and not a condition beside the others: the search below is a row of alternatives, and whose
                // products they are has to hold for every one of them.
                return $query->withGlobalScope('product_user_id', function ($query) use ($filters) {
                    $query->whereHas('product', function ($query) use ($filters) {
                        return $filters['product_user_id'] == '0'
                            ? $query->where('added_by', 'admin')
                            : $query->where('user_id', $filters['product_user_id'])->where('added_by', 'seller');
                    });
                });
            })
            ->when(isset($filters['rating']), fn ($query) => $query->where('rating', $filters['rating']))
            ->when(isset($filters['is_answered']), function ($query) use ($filters) {
                // Nobody writes back to a customer who is gone, so such a review does not wait.
                return $filters['is_answered'] ? $query->whereHas('reply') : $query->whereDoesntHave('reply')->whereHas('customer');
            })
            ->when(isset($filters['status']), function ($query) use ($filters) {
                return $query->where('status', $filters['status']);
            })
            ->when(!empty($nullFields), function ($query) use ($nullFields) {
                return $query->whereNull($nullFields);
            })
            ->when(!empty($searchValue), function ($query) use ($searchValue, $whereInFilters) {
                $query->where(function ($query) use ($searchValue, $whereInFilters) {
                    return $query->whereHas('order', function ($query) use ($searchValue) {
                        return $query->where('id', 'like', "%{$searchValue}%");
                    })->orWhere(function ($query) use ($searchValue) {
                        return $query->where('id', 'like', "%{$searchValue}%");
                    })->orWhere(function ($query) use ($searchValue) {
                        return $query->where('comment', 'like', "%{$searchValue}%");
                    })->orWhereHas('product', function ($query) use ($searchValue) {
                        return $query->where('name', 'like', "%{$searchValue}%");
                    })->orWhereHas('customer', function ($query) use ($searchValue) {
                      return  $query->where('f_name', 'like', "%{$searchValue}%")
                            ->orWhere('l_name', 'like', "%{$searchValue}%")
                            ->orWhereRaw("CONCAT(f_name, ' ', l_name) LIKE ?", ["%{$searchValue}%"]);
                    })->orWhereIn('product_id', $whereInFilters['product_id'] ?? [])
                        ->orWhereIn('customer_id', $whereInFilters['customer_id'] ?? []);
                });
            });
    }

    public function getListWhereHas(string $whereHas, array $whereHasFilter, array $orderBy = [], ?string $searchValue = null, array $filters = [], array $whereInFilters = [], array $relations = [], array $nullFields = [], bool $globalScope = true, int|string $dataLimit = DEFAULT_DATA_LIMIT, ?int $offset = null): Collection|LengthAwarePaginator
    {
        $query = $this->review->with($relations)
            ->whereHas($whereHas, function ($query) use ($whereHasFilter) {
                return $query->where($whereHasFilter);
            })->when(!$globalScope, function ($query) {
                // The same reason as in getListWhereIn(): the flag strips the 'active' scope, not every scope a model will ever carry.
                return $query->withoutGlobalScope('active');
            })->when(!empty($searchValue), function ($query) use ($searchValue) {
                return  $query->whereHas('order', function ($query) use ($searchValue) {
                    return $query->where('id', 'like', "%{$searchValue}%");
                });
            })->when(!empty($whereInFilters['product_id']) && $whereInFilters['product_id'] != 0, function ($query) use ($whereInFilters) {
                return $query->whereIn('product_id', $whereInFilters['product_id']);
            })
            ->when(isset($filters['from']) && isset($filters['to']), function ($query) use ($filters) {
                return $query->whereBetween('created_at', [$filters['from'] . ' 00:00:00', $filters['to'] . ' 23:59:59']);
            })
            ->when(isset($filters['from']) && empty($filters['to']), function ($query) use ($filters) {
                return $query->where('created_at', '>=', $filters['from'] . ' 00:00:00');
            })
            ->when(empty($filters['from']) && isset($filters['to']), function ($query) use ($filters) {
                return $query->where('created_at', '<=', $filters['to'] . ' 23:59:59');
            })
            ->when(isset($filters['customer_id']) && $filters['customer_id'] != 'all', function ($query) use ($filters) {
                return $query->where('customer_id', $filters['customer_id']);
            })
            ->when(isset($filters['status']), function ($query) use ($filters) {
                return $query->where('status', $filters['status']);
            })
            ->when(!empty($nullFields), function ($query) use ($nullFields) {
                return $query->whereNull($nullFields);
            })
            ->when(!empty($orderBy), function ($query) use ($orderBy) {
                return $query->orderBy(array_key_first($orderBy), array_values($orderBy)[0]);
            });

        $filters += ['searchValue' => $searchValue];
        return $dataLimit == 'all' ? $query->get() : $query->paginate($dataLimit)->appends($filters);
    }

    public function getFirstWhereHas(array $params, ?string $whereHas = null, array $whereHasFilters = [], array $relations = []): ?Model
    {
        return $this->review->with($relations)->whereHas($whereHas, function ($query) use ($whereHasFilters) {
            $query->where($whereHasFilters);
        })->where($params)->first();
    }

    public function getCount(array $params = [], array $whereInFilters = []): int|null
    {
        return $this->review->when(!empty($whereInFilters), function ($query) use ($whereInFilters) {
            foreach ($whereInFilters as $key => $filterIndex) {
                $query->orWhereIn($key, $filterIndex);
            }
        })->count();
    }

    public function update(string $id, array $data): bool
    {
        $review = $this->review->find($id);

        return $review ? $review->update($data) : false;
    }

    public function updateWhere(array $params, array $data): bool
    {
        $this->review->where($params)->update($data);
        return true;
    }

    public function updateOrInsert(array $params, array $data): bool
    {
        $this->review->updateOrInsert($params, $data);
        return true;
    }

    public function delete(array $params): bool
    {
        $this->review->where($params)->delete();
        return true;
    }
}
