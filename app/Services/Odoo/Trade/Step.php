<?php

namespace App\Services\Odoo\Trade;

use App\Enums\Odoo\OdooDomain;
use App\Services\Money\DecimalAmount;
use App\Services\Odoo\Contracts\OdooWrite;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Data\RemoteRef;
use InvalidArgumentException;

/** One write of the trade. What each may fill is written in {@see TradeFields::WRITES}, and not taken from what it was given. */
final readonly class Step implements OdooWrite
{
    /**
     * @param array<string, mixed> $values
     * @param list<array{0: string, 1: string, 2: mixed}|string> $foundBy
     * @param array<string, mixed> $sameWhen fields of the record found and the values that make it this very thing
     */
    private function __construct(private string $name, private LocalRef $of, private array $values, private ?RemoteRef $on = null, private array $foundBy = [], private array $sameWhen = [])
    {
        if (!isset(TradeFields::WRITES[$name])) {
            throw new InvalidArgumentException("The trade with Odoo has no write called {$name}.");
        }
    }

    /** @param array<string, mixed> $values @param list<array{0: string, 1: string, 2: mixed}|string> $foundBy @param array<string, mixed> $sameWhen */
    public static function create(string $name, LocalRef $of, array $values, array $foundBy, array $sameWhen): self
    {
        return new self(name: $name, of: $of, values: $values, foundBy: $foundBy, sameWhen: $sameWhen);
    }

    /** @param array<string, mixed> $values */
    public static function change(string $name, LocalRef $of, RemoteRef $on, array $values): self
    {
        return new self(name: $name, of: $of, values: $values, on: $on, foundBy: [['id', '=', $on->id]], sameWhen: array_filter($values, is_scalar(...)));
    }

    /**
     * The engine sends a write of one name, record and version once. A record is made once for good; a change is a new one with every event and with other values, so that a name
     * that went from A to B, back to A and to B again is written each time.
     */
    public function during(?int $event): self
    {
        if ($this->method() === 'create') {
            return $this;
        }
        $version = substr(hash('sha256', json_encode([$event, $this->on?->id, $this->values], JSON_THROW_ON_ERROR)), 0, 32);

        return new self(
            name: $this->name, of: new LocalRef(type: $this->of->type, id: $this->of->id, line: $this->of->line, version: $version), values: $this->values, on: $this->on,
            foundBy: $this->foundBy, sameWhen: $this->sameWhen,
        );
    }

    public function name(): string
    {
        return $this->name;
    }

    public function domain(): OdooDomain
    {
        return OdooDomain::from(strstr($this->name, '.', true));
    }

    public function model(): string
    {
        return TradeFields::WRITES[$this->name][0];
    }

    public function method(): string
    {
        return TradeFields::WRITES[$this->name][1];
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
        return TradeFields::WRITES[$this->name][2];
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
        foreach ($this->sameWhen as $field => $expected) {
            if (!RemoteValue::came(record: $found, field: $field) || !$this->holds(found: $found, field: $field, expected: $expected)) {
                return false;
            }
        }

        return $this->sameWhen !== [] && ($this->on === null || $this->on->id === $found->ref->id);
    }

    public function needsApproval(): ?string
    {
        return null;
    }

    private function holds(RemoteRecord $found, string $field, mixed $expected): bool
    {
        $value = $found->values[$field];
        if (is_bool($expected)) {
            return RemoteValue::yes(record: $found, field: $field) === $expected;
        }
        if (is_array($value)) {
            return RemoteValue::id(record: $found, field: $field) === (int) $expected;
        }
        if (is_string($expected) && DecimalAmount::isAmount($expected) && !is_bool($value)) {
            return $value === $expected || DecimalAmount::same($value, $expected);
        }

        return (is_bool($value) ? '' : trim((string) $value)) === trim((string) $expected);
    }
}
