<?php

namespace Tests\Support;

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
use App\Services\Odoo\Contracts\WritesToOdoo;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Data\ShopEvent;
use App\Services\Odoo\Data\WriteAnswer;
use App\Services\Odoo\Engine\AlreadyTied;
use RuntimeException;

/**
 * An Odoo and an engine small enough to live in a test of the trade: records, links, a policy and an outbox, behind the contracts. It proves what this part asks for and what it does with
 * an answer. It is no simulator and proves nothing about an Odoo.
 */
final class TradeWorld implements LinkBook, NamesReferences, PolicyBook, ReadsOdoo, Scopes, ShopOutbox, WritesToOdoo
{
    /** @var array<string, array<int, array<string, mixed>>> */
    public array $records = [];

    /** @var array<string, list<string>> fields a release does not have; as it comes, this is 19 */
    public array $lacks = ['product.template' => ['detailed_type', 'uom_po_id'], 'uom.uom' => ['category_id', 'uom_type', 'factor_inv']];

    /** @var list<string> models a release does not have */
    public array $lacksModels = ['mrp.bom', 'product.packaging'];

    /** @var list<ShopEvent> */
    public array $events = [];

    /** @var list<array{name: string, values: array<string, mixed>, on: int|null}> */
    public array $writes = [];

    /** @var array<string, mixed> */
    public array $settings = [];

    /** @var array<string, SyncDirection> */
    public array $directions = [];

    /** @var array<string, string> */
    public array $deciders = [];

    /** Decimals a field keeps, as the settings of an Odoo may have it. @var array<string, array<string, int>> */
    public array $rounds = [];

    /** @var list<OdooScope> */
    public array $scopes = [];

    public ?string $startsOn = '2020-01-01';

    /** The answer the next write gets instead of being done, by its name. @var array<string, WriteResult> */
    public array $answers = [];

    /** @var array<string, array{remote: RemoteRef, agreed: array<string, mixed>, local: LocalRef}> */
    private array $links = [];

    private int $next = 100;

    /** @param array<string, mixed> $values */
    public function put(string $model, array $values, ?int $id = null): RemoteRef
    {
        $id ??= $this->next++;
        $this->records[$model][$id] = $values + ['active' => true, 'company_id' => false];

        return new RemoteRef(model: $model, id: $id);
    }

    /** @param array<string, mixed> $values */
    public function edit(RemoteRef $ref, array $values): void
    {
        $this->records[$ref->model][$ref->id] = $values + $this->records[$ref->model][$ref->id];
        if (isset($values['weight'])) {
            $this->weigh($ref, $values['weight']);
        }
    }

    /** An article of one variant weighs what the variant weighs; of several, the template says nought as soon as one of them has a weight. */
    private function weigh(RemoteRef $ref, string $weight): void
    {
        $template = $ref->model === 'product.product' ? $this->records[$ref->model][$ref->id]['product_tmpl_id'] : $ref->id;
        $template = is_array($template) ? $template[0] : $template;
        $variants = array_keys(array_filter($this->records['product.product'] ?? [], static fn (array $variant): bool => ((array) $variant['product_tmpl_id'])[0] === $template));
        if ($ref->model === 'product.product' && isset($this->records['product.template'][$template])) {
            $this->records['product.template'][$template]['weight'] = count($variants) === 1 ? $weight : '0';
        } elseif ($ref->model === 'product.template' && count($variants) === 1) {
            $this->records['product.product'][$variants[0]]['weight'] = $weight;
        }
    }

    public function record(ShopEvent $event): void
    {
        $this->events[] = $event;
    }

    public function all(OdooScope $scope, string $model, array $where, array $fields): iterable
    {
        foreach ($this->records[$model] ?? [] as $id => $values) {
            if ($this->fits(id: $id, values: $values, where: $where)) {
                yield $this->read(model: $model, id: $id, fields: $fields);
            }
        }
    }

    public function one(OdooScope $scope, RemoteRef $ref, array $fields): ?RemoteRecord
    {
        return isset($this->records[$ref->model][$ref->id]) ? $this->read(model: $ref->model, id: $ref->id, fields: $fields) : null;
    }

    public function count(OdooScope $scope, string $model, array $where): int
    {
        return iterator_count($this->all(scope: $scope, model: $model, where: $where, fields: []));
    }

    public function has(OdooScope $scope, string $model, array $fields = []): bool
    {
        return !in_array($model, $this->lacksModels, true) && array_intersect($fields, $this->lacks[$model] ?? []) === [];
    }

