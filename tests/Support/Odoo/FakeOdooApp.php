<?php

namespace Tests\Support\Odoo;

/** What one application of Odoo adds to the bare records: its defaults, the figures it works out, what follows from a change, and its business methods. */
abstract class FakeOdooApp
{
    public const NOT_MINE = "\0not mine";

    public function __construct(protected readonly FakeOdooRecords $db)
    {
    }

    /** @param array<string, mixed> $values @return array<string, mixed> what is filled in where nothing was sent */
    public function defaults(FakeOdooEnv $env, string $model, array $values): array
    {
        return [];
    }

    /** @param array<string, mixed> $values @return int|null the record that is already there and is taken in place of a new one */
    public function standsAlready(FakeOdooEnv $env, string $model, array $values): ?int
    {
        return null;
    }

    public function made(FakeOdooEnv $env, string $model, int $id): void
    {
    }

    /** @param array<string, mixed> $values */
    public function beforeChange(FakeOdooEnv $env, string $model, int $id, array $values): void
    {
    }

    /** @param array<string, mixed> $before @param list<string> $changed */
    public function changed(FakeOdooEnv $env, string $model, int $id, array $before, array $changed): void
    {
    }

    public function beforeDelete(FakeOdooEnv $env, string $model, int $id): void
    {
    }

    /** A figure that is worked out when it is asked for; NOT_MINE where this application does not. */
    public function worksOut(FakeOdooEnv $env, string $model, int $id, string $field): mixed
    {
        return self::NOT_MINE;
    }

    /** @param list<int> $ids @param array<string, mixed> $arguments */
    public function calls(FakeOdooEnv $env, string $model, string $method, array $ids, array $arguments): mixed
    {
        return self::NOT_MINE;
    }

    protected function major(): int
    {
        return $this->db->shape->major();
    }

    protected static function round(float $amount, int $decimals = 2): float
    {
        return round($amount, $decimals) + 0.0;
    }

    /** @return array<string, mixed> the window a person would be shown; over the API nothing has happened yet */
    protected function window(string $model, string $name, array $context = [], int|false $id = false): array
    {
        return ['name' => $name, 'type' => 'ir.actions.act_window', 'res_model' => $model, 'view_mode' => 'form', 'res_id' => $id, 'target' => $id === false ? 'new' : 'current', 'context' => (object) $context];
    }
}
