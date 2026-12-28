<?php

namespace App\Repositories;

use App\Contracts\Repositories\HelpTopicRepositoryInterface;
use App\Models\HelpTopic;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;

class HelpTopicRepository implements HelpTopicRepositoryInterface
{
    public function __construct(
        private readonly HelpTopic $helpTopic,
    )
    {
    }

    public function add(array $data): string|object
    {
        return $this->helpTopic->create($data);
    }

    public function getFirstWhere(array $params, array $relations = []): ?Model
    {
        return $this->helpTopic->with($relations)->where($params)->first();
    }

    public function getList(array $orderBy = [], array $relations = [], int|string $dataLimit = DEFAULT_DATA_LIMIT, ?int $offset = null): Collection|LengthAwarePaginator
    {
        $query = $this->helpTopic->with($relations)
            ->when(!empty($orderBy), function ($query) use ($orderBy) {
                return $query->orderBy(array_key_first($orderBy), array_values($orderBy)[0]);
            });

        return $dataLimit == 'all' ? $query->get() : $query->paginate($dataLimit);
    }

    public function getListWhere(array $orderBy = [], ?string $searchValue = null, array $filters = [], array $relations = [], int|string $dataLimit = DEFAULT_DATA_LIMIT, ?int $offset = null): Collection|LengthAwarePaginator
    {
        $query = $this->helpTopic
            ->with($relations)
            ->when($searchValue, function ($query) use ($searchValue) {
                $query->where(function ($query) use ($searchValue) {
                    $query->where('question', 'like', "%{$searchValue}%")
                        ->orWhere('answer', 'like', "%{$searchValue}%");
                });
            })
            ->when(isset($filters['type']), function ($query) use ($filters) {
                return $query->where(['type' => $filters['type']]);
            })
            ->when(isset($filters['ranking']), function ($query) use ($filters) {
                return $query->where(['ranking' => $filters['ranking']]);
            })
            ->when(isset($filters['status']), function ($query) use ($filters) {
                return $query->where(['status' => $filters['status']]);
            })
            ->when(!empty($orderBy), function ($query) use ($orderBy) {
                $query->orderBy(key($orderBy), current($orderBy));
            })
            ->when(!isset($orderBy['id']), fn ($query) => $query->orderBy('id'));

        $filters += ['searchValue' => $searchValue];
        return $dataLimit == 'all' ? $query->get() : $query->paginate($dataLimit)->appends($filters);
    }

    public function update(string $id, array $data): bool
    {
        return $this->updateWhere(params: ['id' => $id], data: $data);
    }

    /** The apps read the questions from the cache; a query says nothing to it. */
    public function updateWhere(array $params, array $data): bool
    {
        $this->helpTopic->where($params)->update($data);
        cacheRemoveByType(type: 'help_topics');
        return true;
    }

    public function delete(array $params): bool
    {
        $this->helpTopic->where($params)->delete();
        cacheRemoveByType(type: 'help_topics');
        return true;
    }
}