    public function perform(OdooScope $scope, OdooWrite $write): WriteAnswer
    {
        foreach ($this->fieldsOf($write->values()) as $field) {
            if (!in_array($field, $write->mayFill(), true)) {
                throw new RuntimeException("{$write->name()} may not fill {$field}.");
            }
        }
        if (isset($this->answers[$write->name()])) {
            return new WriteAnswer(result: $this->answers[$write->name()]);
        }
        if ($write->method() === 'create') {
            foreach ($this->all(scope: $scope, model: $write->model(), where: $write->wouldBeFoundBy(), fields: []) as $found) {
                if ($write->is($this->read(model: $write->model(), id: $found->ref->id, fields: array_values(array_diff($write->mayFill(), $this->lacks[$write->model()] ?? []))))) {
                    $this->tie(scope: $scope, local: $write->of(), remote: $found->ref);

                    return new WriteAnswer(result: WriteResult::FoundThere, ref: $found->ref);
                }
            }
        }
        $this->writes[] = ['name' => $write->name(), 'values' => $write->values(), 'on' => $write->on()?->id];
        $ref = match ($write->method()) {
            'create' => $this->create(model: $write->model(), values: $write->values()),
            'write' => $this->change(ref: $write->on(), values: $write->values()),
            default => $write->on(),
        };
        if ($write->method() === 'create') {
            $this->tie(scope: $scope, local: $write->of(), remote: $ref);
        }

        return new WriteAnswer(result: WriteResult::Done, ref: $ref);
    }

    public function remoteOf(OdooScope $scope, LocalRef $local, string $model): ?RemoteRef
    {
        return $this->links[$this->key(scope: $scope, local: $local, model: $model)]['remote'] ?? null;
    }

    public function localOf(OdooScope $scope, RemoteRef $remote, string $type): ?LocalRef
    {
        foreach ($this->links as $key => $link) {
            if (str_starts_with($key, "{$scope->id}|") && $link['remote'] == $remote && $link['local']->type === $type) {
                return $link['local'];
            }
        }

        return null;
    }

    public function tie(OdooScope $scope, LocalRef $local, RemoteRef $remote, array $agreed = []): void
    {
        $key = $this->key(scope: $scope, local: $local, model: $remote->model);
        $there = $this->localOf(scope: $scope, remote: $remote, type: $local->type);
        if ((isset($this->links[$key]) && $this->links[$key]['remote'] != $remote) || ($there !== null && [$there->id, $there->line] !== [$local->id, $local->line])) {
            throw new AlreadyTied(local: $local, remote: $remote);
        }
        $this->links[$key] = ['remote' => $remote, 'agreed' => $agreed + ($this->links[$key]['agreed'] ?? []), 'local' => new LocalRef(type: $local->type, id: $local->id, line: $local->line)];
    }

    public function referenceOf(OdooScope $scope, LocalRef $local, int $longest = 64, bool $withVersion = false): string
    {
        return "SHOP-C{$scope->companyId}-" . strtoupper($local->type) . "-{$local->id}" . ($local->line === '' ? '' : ".{$local->line}");
    }

    public function lastAgreed(OdooScope $scope, LocalRef $local, string $model): array
    {
        return $this->links[$this->key(scope: $scope, local: $local, model: $model)]['agreed'] ?? [];
    }

    public function direction(OdooScope $scope, OdooDomain $domain, ?string $field = null): SyncDirection
    {
        return $this->directions[$field] ?? $this->directions[$domain->value] ?? SyncDirection::Both;
    }

    public function decidesOn(OdooScope $scope, OdooDomain $domain, string $field): string
    {
        return $this->deciders[$field] ?? 'ask';
    }

    public function startsOn(OdooScope $scope, OdooDomain $domain): ?string
    {
        return $this->startsOn;
    }

    public function setting(OdooScope $scope, OdooDomain $domain, string $name): mixed
    {
        return $this->settings[$name] ?? null;
    }

    public function openFor(OdooDomain $domain): array
    {
        return $this->scopes;
    }

    public function of(ShopEvent $event): ?OdooScope
    {
        return $this->scopes[0] ?? null;
    }

    public function byId(int $id): ?OdooScope
    {
        return array_values(array_filter($this->scopes, static fn (OdooScope $scope): bool => $scope->id === $id))[0] ?? null;
    }

    /** @param array<string, mixed> $values */
    private function create(string $model, array $values): RemoteRef
    {
        $lines = $values['attribute_line_ids'] ?? [];
        unset($values['attribute_line_ids']);
        $ref = $this->put(model: $model, values: $values);
        if ($model === 'product.template') {
            $this->edit(ref: $ref, values: ['weight_uom_name' => 'kg', 'currency_id' => [1, 'SAR']]);
            $this->attributeLines(template: $ref->id, commands: $lines);
        }

        return $ref;
    }

    /** @param array<string, mixed> $values */
    private function change(RemoteRef $ref, array $values): RemoteRef
    {
        $lines = $values['attribute_line_ids'] ?? [];
        unset($values['attribute_line_ids']);
        foreach ($this->rounds[$ref->model] ?? [] as $field => $decimals) {
            $values = isset($values[$field]) ? [$field => number_format((float) $values[$field], $decimals, '.', '')] + $values : $values;
        }
        $this->edit(ref: $ref, values: $values);
        if ($lines !== []) {
            $this->attributeLines(template: $ref->id, commands: $lines);
        }

        return $ref;
    }

