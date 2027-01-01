<?php

namespace App\Repositories;

use App\Contracts\Repositories\AddFundBonusCategoriesRepositoryInterface;
use App\Models\AddFundBonusCategories;
use App\Services\Markets\DayOfTheMarket;
use App\Services\Storefront\StorefrontMarketRows;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;

class AddFundBonusCategoriesRepository implements AddFundBonusCategoriesRepositoryInterface
{
    public function __construct(
        private readonly AddFundBonusCategories   $addFundBonusCategories,
    )
    {
    }

    public function add(array $data): string|object
    {
        return $this->addFundBonusCategories->create($data);
    }

    public function getFirstWhere(array $params, array $relations = []): ?Model
    {
        return $this->addFundBonusCategories->where($params)->with($relations)->first();
    }

    public function getList(array $orderBy = [], array $relations = [], int|string $dataLimit = DEFAULT_DATA_LIMIT, ?int $offset = null): Collection|LengthAwarePaginator
    {
        $query = $this->addFundBonusCategories->with($relations)
            ->when(!empty($orderBy), function ($query) use ($orderBy) {
                return $query->orderBy(array_key_first($orderBy),array_values($orderBy)[0]);
            });

        return $dataLimit == 'all' ? $query->get() : $query->paginate($dataLimit);
    }

    public function getListWhere(array $orderBy = [], ?string $searchValue = null, array $filters = [], array $relations = [], int|string $dataLimit = DEFAULT_DATA_LIMIT, ?int $offset = null): Collection|LengthAwarePaginator
    {
        $query = $this->addFundBonusCategories->where($filters)->with($relations)
            ->when($searchValue, function ($query) use($searchValue){
                $query->where('title', 'like', "%$searchValue%");
            })
            ->when(!empty($orderBy), function ($query) use ($orderBy) {
                foreach ($orderBy as $column => $direction) {
                    $query->orderBy($column, $direction);
                }
            });
        $filters += ['searchValue' =>$searchValue];
        return $dataLimit == 'all' ? $query->get() : $query->paginate($dataLimit)->appends($filters);
    }

    public function updatePastDateStatus(): void
    {
        $days = app(StorefrontMarketRows::class)->applies($this->addFundBonusCategories->getTable()) ? DayOfTheMarket::inEachAddedMarket() : [];

        $this->addFundBonusCategories->where('end_date_time', '<', now())->where('is_active', 1)
            ->when($days !== [], static fn (Builder $bonuses): Builder => $bonuses->where(static fn (Builder $others): Builder => $others
                ->whereNull(StorefrontMarketRows::COLUMN)->orWhereNotIn(StorefrontMarketRows::COLUMN, array_keys($days))))
            ->update(['is_active' => 0]);

        foreach ($days as $market => $today) {
            $this->addFundBonusCategories->where(StorefrontMarketRows::COLUMN, $market)->where('is_active', 1)->whereDate('end_date_time', '<', $today)->update(['is_active' => 0]);
        }
    }
    public function update(string $id, array $data): bool
    {
        return $this->addFundBonusCategories->where('id', $id)->update($data);
    }

    public function delete(array $params): bool
    {
        $this->addFundBonusCategories->where($params)->delete();
        return true;
    }
}
