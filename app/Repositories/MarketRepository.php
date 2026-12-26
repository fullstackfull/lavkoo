<?php

namespace App\Repositories;

use App\Contracts\Repositories\MarketRepositoryInterface;
use App\Models\Market;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Schema;

class MarketRepository implements MarketRepositoryInterface
{
    public function __construct(private readonly Market $market)
    {
    }

    public function tableExists(): bool
    {
        return Schema::hasTable($this->market->getTable());
    }

    public function all(): Collection
    {
        return $this->market->newQuery()->orderBy('id')->get();
    }

    public function ofCode(string $code): ?Market
    {
        return $this->market->newQuery()->where('code', $code)->first();
    }

    public function anyTradesIn(string $currency): bool
    {
        return $this->market->newQuery()->where('currency', $currency)->exists();
    }

    public function heldOfCode(string $code): ?Market
    {
        return $this->market->newQuery()->where('code', $code)->lockForUpdate()->first();
    }

    public function save(Market $market): Market
    {
        $market->save();

        return $market;
    }

    public function delete(Market $market): void
    {
        $market->delete();
    }
}
