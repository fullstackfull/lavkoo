<?php

namespace Tests\Support;

use App\Enums\Odoo\OdooDomain;
use App\Enums\Odoo\SyncDirection;
use App\Enums\Odoo\WriteResult;
use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Contracts\OdooWrite;
use App\Services\Odoo\Contracts\PolicyBook;
use App\Services\Odoo\Contracts\ReadsOdoo;
use App\Services\Odoo\Contracts\WritesToOdoo;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Data\WriteAnswer;
use RuntimeException;

/**
 * An Odoo and the book of ties in the hand of a test, after what the contracts promise: a write is looked for by what would find it, sent once, and an answer that was lost stays
 * unknown until it is found. It proves what the purchases ask of the engine, and nothing about a real server.
 */
class AnOdooInHand implements LinkBook, PolicyBook, ReadsOdoo, WritesToOdoo
{
    /** @var array<string, array<int, array<string, mixed>>> */
    public array $records = [];

    /** @var array<string, mixed> */
    public array $settings = [];

    /** @var array<string, RemoteRef> */
    private array $ties = [];

    /** @var list<string> what was really sent */
    public array $sent = [];

    public bool $losesTheNextAnswer = false;

    /** Goes off between the looking and the sending, which is where another worker can come in between. @var callable|null */
    public $inBetween = null;

    private int $next = 1000;

    public function put(string $model, array $values, ?int $id = null): int
    {
        $id ??= $this->next++;
        $this->records[$model][$id] = $values;

        return $id;
    }

    public function all(OdooScope $scope, string $model, array $where, array $fields): iterable
    {
        foreach ($this->records[$model] ?? [] as $id => $values) {
            if ($this->meets($model, $values, $where)) {
                yield $this->record($model, $id);
            }
        }
    }

    public function one(OdooScope $scope, RemoteRef $ref, array $fields): ?RemoteRecord
    {
        return isset($this->records[$ref->model][$ref->id]) ? $this->record($ref->model, $ref->id) : null;
    }

    public function count(OdooScope $scope, string $model, array $where): int
    {
        return iterator_count($this->all($scope, $model, $where, []));
    }

    public function has(OdooScope $scope, string $model, array $fields = []): bool
    {
        return true;
    }

    public function perform(OdooScope $scope, OdooWrite $write): WriteAnswer
    {
        if ($write->needsApproval() !== null && !in_array($write->name(), $this->settings['approved'] ?? [], true)) {
            return new WriteAnswer(WriteResult::HeldBack, reason: 'approval_missing');
        }
        if ($write->method() === 'create') {
            $found = $this->foundOf($scope, $write);
            if ($found !== null) {
                return $found;
            }
            if ($this->inBetween !== null) {
                [$work, $this->inBetween] = [$this->inBetween, null];
                $work();
                $found = $this->foundOf($scope, $write);
                if ($found !== null) {
                    return $found;
                }
            }
            foreach (array_keys($write->values()) as $field) {
                if (collect($write->mayFill())->doesntContain(static fn (string $may): bool => explode('.', $may)[0] === $field)) {
                    throw new RuntimeException("{$write->name()} may not fill {$field}");
                }
            }
            $this->sent[] = $write->name();
            $ref = new RemoteRef($write->model(), $this->save($write->model(), $write->values()));
        } else {
            $this->sent[] = $write->name();
            $ref = $write->on();
            $this->records[$ref->model][$ref->id]['state'] = ['button_confirm' => 'purchase', 'button_cancel' => 'cancel', 'action_post' => 'posted'][$write->method()];
        }
        if ($this->losesTheNextAnswer) {
            $this->losesTheNextAnswer = false;

            return new WriteAnswer(WriteResult::Unknown, reason: 'answer_lost');
        }
        $this->tie($scope, $write->of(), $ref);

        return new WriteAnswer(WriteResult::Done, $ref);
    }

    private function foundOf(OdooScope $scope, OdooWrite $write): ?WriteAnswer
    {
        $found = iterator_to_array($this->all($scope, $write->model(), $write->wouldBeFoundBy(), []), false);
        if ($found === []) {
            return null;
        }
        if (count($found) > 1 || !$write->is($found[0])) {
            return new WriteAnswer(WriteResult::HeldBack, reason: 'found_another');
        }
        $this->tie($scope, $write->of(), $found[0]->ref);

        return new WriteAnswer(WriteResult::FoundThere, $found[0]->ref);
    }

