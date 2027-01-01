<?php

namespace Tests\Support\Odoo;

use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Contracts\ReadsOdoo;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Data\RemoteRef;

/** The reading door and the book of links, held in memory, until the engine and its simulator are on the shared branch. */
class OdooOfTheTaxTests implements LinkBook, ReadsOdoo
{
    /** @var array<string, array<int, array<string, mixed>>> */
    public array $records = [];

    /** @var array<string, int> */
    public array $links = [];

    public int $calls = 0;

    /** @param list<string> $models models the server has beside those with records */
    public function __construct(private readonly array $models = [])
    {
    }

    public function all(OdooScope $scope, string $model, array $where, array $fields): iterable
    {
        $this->calls++;
        foreach ($this->records[$model] ?? [] as $id => $values) {
            $fits = true;
            foreach ($where as [$field, $operator, $wanted]) {
                $has = $values[$field] ?? null;
                $has = is_array($has) ? $has[0] : $has;
                $fits = $fits && match ($operator) {
                    '=' => $has === $wanted,
                    '>=' => $has >= $wanted,
                    '<=' => $has <= $wanted,
                    'in' => in_array($has, $wanted, true),
                };
            }
            if ($fits) {
                yield new RemoteRecord(ref: new RemoteRef(model: $model, id: $id), values: $values);
            }
        }
    }

    public function one(OdooScope $scope, RemoteRef $ref, array $fields): ?RemoteRecord
    {
        $this->calls++;
        $values = $this->records[$ref->model][$ref->id] ?? null;

        return $values === null ? null : new RemoteRecord(ref: $ref, values: $values);
    }

    public function count(OdooScope $scope, string $model, array $where): int
    {
        return count(iterator_to_array($this->all($scope, $model, $where, []), false));
    }

    public function has(OdooScope $scope, string $model, array $fields = []): bool
    {
        return isset($this->records[$model]) || in_array($model, $this->models, true);
    }

    public function remoteOf(OdooScope $scope, LocalRef $local, string $model): ?RemoteRef
    {
        $id = $this->links["{$scope->id}|{$local->type}:{$local->id}|{$model}"] ?? null;

        return $id === null ? null : new RemoteRef(model: $model, id: $id);
    }

    public function localOf(OdooScope $scope, RemoteRef $remote, string $type): ?LocalRef
    {
        foreach ($this->links as $key => $id) {
            [$scopeId, $local, $model] = explode('|', $key);
            if ((int) $scopeId === $scope->id && $id === $remote->id && $model === $remote->model && str_starts_with($local, $type . ':')) {
                return new LocalRef(type: $type, id: explode(':', $local)[1]);
            }
        }

        return null;
    }

    public function tie(OdooScope $scope, LocalRef $local, RemoteRef $remote, array $agreed = []): void
    {
        $this->links["{$scope->id}|{$local->type}:{$local->id}|{$remote->model}"] = $remote->id;
    }

    public function lastAgreed(OdooScope $scope, LocalRef $local, string $model): array
    {
        return [];
    }
}
