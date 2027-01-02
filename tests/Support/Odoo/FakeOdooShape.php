<?php

namespace Tests\Support\Odoo;

/** The fields and rights of one release, as `scripts/odoo-lab/lab.sh shape` read them from the real server. */
final class FakeOdooShape
{
    /** @var array<string, self> */
    private static array $read = [];

    /** @var array<string, array<string, FakeOdooField>> */
    private array $fields = [];

    /**
     * @param array<string, array<string, string>> $models
     * @param array<string, array<string, string>> $rights
     * @param array<string, array<string, string>> $methods what may be called, `=` in front of those that take no ids, then the names of the arguments
     * @param array<string, string> $names what a person calls the model
     */
    private function __construct(public readonly string $release, private readonly array $models, public readonly array $rights, private readonly array $methods, private readonly array $names, private readonly array $orders)
    {
    }

    public static function of(string $release): self
    {
        if (!isset(self::$read[$release])) {
            $shape = json_decode((string) file_get_contents(__DIR__ . "/shape-{$release}.json"), true, flags: JSON_THROW_ON_ERROR);
            self::$read[$release] = new self($release, $shape['fields'], $shape['rights'], $shape['methods'], $shape['names'], $shape['orders']);
        }

        return self::$read[$release];
    }

    public function major(): int
    {
        return (int) $this->release;
    }

    public function hasModel(string $model): bool
    {
        return isset($this->models[$model]);
    }

    public function nameOf(string $model): string
    {
        return $this->names[$model] ?? $model;
    }

    /** The order records come in when none is asked for. */
    public function orderOf(string $model): string
    {
        return $this->orders[$model] ?? 'id';
    }

    /** @return array{takesIds: bool, arguments: list<string>}|null null where this release has no such method */
    public function method(string $model, string $method): ?array
    {
        $written = $this->methods[$model][$method] ?? $this->methods['*'][$method] ?? null;

        return $written === null ? null : ['takesIds' => !str_starts_with($written, '='), 'arguments' => array_values(array_filter(explode(',', ltrim($written, '='))))];
    }

    /** @return list<string> */
    public function models(): array
    {
        return array_keys($this->models);
    }

    public function has(string $model, string $field): bool
    {
        return isset($this->models[$model][$field]);
    }

    /** @return array<string, FakeOdooField> */
    public function fields(string $model): array
    {
        if (!isset($this->fields[$model])) {
            $this->fields[$model] = [];
            foreach ($this->models[$model] as $name => $written) {
                $this->fields[$model][$name] = FakeOdooField::read($name, $written);
            }
        }

        return $this->fields[$model];
    }

    public function field(string $model, string $name): ?FakeOdooField
    {
        return $this->has($model, $name) ? $this->fields($model)[$name] : null;
    }

    /** The first of these names that this release has: `tax_ids` of a sale line was `tax_id` before 19.0. */
    public function named(string $model, string ...$names): string
    {
        foreach ($names as $name) {
            if ($this->has($model, $name)) {
                return $name;
            }
        }

        throw new FakeOdooDoesNotKnow("Odoo {$this->release} has none of " . implode(', ', $names) . " on {$model}.");
    }
}
