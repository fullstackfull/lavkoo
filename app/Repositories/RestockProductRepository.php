<?php

namespace App\Repositories;

use App\Contracts\Repositories\RestockProductRepositoryInterface;
use App\Models\RestockProduct;
use App\Models\Translation;
use App\Traits\ProductTrait;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;

class RestockProductRepository implements RestockProductRepositoryInterface
{
    use ProductTrait;

    public function __construct(
        private readonly RestockProduct $restockProduct,
        private readonly Translation    $translation,
    )
    {
    }

    public function add(array $data): string|object
    {
        return $this->restockProduct->create($data);
    }

    public function getFirstWhere(array $params, array $relations = []): ?Model
    {
        return $this->restockProduct->where($params)->with($relations)->first();
    }

    public function getList(array $orderBy = [], array $relations = [], int|string $dataLimit = DEFAULT_DATA_LIMIT, ?int $offset = null): Collection|LengthAwarePaginator
    {
        $query = $this->restockProduct->with($relations)
            ->when(!empty($orderBy), function ($query) use ($orderBy) {
                return $query->orderBy(array_key_first($orderBy),array_values($orderBy)[0]);
            });

        // The page the caller asked for, which this method declares and used to drop. Laravel's own resolver reads `page`,
        // and both apps send the page as `offset`, so `paginate($dataLimit)` alone answered page 1 to every scroll. `page`
        // still wins when a caller sends it, which is what the panel's "load more" endpoints send.
        return $dataLimit == 'all' ? $query->get() : $query->paginate($dataLimit, ['*'], 'page', request()->get('page', $offset));
    }

    public function getListWhere(array $orderBy = [], ?string $searchValue = null, array $filters = [], array $relations = [], int|string $dataLimit = DEFAULT_DATA_LIMIT, ?int $offset = null): Collection|LengthAwarePaginator
    {
        $query = $this->restockProduct
            ->with($relations)
            ->withCount(['restockProductCustomers'])
            ->when(isset($filters['added_by']), function ($query) use ($filters) {
                $query->whereHas('product', function ($query) use ($filters) {
                    $query->when($this->isAddedByInHouse(addedBy: $filters['added_by']), function ($query) {
                        return $query->where(['added_by' => 'admin']);
                    })->when(!$this->isAddedByInHouse(addedBy: $filters['added_by']), function ($query) use ($filters) {
                        return $query->where(['added_by' => 'seller'])
                            ->when(isset($filters['seller_id']) && $filters['seller_id'] != 'all', function ($query) use ($filters) {
                                return $query->where(['user_id' => $filters['seller_id']]);
                            });
                    });
                });
            })
            ->when(isset($filters['customer_id']), function ($query) use ($filters) {
                $query->whereHas('restockProductCustomers', function ($query) use ($filters) {
                    return $query->where('customer_id', $filters['customer_id']);
                })->whereHas('product', function ($query) {
                    return $query->active();
                })->with('product', function ($query) {
                    return $query->active()->withCount(['reviews' => function ($query) {
                        return $query->active()->whereNull('delivery_man_id');
                    }]);
                });
            })
            ->when(isset($filters['product_id']), function ($query) use ($filters) {
                return $query->where(['product_id' => $filters['product_id']]);
            })->when(isset($filters['variant']) && !empty($filters['variant']), function ($query) use ($filters) {
                return $query->where(['variant' => $filters['variant']]);
            })
            ->when(!empty($orderBy), function ($query) use ($orderBy) {
                $query->orderBy(array_key_first($orderBy), array_values($orderBy)[0]);
            });

        $filters += ['searchValue' => $searchValue];
        return $dataLimit == 'all' ? $query->get() : $query->paginate($dataLimit, ['*'], 'page', request()->get('page', $offset))->appends($filters);
    }

