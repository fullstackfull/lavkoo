<?php

namespace App\Repositories;

use App\Contracts\Repositories\RobotsMetaContentRepositoryInterface;
use App\Models\RobotsMetaContent;
use App\Services\Storefront\StorefrontMarketRows;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class RobotsMetaContentRepository implements RobotsMetaContentRepositoryInterface
{
    private const TABLE = 'robots_meta_contents';

    public function __construct(
        private readonly RobotsMetaContent $robotsMetaContent,
        private readonly StorefrontMarketRows $marketRows,
    )
    {
    }

    /**
     * Where every read of this table starts: the rows of the market being served.
     *
     * A row carries one page's title, description, canonical address and indexing directives, so a row read by the wrong market puts another shop's
     * words -- and another shop's canonical -- on this one. The rule is `StorefrontMarketRows`' and not written out here: the default storefront reads
     * its own rows AND the unmarked ones, every other market reads only rows that name it, and while `gcc.storefronts.enabled` is off or before the
     * column exists NOTHING is narrowed, so this is the query this repository has always made. Here rather than at the 24 call sites that read these
     * rows, because 24 copies of one rule is how 24 call sites come to disagree.
     *
     * @return Builder<RobotsMetaContent>
     */
    private function servedHere(): Builder
    {
        return $this->marketRows->narrow($this->robotsMetaContent->newQuery(), self::TABLE);
    }

    public function add(array $data): string|object
    {
        return $this->robotsMetaContent->create($data);
    }

    public function getFirstWhere(array $params, array $relations = []): ?Model
    {
        return $this->servedHere()->where($params)->with($relations)->first();
    }

    public function getList(array $orderBy = [], array $relations = [], int|string $dataLimit = DEFAULT_DATA_LIMIT, ?int $offset = null): Collection|LengthAwarePaginator
    {
        $query = $this->servedHere()->with($relations)
            ->when(!empty($orderBy), function ($query) use ($orderBy) {
                return $query->orderBy(array_key_first($orderBy),array_values($orderBy)[0]);
            });

        return $dataLimit == 'all' ? $query->get() : $query->paginate($dataLimit);
    }

    public function getListWhere(array $orderBy = [], ?string $searchValue = null, array $filters = [], array $relations = [], int|string $dataLimit = DEFAULT_DATA_LIMIT, ?int $offset = null): Collection|LengthAwarePaginator
    {
        $query = $this->servedHere()
            ->with($relations)
            ->when(isset($filters['id']), function ($query) use ($filters) {
                return $query->where(['id' => $filters['id']]);
            })->when(isset($filters['page_name']), function ($query) use ($filters) {
                return $query->where(['page_name' => $filters['page_name']]);
            })->when(!empty($orderBy), function ($query) use ($orderBy) {
                $query->orderBy(array_key_first($orderBy), array_values($orderBy)[0]);
            });

        $filters += ['searchValue' => $searchValue];
        return $dataLimit == 'all' ? $query->get() : $query->paginate($dataLimit)->appends($filters);
    }

    public function getListWhereNotIn(array $orderBy = [], ?string $searchValue = null, array $filters = [], array $relations = [], array $nullFields = [], array $whereNotIn = [], int|string $dataLimit = DEFAULT_DATA_LIMIT, ?int $offset = null): Collection|LengthAwarePaginator
    {
        $query = $this->servedHere()->when($whereNotIn, function ($query) use ($whereNotIn) {
            foreach ($whereNotIn as $key => $whereNotInIndex) {
                $query->whereNotIn($key, $whereNotInIndex);
            }
        })->when(isset($filters['id']), function ($query) use ($filters) {
            return $query->where(['id' => $filters['id']]);
        })->when(isset($filters['page_name']), function ($query) use ($filters) {
            return $query->where(['page_name' => $filters['page_name']]);
        })->when(!empty($orderBy), function ($query) use ($orderBy) {
            $query->orderBy(array_key_first($orderBy), array_values($orderBy)[0]);
        });

        $filters += ['searchValue' => $searchValue];
        return $dataLimit == 'all' ? $query->get() : $query->paginate($dataLimit)->appends($filters);
    }

    public function update(string $id, array $data): bool
    {
        return $this->robotsMetaContent->find($id)->update($data);
    }

    public function updateByParams(array $params, array $data): bool
    {
        return $this->robotsMetaContent->where($params)->update($data);
    }

    public function updateOrInsert(array $params, array $data): bool
    {
        $robotsMetaContent = $this->robotsMetaContent->firstOrNew($params);
        $robotsMetaContent->fill($data);
        $robotsMetaContent->save();
        return true;
    }

    public function delete(array $params): bool
    {
        return $this->robotsMetaContent->where($params)->delete();
    }

}