    /** Odoo makes a variant for every combination of the values, and archives none here. @param list<array<int, mixed>> $commands */
    private function attributeLines(int $template, array $commands): void
    {
        foreach ($commands as $command) {
            if ($command[0] === 0) {
                $this->put(model: 'product.template.attribute.line', values: ['product_tmpl_id' => $template, 'attribute_id' => $command[2]['attribute_id'], 'value_ids' => $command[2]['value_ids'][0][2]]);
                $this->records['product.template'][$template]['attribute_line_ids'][] = array_key_last($this->records['product.template.attribute.line']);
            } else {
                $this->records['product.template.attribute.line'][$command[1]]['value_ids'] = [...$this->records['product.template.attribute.line'][$command[1]]['value_ids'], ...array_column($command[2]['value_ids'], 1)];
            }
        }
        $combinations = [[]];
        foreach ($this->records['product.template.attribute.line'] ?? [] as $line) {
            if ($line['product_tmpl_id'] !== $template) {
                continue;
            }
            $longer = [];
            foreach ($combinations as $combination) {
                foreach ($line['value_ids'] as $value) {
                    $longer[] = [...$combination, $this->valueOfTemplate(template: $template, attribute: $line['attribute_id'], value: $value)];
                }
            }
            $combinations = $longer;
        }
        $there = array_column(array_filter($this->records['product.product'] ?? [], static fn (array $variant): bool => $variant['product_tmpl_id'] === $template), 'product_template_attribute_value_ids');
        foreach ($combinations as $combination) {
            if (!in_array($combination, $there, true)) {
                $this->put(model: 'product.product', values: ['product_tmpl_id' => $template, 'default_code' => false, 'barcode' => false, 'product_template_attribute_value_ids' => $combination, 'weight' => '0', 'weight_uom_name' => 'kg', 'display_name' => "variant of {$template}"]);
            }
        }
    }

    private function valueOfTemplate(int $template, int $attribute, int $value): int
    {
        foreach ($this->records['product.template.attribute.value'] ?? [] as $id => $known) {
            if ($known['product_tmpl_id'] === $template && $known['product_attribute_value_id'] === $value) {
                return $id;
            }
        }

        return $this->put(model: 'product.template.attribute.value', values: ['product_tmpl_id' => $template, 'attribute_id' => $attribute, 'product_attribute_value_id' => $value])->id;
    }

    /** @param list<string> $fields */
    private function read(string $model, int $id, array $fields): RemoteRecord
    {
        $values = $this->records[$model][$id];
        $unknown = array_intersect($fields, $this->lacks[$model] ?? []);
        if ($unknown !== []) {
            throw new RuntimeException("{$model} has no " . implode(', ', $unknown) . '.');
        }

        return new RemoteRecord(ref: new RemoteRef(model: $model, id: $id), values: array_combine($fields, array_map(static fn (string $field): mixed => $values[$field] ?? false, $fields)));
    }

    /** @param array<string, mixed> $values @param list<mixed> $where */
    private function fits(int $id, array $values, array $where): bool
    {
        $asksForArchived = array_filter($where, static fn (mixed $term): bool => is_array($term) && in_array($term[0], ['active', 'id'], true)) !== [];
        $answer = $asksForArchived || ($values['active'] ?? true) === true;
        for ($at = 0; $at < count($where); $at++) {
            if ($where[$at] === '|') {
                $answer = $answer && ($this->holds(id: $id, values: $values, term: $where[$at + 1]) || $this->holds(id: $id, values: $values, term: $where[$at + 2]));
                $at += 2;
            } else {
                $answer = $answer && $this->holds(id: $id, values: $values, term: $where[$at]);
            }
        }

        return $answer;
    }

    /** @param array<string, mixed> $values @param array{0: string, 1: string, 2: mixed} $term */
    private function holds(int $id, array $values, array $term): bool
    {
        [$field, $operator, $expected] = $term;
        $value = $field === 'id' ? $id : ($values[$field] ?? false);
        $value = is_array($value) && isset($value[1]) && is_string($value[1]) ? $value[0] : $value;

        return match ($operator) {
            '=' => is_numeric($value) && is_numeric($expected) ? (float) $value === (float) $expected : $value === $expected,
            'in' => in_array($value, $expected, true),
            '>' => $value > $expected,
            'ilike' => is_string($value) && stripos($value, $expected) !== false,
            '=like' => is_string($value) && str_starts_with($value, stripslashes(rtrim($expected, '%'))),
        };
    }

    /** @param array<string, mixed> $values @return list<string> */
    private function fieldsOf(array $values): array
    {
        $fields = [];
        foreach ($values as $field => $value) {
            $lines = is_array($value) ? array_filter($value, static fn (mixed $command): bool => is_array($command) && is_array($command[2] ?? null) && is_string(array_key_first($command[2]))) : [];
            $fields = [...$fields, $field, ...($lines === [] ? [] : array_map(static fn (string $nested): string => "{$field}.{$nested}", array_keys(array_merge(...array_column($lines, 2)))))];
        }

        return $fields;
    }

    private function key(OdooScope $scope, LocalRef $local, string $model): string
    {
        return implode('|', [$scope->id, $local->type, $local->id, $local->line, $model]);
    }
}
