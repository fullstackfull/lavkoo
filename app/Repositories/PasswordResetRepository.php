<?php

namespace App\Repositories;

use App\Contracts\Repositories\PasswordResetRepositoryInterface;
use App\Models\PasswordReset;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;

class PasswordResetRepository implements PasswordResetRepositoryInterface
{
    public function __construct(
        private readonly PasswordReset $passwordReset
    )
    {
    }

    public function add(array $data): string|object
    {
        return $this->passwordReset->create($data);
    }

    public function getFirstWhere(array $params, array $relations = []): ?Model
    {
        $query = $this->passwordReset->with($relations)->where($params);

        // Asking for a proof BY ITS TOKEN is a redemption -- the customer OTP page, the vendor reset link, the seller reset form -- and a
        // proof older than its lifetime is not one that may be redeemed (A2-05). A lookup by identity alone is the attempt counter and is
        // left alone: it must still find the row it is counting against.
        return (array_key_exists('token', $params) ? $query->withinLifetime() : $query)->first();
    }

    public function getList(array $orderBy = [], array $relations = [], int|string $dataLimit = DEFAULT_DATA_LIMIT, ?int $offset = null): Collection|LengthAwarePaginator
    {
        $query = $this->passwordReset->with($relations)
            ->when(!empty($orderBy), function ($query) use ($orderBy) {
                return $query->orderBy(array_key_first($orderBy), array_values($orderBy)[0]);
            });

        return $dataLimit == 'all' ? $query->get() : $query->paginate($dataLimit);
    }

    public function getListWhere(array $orderBy = [], ?string $searchValue = null, array $filters = [], array $relations = [], int|string $dataLimit = DEFAULT_DATA_LIMIT, ?int $offset = null): Collection|LengthAwarePaginator
    {
        $query = $this->passwordReset->with($relations)
            ->when(isset($filters['id']), function ($query) use ($filters) {
                return $query->where('id', $filters['id']);
            })
            ->when($searchValue, function ($query) use ($searchValue) {
                $query->where('id', 'like', "%$searchValue%");
            })
            ->when(!empty($orderBy), function ($query) use ($orderBy) {
                $query->orderBy(array_key_first($orderBy), array_values($orderBy)[0]);
            });
        $filters += ['searchValue' => $searchValue];
        return $dataLimit == 'all' ? $query->get() : $query->paginate($dataLimit)->appends($filters);
    }

    public function update(string $id, array $data): bool
    {
        $passwordReset = $this->passwordReset->find($id);

        return $passwordReset ? $passwordReset->update($data) : false;
    }

    public function updateOrCreate(array $params, array $value): mixed
    {
        return $this->passwordReset->updateOrCreate($params, $value);
    }

    public function delete(array $params): bool
    {
        $this->passwordReset->where($params)->delete();
        return true;
    }
}
