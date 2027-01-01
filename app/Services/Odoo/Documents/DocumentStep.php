<?php

namespace App\Services\Odoo\Documents;

use App\Enums\Odoo\OdooDomain;
use App\Services\Odoo\Contracts\OdooWrite;
use App\Services\Odoo\Contracts\StatesAnAmount;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\OperationalCosts\Support\Money;
use Closure;

/** One thing the documents may do in Odoo. The factories of each kind of document say what it may fill and how it is known again. */
final readonly class DocumentStep implements OdooWrite, StatesAnAmount
{
    /**
     * @param list<string> $mayFill
     * @param list<string> $comparedBy what is read of a record to know it again and is never filled in
     * @param array<string, mixed> $values
     * @param list<array{0: string, 1: string, 2: mixed}|string> $foundBy
     * @param Closure(RemoteRecord): bool $isThis
     */
    public function __construct(
        private string $name,
        private OdooDomain $domain,
        private string $model,
        private string $method,
        private LocalRef $of,
        private array $mayFill,
        private array $values,
        private array $foundBy,
        private Closure $isThis,
        private array $comparedBy,
        private Money $amount,
        private string $currency,
        private ?RemoteRef $on = null,
        private ?string $approval = null,
    ) {
    }

    public function name(): string
    {
        return $this->name;
    }

    public function domain(): OdooDomain
    {
        return $this->domain;
    }

    public function model(): string
    {
        return $this->model;
    }

    public function method(): string
    {
        return $this->method;
    }

    public function on(): ?RemoteRef
    {
        return $this->on;
    }

    public function of(): LocalRef
    {
        return $this->of;
    }

    public function mayFill(): array
    {
        // The engine reads the fields of this list to know a record again. Those that are only compared are in it for that.
        return [...$this->mayFill, ...$this->comparedBy];
    }

    public function values(): array
    {
        return $this->values;
    }

    public function wouldBeFoundBy(): array
    {
        return $this->foundBy;
    }

    public function is(RemoteRecord $found): bool
    {
        return ($this->isThis)($found);
    }

    public function needsApproval(): ?string
    {
        return $this->approval;
    }

    public function amount(): string
    {
        return (string) $this->amount;
    }

    public function currency(): string
    {
        return $this->currency;
    }
}
