<?php

namespace App\Models\Builders;

use Illuminate\Database\Eloquent\Builder;
use LogicException;

/**
 * The query of a trail: it can read and add, and can do nothing else. Every way a query has of changing or removing a row is refused here, the ones Eloquent
 * hands on to the query underneath included, and so is every way a model has, because each of them runs such a query.
 */
abstract class AppendOnlyBuilder extends Builder
{
    /** What is thrown instead of the change, in the words of the trail that was to be changed. */
    abstract protected function refusal(): LogicException;

    public function update(array $values): never
    {
        throw $this->refusal();
    }

    public function updateFrom(array $values): never
    {
        throw $this->refusal();
    }

    public function updateOrInsert(array $attributes, array|callable $values = []): never
    {
        throw $this->refusal();
    }

    public function upsert(array $values, $uniqueBy, $update = null): never
    {
        throw $this->refusal();
    }

    public function touch($column = null): never
    {
        throw $this->refusal();
    }

    public function increment($column, $amount = 1, array $extra = []): never
    {
        throw $this->refusal();
    }

    public function incrementEach(array $columns, array $extra = []): never
    {
        throw $this->refusal();
    }

    public function decrement($column, $amount = 1, array $extra = []): never
    {
        throw $this->refusal();
    }

    public function decrementEach(array $columns, array $extra = []): never
    {
        throw $this->refusal();
    }

    public function delete(): never
    {
        throw $this->refusal();
    }

    public function forceDelete(): never
    {
        throw $this->refusal();
    }

    public function truncate(): never
    {
        throw $this->refusal();
    }
}
