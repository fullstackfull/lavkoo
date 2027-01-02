<?php

namespace Tests\Feature\Odoo\Expenses;

use App\Enums\Odoo\OdooDomain;
use App\Enums\Odoo\SyncDirection;
use App\Enums\Odoo\WriteResult;
use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Contracts\NamesReferences;
use App\Services\Odoo\Contracts\OdooWrite;
use App\Services\Odoo\Contracts\PolicyBook;
use App\Services\Odoo\Contracts\ReadsOdoo;
use App\Services\Odoo\Contracts\Scopes;
use App\Services\Odoo\Contracts\ShopOutbox;
use App\Services\Odoo\Contracts\TellsOdoo;
use App\Services\Odoo\Contracts\WritesToOdoo;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Data\ShopEvent;
use App\Services\Odoo\Data\WriteAnswer;
use Illuminate\Contracts\Container\Container;

/** A few tables of an Odoo and the engine around them, in memory: enough to see what the expenses ask for, and to lose an answer on purpose. */
final class BooksInMemory implements LinkBook, NamesReferences, PolicyBook, ReadsOdoo, Scopes, ShopOutbox, WritesToOdoo
{
    private const CONTRACTS = [LinkBook::class, NamesReferences::class, PolicyBook::class, ReadsOdoo::class, Scopes::class, ShopOutbox::class, WritesToOdoo::class];

    /** @var array<string, array<int, array<string, mixed>>> */
    public array $records = ['res.currency' => [1 => ['name' => 'SAR'], 2 => ['name' => 'KWD'], 3 => ['name' => 'USD']], 'account.move' => [], 'hr.expense' => [], 'ir.attachment' => [],
        'account.tax.repartition.line' => [1 => ['tax_id' => 9, 'document_type' => 'invoice', 'repartition_type' => 'tax', 'use_in_tax_closing' => true]]];

    /** @var list<ShopEvent> */
    public array $events = [];

    /** @var list<OdooWrite> */
    public array $asked = [];

    /** @var list<string> */
    public array $lacks = [];

    /** @var array<string, mixed> */
    public array $settings = [];

    public SyncDirection $direction = SyncDirection::Both;

    public bool $losesTheNextAnswer = false;

    /** @var array<string, LocalRef> */
    private array $locals = [];

    /** @var array<string, RemoteRef> */
    private array $remotes = [];

    /** @param array<string, OdooScope> $scopes by country */
    public function __construct(private readonly array $scopes)
    {
    }

    public function standIn(Container $container): self
    {
        foreach (self::CONTRACTS as $contract) {
            $container->instance($contract, $this);
        }

        return $this;
    }

    /** What the engine does with the events that wait: every step asked for in its turn, a lost answer looked for before it is written again. */
    public function handle(TellsOdoo $part): void
    {
        foreach ($this->events as $event) {
            $scope = $this->of(event: $event);
            foreach ($part->steps(scope: $scope, event: $event) as $write) {
                if (!$this->perform(scope: $scope, write: $write)->isDone()) {
                    break;
                }
            }
        }
    }

    public function perform(OdooScope $scope, OdooWrite $write): WriteAnswer
    {
        $there = $this->findEarlier(scope: $scope, write: $write);
        if ($there !== null) {
            $this->tie(scope: $scope, local: $write->of(), remote: $there->ref);

            return new WriteAnswer(result: WriteResult::FoundThere, ref: $there->ref);
        }
        $this->asked[] = $write;
        if ($write->method() !== 'create') {
            $this->records[$write->model()][$write->on()->id]['state'] = 'posted';

            return new WriteAnswer(result: WriteResult::Done, ref: $write->on());
        }
        $id = count($this->records[$write->model()]) + 101;
        $this->records[$write->model()][$id] = $this->asOdooKeepsIt(model: $write->model(), values: $write->values());
        $ref = new RemoteRef(model: $write->model(), id: $id);
        if ($this->losesTheNextAnswer) {
            $this->losesTheNextAnswer = false;

            return new WriteAnswer(result: WriteResult::Unknown);
        }
        $this->tie(scope: $scope, local: $write->of(), remote: $ref);

        return new WriteAnswer(result: WriteResult::Done, ref: $ref);
    }

    public function referenceOf(OdooScope $scope, LocalRef $local, int $longest = 64, bool $withVersion = false): string
    {
        return strtoupper("T-{$scope->id}-{$local->type}-{$local->id}");
    }

    public function record(ShopEvent $event): void
    {
        $this->events[] = $event;
    }

    public function all(OdooScope $scope, string $model, array $where, array $fields): iterable
    {
        foreach ($this->records[$model] ?? [] as $id => $values) {
            if ($this->fits(values: $values + ['id' => $id], where: $where)) {
                yield new RemoteRecord(ref: new RemoteRef(model: $model, id: $id), values: $values);
            }
        }
    }

