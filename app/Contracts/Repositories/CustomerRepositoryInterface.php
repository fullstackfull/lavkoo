<?php

namespace App\Contracts\Repositories;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;

interface CustomerRepositoryInterface extends RepositoryInterface
{
    /**
     * @param array $params
     * @param array $relations
     * @param int|null $servedBySeller the shop whose own screen is asking, and null for the platform's
     * @return Model|null
     */
    public function getFirstWhere(array $params, array $relations = [], ?int $servedBySeller = null): ?Model;

    /**
     * @param array $ids
     * @param array $relations
     * @param int|string $dataLimit
     * @param int|null $offset
     * @param int|null $servedBySeller the shop whose own screen is asking, and null for the platform's
     * @return Collection|LengthAwarePaginator
     */
    public function getListWhereNotIn(array $ids = [], array $relations = [], int|string $dataLimit = DEFAULT_DATA_LIMIT, ?int $offset = null, ?int $servedBySeller = null): Collection|LengthAwarePaginator;

    /**
     * @param object $request
     * @param array|object|null $skipIds
     * @param int|string $dataLimit
     * @param int|null $servedBySeller the shop whose own screen is asking, and null for the platform's
     * @return object
     */
    public function getCustomerNameList(object $request, array|object|null $skipIds = [], int|string $dataLimit = DEFAULT_DATA_LIMIT, ?int $servedBySeller = null): object;

    /**
     * The customers whose points are below zero, the furthest below first, at most `$dataLimit` of them. Each row also carries
     * `customers_below_zero` and `points_below_zero`: how many such customers there are in all, and the sum of their balances.
     *
     * @param int $dataLimit
     * @return Collection
     */
    public function getListWithPointsBelowZero(int $dataLimit): Collection;

    /**
     * The same report while countries keep their own points: a row is one balance below zero, with the country it is kept in as `market`, which is
     * empty for the balance the other countries share. A debt in one country is reported though the customer holds as many points in another.
     *
     * @param int $dataLimit
     * @param list<string> $listedMarkets the countries that answer from their own account
     * @return Collection
     */
    public function getListWithPointsBelowZeroInACountry(int $dataLimit, array $listedMarkets): Collection;

    public function updateWhere(array $params, array $data): bool;

    /**
     * @param string|int $id
     * @param string|int|null $exceptTokenId the sign-in that goes on, for whoever asked in it
     * @return bool
     */
    public function deleteAuthAccessTokens(string|int $id, string|int|null $exceptTokenId = null): bool;

    /**
     * @param array $params
     * @param array $data
     * @return mixed
     */
    public function updateOrCreate(array $params, array $data): mixed;

    public function getByIdentity(array $filters = []): ?Model;
}
