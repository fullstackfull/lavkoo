<?php

namespace Tests\Support\Odoo;

/** A person at the screen of Odoo, for tests in which something happens there: no HTTP, no log, the same rights and the same rules. */
final readonly class FakeOdooHand
{
    public function __construct(private FakeOdooServer $server, private string $login, private ?int $company)
    {
    }

    /** @param list<int> $ids @param array<string, mixed> $arguments @param array<string, mixed> $context */
    public function call(string $model, string $method, array $ids = [], array $arguments = [], array $context = []): mixed
    {
        $context += $this->company === null ? [] : ['allowed_company_ids' => [$this->company]];

        return $this->server->perform(new FakeOdooCall('hand', $this->login, $model, $method, $ids, $arguments, $context));
    }

    /** @param array<string, mixed> $values @param array<string, mixed> $context */
    public function create(string $model, array $values, array $context = []): int
    {
        return $this->call($model, 'create', [], ['vals_list' => [$values]], $context)[0];
    }

    /** @param list<int> $ids @param array<string, mixed> $values */
    public function write(string $model, array $ids, array $values): void
    {
        $this->call($model, 'write', $ids, ['vals' => $values]);
    }

    /** @param list<mixed> $domain @param list<string> $fields @return list<array<string, mixed>> */
    public function find(string $model, array $domain, array $fields = ['id']): array
    {
        return $this->call($model, 'search_read', [], ['domain' => $domain, 'fields' => $fields]);
    }
}