    public function one(OdooScope $scope, RemoteRef $ref, array $fields): ?RemoteRecord
    {
        return isset($this->records[$ref->model][$ref->id]) ? new RemoteRecord(ref: $ref, values: $this->records[$ref->model][$ref->id]) : null;
    }

    public function count(OdooScope $scope, string $model, array $where): int
    {
        return count(iterator_to_array($this->all(scope: $scope, model: $model, where: $where, fields: []), preserve_keys: false));
    }

    public function has(OdooScope $scope, string $model, array $fields = []): bool
    {
        return isset($this->records[$model]) && array_intersect([$model, ...array_map(static fn (string $field): string => $model . '.' . $field, $fields)], $this->lacks) === [];
    }

    public function remoteOf(OdooScope $scope, LocalRef $local, string $model): ?RemoteRef
    {
        return $this->remotes[$scope->id . '|' . $local->type . '|' . $local->id . '|' . $model] ?? null;
    }

    public function localOf(OdooScope $scope, RemoteRef $remote, string $type): ?LocalRef
    {
        return $this->locals[$scope->id . '|' . $remote->model . '|' . $remote->id . '|' . $type] ?? null;
    }

    public function tie(OdooScope $scope, LocalRef $local, RemoteRef $remote, array $agreed = []): void
    {
        $this->remotes[$scope->id . '|' . $local->type . '|' . $local->id . '|' . $remote->model] = $remote;
        $this->locals[$scope->id . '|' . $remote->model . '|' . $remote->id . '|' . $local->type] = $local;
    }

    public function lastAgreed(OdooScope $scope, LocalRef $local, string $model): array
    {
        return [];
    }

    public function direction(OdooScope $scope, OdooDomain $domain, ?string $field = null): SyncDirection
    {
        return $this->direction;
    }

    public function decidesOn(OdooScope $scope, OdooDomain $domain, string $field): string
    {
        return 'shop';
    }

    public function startsOn(OdooScope $scope, OdooDomain $domain): ?string
    {
        return '2027-01-01';
    }

    public function setting(OdooScope $scope, OdooDomain $domain, string $name): mixed
    {
        return $this->settings[$name] ?? null;
    }

    public function openFor(OdooDomain $domain): array
    {
        return array_values($this->scopes);
    }

    public function of(ShopEvent $event): ?OdooScope
    {
        return $this->scopes[$event->storefrontCountry] ?? null;
    }

    public function byId(int $id): ?OdooScope
    {
        return collect($this->scopes)->first(static fn (OdooScope $scope): bool => $scope->id === $id);
    }

    private function findEarlier(OdooScope $scope, OdooWrite $write): ?RemoteRecord
    {
        foreach ($this->all(scope: $scope, model: $write->model(), where: $write->wouldBeFoundBy(), fields: []) as $found) {
            if ($write->is(found: $found)) {
                return $found;
            }
        }

        return null;
    }

    /** @param array<string, mixed> $values @return array<string, mixed> */
    private function asOdooKeepsIt(string $model, array $values): array
    {
        if (isset($values['currency_id'])) {
            $values['currency_id'] = [$values['currency_id'], $this->records['res.currency'][$values['currency_id']]['name']];
        }
        if ($model !== 'account.move') {
            return $values + ['state' => 'draft'];
        }
        $net = '0';
        $taxed = '0';
        foreach ($values['invoice_line_ids'] as [, , $line]) {
            $amount = bcmul($line['quantity'], $line['price_unit'], 6);
            $net = bcadd($net, $amount, 6);
            $taxed = bcadd($taxed, $line['tax_ids'][0][2] === [] ? '0' : $amount, 6);
        }
        $tax = bcdiv(bcmul($taxed, (string) ($this->settings['percent_of_the_test'] ?? 15), 6), '100', 3);
        $total = bcadd($net, $tax, 3);

        return $values + ['name' => '/', 'state' => 'draft', 'payment_state' => 'not_paid', 'amount_untaxed' => $net, 'amount_tax' => $tax, 'amount_total' => $total, 'amount_residual' => $total];
    }

    /** The part of Odoo's search language the expenses use. @param array<string, mixed> $values @param list<mixed> $where */
    private function fits(array $values, array $where): bool
    {
        $stack = [];
        foreach (array_reverse($where) as $term) {
            if (is_string($term)) {
                [$one, $other] = [array_pop($stack), array_pop($stack)];
                $stack[] = $term === '|' ? $one || $other : $one && $other;
                continue;
            }
            [$field, $operator, $asked] = $term;
            $value = is_array($values[$field] ?? null) ? $values[$field][0] : ($values[$field] ?? null);
            $stack[] = match ($operator) {
                '=' => $value === $asked,
                '!=' => ($value ?? false) !== $asked,
                'in' => in_array($value, $asked, true),
                '>=' => $value >= $asked,
                '<=' => $value <= $asked,
                '=like' => is_string($value) && fnmatch(str_replace('%', '*', $asked), $value),
            };
        }

        return !in_array(false, $stack, true);
    }
}