    public function getListWhereBetween(array $orderBy = [], ?string $searchValue = null, array $filters = [], array $relations = [], ?string $whereBetween = null, array $whereBetweenFilters = [], int|string|null $takeItem = null, int|string $dataLimit = DEFAULT_DATA_LIMIT, ?int $offset = null): Collection|LengthAwarePaginator
    {
        $query = $this->restockProduct
            ->with($relations)
            ->withCount(['restockProductCustomers'])
            ->when(is_array($relations) && in_array('product', $relations), function ($query) use ($filters) {
                $query->whereHas('product', function ($query) use ($filters) {
                    return $query->withCount(['reviews' => function ($query) {
                        $query->active()->whereNull('delivery_man_id');
                    }]);
                });
            })
            ->when(isset($filters['added_by']), function ($query) use ($filters) {
                $query->whereHas('product', function ($query) use ($filters) {
                    $query->when($this->isAddedByInHouse(addedBy: $filters['added_by']), function ($query) {
                        return $query->where(['added_by' => 'admin']);
                    })->when(!$this->isAddedByInHouse(addedBy: $filters['added_by']), function ($query) use ($filters) {
                        return $query->where(['added_by' => 'seller'])
                            ->when(isset($filters['seller_id']) && $filters['seller_id'] != 'all', function ($query) use ($filters) {
                                return $query->where(['user_id' => $filters['seller_id']]);
                            });
                    })->withCount(['reviews' => function ($query) {
                        $query->active()->whereNull('delivery_man_id');
                    }]);
                });
            })
            // The kinds asked for of one product: `getListWhere()` always read this filter, and here it was passed and dropped, so the
            // window of one product marked a kind as asked for because somebody asked for the same kind of another one.
            ->when(isset($filters['product_id']), function ($query) use ($filters) {
                return $query->where('product_id', $filters['product_id']);
            })
            // The market bound of a table that carries no market: a restock request belongs to the market its product does, so
            // the caller names the products its grant reaches and `null` when it is not narrowed at all. Beside the shop clause
            // above because it answers the other half of the same question -- whose request is this (K-09).
            ->when(is_array($filters['product_ids'] ?? null), function ($query) use ($filters) {
                return $query->whereIn('product_id', $filters['product_ids']);
            })
            ->when(isset($filters['brand_ids']) && !empty($filters['brand_ids']), function ($query) use ($filters) {
                $query->whereHas('product', function ($query) use ($filters) {
                    return $query->whereIn('brand_id', $filters['brand_ids']);
                });
            })
            ->when(!empty($searchValue), function ($query) use ($searchValue, $filters) {
                $query->whereHas('product', function ($query) use ($searchValue, $filters) {
                    $productIds = $this->translation->where('translationable_type', 'App\Models\Product')
                        ->where('key', 'name')
                        ->where('value', 'like', "%{$searchValue}%")
                        ->pluck('translationable_id');

                    return $query->where(function ($query) use ($searchValue, $productIds) {
                        $query->where('name', 'like', "%{$searchValue}%")
                            ->orWhere('code', 'like', "%{$searchValue}%")
                            ->orWhereIn('id', $productIds);
                    })
                        ->when(isset($filters['added_by']) && !$this->isAddedByInHouse($filters['added_by']), function ($query) use ($filters) {
                            $query->where(['added_by' => 'seller'])
                                ->when(isset($filters['seller_id']), function ($query) use ($filters) {
                                    return $query->where(['user_id' => $filters['seller_id']]);
                                });
                        })
                        ->when(isset($filters['added_by']) && $this->isAddedByInHouse($filters['added_by']), function ($query) {
                            $query->where(['added_by' => 'admin']);
                        });
                });
            })->when(!empty($whereBetween) && !empty($whereBetweenFilters), function ($query) use ($whereBetween, $whereBetweenFilters) {
                $query->whereBetween($whereBetween, $whereBetweenFilters);
            })->when(isset($filters['brand_id']) && $filters['brand_id'] != 'all', function ($query) use ($filters) {
                $query->whereHas('product', function ($query) use ($filters) {
                    return $query->where('brand_id', $filters['brand_id']);
                });
            })->when(isset($filters['category_id']) && $filters['category_id'] != 'all', function ($query) use ($filters) {
                $query->whereHas('product', function ($query) use ($filters) {
                    return $query->where('category_id', $filters['category_id']);
                });
            })->when(isset($filters['sub_category_id']) && $filters['sub_category_id'] != 'all', function ($query) use ($filters) {
                $query->whereHas('product', function ($query) use ($filters) {
                    return $query->where('sub_category_id', $filters['sub_category_id']);
                });
            })->when(!empty($orderBy), function ($query) use ($orderBy) {
                $query->orderBy(array_key_first($orderBy), array_values($orderBy)[0]);
            });
        return $dataLimit == 'all' ? $query->get() : $query->paginate($dataLimit, ['*'], 'page', request()->get('page', $offset))->appends($filters);
    }

    public function update(string $id, array $data): bool
    {
        return $this->restockProduct->where('id', $id)->update($data);
    }

    public function updateByParams(array $params, array $data): bool
    {
        return $this->restockProduct->where($params)->update($data);
    }

    public function updateOrCreate(array $params, array $value): mixed
    {
        return $this->restockProduct->updateOrCreate($params, $value);
    }

    public function delete(array $params): bool
    {
        return $this->restockProduct->where($params)->delete();
    }

}
