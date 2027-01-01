<?php

namespace Tests\Support\Odoo;

/** One call as it arrived. */
final readonly class FakeOdooCall
{
    private const READS = ['search', 'search_read', 'search_count', 'read', 'fields_get', 'name_search', 'has_access', 'check_access_rights', 'context_get', 'default_get', 'read_group', 'formatted_read_group'];

    /**
     * @param list<int> $ids
     * @param array<string, mixed> $arguments by name, over either way in
     * @param array<string, mixed> $context
     */
    public function __construct(public string $way, public string $login, public string $model, public string $method, public array $ids, public array $arguments, public array $context)
    {
    }

    public function isWrite(): bool
    {
        return !in_array($this->method, self::READS, true);
    }

    public function name(): string
    {
        return "{$this->model}.{$this->method}";
    }
}
