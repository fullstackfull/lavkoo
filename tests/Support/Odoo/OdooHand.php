<?php

namespace Tests\Support\Odoo;

use App\Models\SalesChannelAccount;
use App\Services\Accounting\Odoo\OdooAnswer;
use App\Services\Accounting\Odoo\OdooClient;
use RuntimeException;

/** Somebody at work in one company of an Odoo, real or simulated, over the client of the shop. */
final readonly class OdooHand
{
    public function __construct(private SalesChannelAccount $account, private int $company)
    {
    }

    /** @param array<string, mixed> $values @param array<string, mixed> $context */
    public function create(string $model, array $values, array $context = []): int
    {
        return $this->kept($this->client()->change($this->account, $model, 'create', [], $values, $this->in($context)), "{$model}.create")->ids()[0];
    }

    /** @param array<string, mixed> $values */
    public function write(string $model, int $id, array $values): void
    {
        $this->kept($this->client()->change($this->account, $model, 'write', [$id], $values, $this->in()), "{$model}.write");
    }

    /** @param list<int> $ids @param array<string, mixed> $context */
    public function call(string $model, string $method, array $ids, array $context = []): mixed
    {
        $answer = $this->client()->change($this->account, $model, $method, $ids, [], $this->in($context));
        // Releases before 19.0 do the work and cannot say "nothing".
        if ($answer->isRefusal() && str_contains($answer->fault?->faultString ?? '', 'cannot marshal None')) {
            return null;
        }

        return $this->kept($answer, "{$model}.{$method}")->value;
    }

    /** @param list<mixed> $where @param list<string> $fields @return list<array<string, mixed>> */
    public function find(string $model, array $where, array $fields, string $order = 'id asc'): array
    {
        return $this->kept($this->client()->page($this->account, $model, $where, $fields, 500, order: $order, context: $this->in()), "{$model}.search_read")->records();
    }

    /** @param list<string> $fields @return array<string, mixed> */
    public function one(string $model, int $id, array $fields): array
    {
        return $this->find($model, [['id', '=', $id]], $fields)[0] ?? throw new RuntimeException("{$model} {$id} is not there.");
    }

    private function client(): OdooClient
    {
        return app(OdooClient::class);
    }

    /** @param array<string, mixed> $context @return array<string, mixed> */
    private function in(array $context = []): array
    {
        return $context + ['allowed_company_ids' => [$this->company]];
    }

    private function kept(OdooAnswer $answer, string $what): OdooAnswer
    {
        return $answer->ok() ? $answer : throw new RuntimeException("{$what}: {$answer->state} {$answer->response->status} " . substr($answer->fault?->faultString ?? '', -600));
    }
}