    private function save(string $model, array $values): int
    {
        $lines = $values['order_line'] ?? $values['invoice_line_ids'] ?? [];
        $sum = 0.0;
        foreach ($lines as [, , $line]) {
            $sum += (float) ($line['product_qty'] ?? $line['quantity']) * (float) $line['price_unit'];
        }
        $tax = 0.0;
        foreach ($values['invoice_line_ids'] ?? [] as [, , $line]) {
            foreach ($line['tax_ids'][0][2] as $id) {
                $tax += (float) $line['quantity'] * (float) $line['price_unit'] * $this->records['account.tax'][$id]['amount'] / 100;
            }
        }
        $id = $this->put($model, $values + ['state' => 'draft', 'amount_untaxed' => (string) round($sum, 6), 'amount_tax' => (string) $tax, 'amount_total' => (string) round($sum + $tax, 6), 'amount_residual' => (string) round($sum + $tax, 6)]);
        foreach ($values['order_line'] ?? [] as [, , $line]) {
            $this->put('purchase.order.line', $line + ['order_id' => $id, 'company_id' => $values['company_id'], 'display_type' => false]);
        }

        return $id;
    }

    private function record(string $model, int $id): RemoteRecord
    {
        $values = $this->records[$model][$id];
        if ($model === 'purchase.order.line') {
            $values['state'] = $this->records['purchase.order'][$values['order_id']]['state'] ?? 'draft';
        }
        if (isset($values['currency_id'], $this->records['res.currency'][$values['currency_id']])) {
            $values['currency_id'] = [$values['currency_id'], $this->records['res.currency'][$values['currency_id']]['name']];
        }

        return new RemoteRecord(new RemoteRef($model, $id), $values);
    }

    private function meets(string $model, array $values, array $where): bool
    {
        foreach ($where as [$field, $operator, $wanted]) {
            if (str_starts_with($field, 'order_id.')) {
                $kept = $this->records['purchase.order'][$values['order_id']][substr($field, 9)] ?? null;
            } else {
                $kept = $values[$field] ?? false;
            }
            $meets = match ($operator) {
                '=' => $kept === $wanted,
                '!=' => $kept !== $wanted,
                'in' => in_array($kept, $wanted, true),
                '>=' => $kept >= $wanted,
                '<=' => $kept <= $wanted,
                '=ilike' => mb_strtolower((string) $kept) === mb_strtolower(stripslashes($wanted)),
            };
            if (!$meets) {
                return false;
            }
        }

        return true;
    }

    public function remoteOf(OdooScope $scope, LocalRef $local, string $model): ?RemoteRef
    {
        return $this->ties[$this->key($scope, $local, $model)] ?? null;
    }

    public function localOf(OdooScope $scope, RemoteRef $remote, string $type): ?LocalRef
    {
        foreach ($this->ties as $key => $ref) {
            [$scopeId, $kind, $id, $line] = explode('|', $key);
            if ((int) $scopeId === $scope->id && $kind === $type && $ref == $remote) {
                return new LocalRef($type, $id, $line);
            }
        }

        return null;
    }

    public function tie(OdooScope $scope, LocalRef $local, RemoteRef $remote, array $agreed = []): void
    {
        $kept = $this->ties[$this->key($scope, $local, $remote->model)] ?? null;
        $other = $this->localOf($scope, $remote, $local->type);
        if (($kept !== null && $kept != $remote) || ($other !== null && [$other->id, $other->line] !== [$local->id, $local->line])) {
            throw new RuntimeException('One of the two is tied already.');
        }
        $this->ties[$this->key($scope, $local, $remote->model)] = $remote;
    }

    public function lastAgreed(OdooScope $scope, LocalRef $local, string $model): array
    {
        return [];
    }

    public function direction(OdooScope $scope, OdooDomain $domain, ?string $field = null): SyncDirection
    {
        return SyncDirection::Both;
    }

    public function decidesOn(OdooScope $scope, OdooDomain $domain, string $field): string
    {
        return 'ask';
    }

    public function startsOn(OdooScope $scope, OdooDomain $domain): ?string
    {
        return '2026-01-01';
    }

    public function setting(OdooScope $scope, OdooDomain $domain, string $name): mixed
    {
        return $this->settings[$name] ?? null;
    }

    private function key(OdooScope $scope, LocalRef $local, string $model): string
    {
        return implode('|', [$scope->id, $local->type, $local->id, $local->line, $model]);
    }
}
