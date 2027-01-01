<?php

namespace App\Services\Odoo\StockAndOrders\Support;

use App\Enums\Odoo\OdooDomain;
use App\Services\Odoo\Contracts\OdooWrite;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Data\RemoteRef;
use Closure;

/** One write of this part. The names, models and methods there are stand in {@see StepsDeclared}. */
final readonly class StepInOdoo implements OdooWrite
{
    /**
     * @param list<string> $mayFill
     * @param array<string, mixed> $values
     * @param list<array{0: string, 1: string, 2: mixed}|string> $foundBy
     * @param Closure(RemoteRecord): bool $is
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
        private Closure $is,
        private ?RemoteRef $on = null,
    ) {
    }

    /**
     * A business method of one record, done when the record stands in one of these states.
     *
     * @param list<string> $endsIn
     * @param array<string, mixed> $context
     */
    public static function press(string $name, OdooDomain $domain, RemoteRef $on, string $method, LocalRef $of, array $endsIn, array $context = []): self
    {
        return new self(
            name: $name, domain: $domain, model: $on->model, method: $method, of: $of, mayFill: ['state'], values: $context === [] ? [] : ['context' => $context],
            foundBy: [['id', '=', $on->id]], is: static fn (RemoteRecord $found): bool => in_array($found->values['state'] ?? null, $endsIn, true), on: $on,
        );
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
        return $this->mayFill;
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
        return ($this->is)($found);
    }

    public function needsApproval(): ?string
    {
        return null;
    }
}
