<?php

namespace App\Contracts\Repositories;

use App\Models\Market;
use Illuminate\Database\Eloquent\Collection;

/** The register of markets. Every write goes through App\Services\Markets\MarketRegisterWriter, which writes the audit line beside it. */
interface MarketRepositoryInterface
{
    public function tableExists(): bool;

    /** @return Collection<int, Market> every market of the register, the retired ones included, in the order they were added */
    public function all(): Collection;

    public function ofCode(string $code): ?Market;

    /** Whether any market of the register, a retired one included, trades in this currency. */
    public function anyTradesIn(string $currency): bool;

    /** The same row, held until the transaction ends. */
    public function heldOfCode(string $code): ?Market;

    public function save(Market $market): Market;

    public function delete(Market $market): void;
}
