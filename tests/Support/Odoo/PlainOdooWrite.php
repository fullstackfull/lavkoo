<?php

namespace Tests\Support\Odoo;

use App\Enums\Odoo\OdooDomain;
use App\Services\Odoo\Contracts\OdooWrite;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooOperation;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Data\RemoteRef;

/** A step in Odoo said in one line, for a test of the way there and not of a part. */
final readonly class PlainOdooWrite implements OdooWrite
{
    /**
     * @param array<string, mixed> $values
     * @param list<mixed> $foundBy
     * @param array<string, mixed> $proof what the record shows once the step is done
     */
    public function __construct(private OdooOperation $operation, private LocalRef $of, private array $values, private array $foundBy, private array $proof, private ?RemoteRef $on = null)
    {
    }

    public function name(): string
    {
        return $this->operation->name;
    }

    public function domain(): OdooDomain
    {
        return $this->operation->domain;
    }

    public function model(): string
    {
        return $this->operation->model;
    }

    public function method(): string
    {
        return $this->operation->method;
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
        // The engine reads back the fields named here and no others, so what proves the step is named as well.
        $names = [...array_keys($this->proof), ...self::namesIn($this->values)];
        foreach ($this->values as $field => $value) {
            array_push($names, $field, ...array_map(static fn (string $name): string => "{$field}.{$name}", $names));
        }

        return $names;
    }

    /** @param array<int|string, mixed> $values @return list<string> */
    private static function namesIn(array $values): array
    {
        $names = [];
        foreach ($values as $name => $value) {
            array_push($names, ...(is_string($name) ? [$name] : []), ...(is_array($value) ? self::namesIn($value) : []));
        }

        return $names;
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
        foreach ($this->proof as $field => $value) {
            if (($found->values[$field] ?? null) !== $value) {
                return false;
            }
        }

        return true;
    }

    public function needsApproval(): ?string
    {
        return null;
    }
}
