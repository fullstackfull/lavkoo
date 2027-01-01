<?php

namespace Tests\Support\Odoo;

use DateTimeImmutable;
use DateTimeZone;
use Throwable;

/** The records of one Odoo database and what its ORM does with them: fields, links, searches, companies, rights, and one transaction for one call. */
final class FakeOdooRecords
{
    /** @var array<string, array<int, array<string, mixed>>> */
    private array $rows = [];

    /** @var array<string, int> */
    private array $lastId = [];

    /** @var array<string, int> */
    private array $counters = [];

    /** @var array<string, array{0: string, 1: int}> external id => model, id */
    private array $externalIds = [];

    /** @var list<FakeOdooApp> */
    private array $apps;

    /** @var array<string, array<string, string>> login => model => the letters of c, r, w, d */
    public array $rights;

    public readonly FakeOdooShape $shape;

    /** Every call has one moment, kept in millionths and answered in whole seconds. */
    public DateTimeImmutable $now;

    public function __construct(string $release)
    {
        $this->shape = FakeOdooShape::of($release);
        $this->rights = $this->shape->rights;
        $this->now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $this->apps = [new FakeOdooCatalogue($this), new FakeOdooStock($this), new FakeOdooSales($this), new FakeOdooPurchases($this), new FakeOdooBooks($this), new FakeOdooExpenses($this)];
    }

    /** @return array<string, mixed> */
    public function __serialize(): array
    {
        return ['release' => $this->shape->release, 'rows' => $this->rows, 'lastId' => $this->lastId, 'counters' => $this->counters, 'externalIds' => $this->externalIds, 'rights' => $this->rights];
    }

    /** @param array<string, mixed> $kept */
    public function __unserialize(array $kept): void
    {
        $this->__construct($kept['release']);
        [$this->rows, $this->lastId, $this->counters, $this->externalIds, $this->rights] = [$kept['rows'], $kept['lastId'], $kept['counters'], $kept['externalIds'], $kept['rights']];
    }

    /** @template T @param class-string<T> $app @return T */
    public function app(string $app): FakeOdooApp
    {
        foreach ($this->apps as $candidate) {
            if ($candidate instanceof $app) {
                return $candidate;
            }
        }

        throw new FakeOdooDoesNotKnow($app);
    }

    /** All of it or none of it. */
    public function transaction(callable $work): mixed
    {
        $before = [$this->rows, $this->lastId, $this->counters, $this->externalIds];
        try {
            return $work();
        } catch (Throwable $failure) {
            // The numbers of the records are not given back, as in PostgreSQL.
            [$this->rows, , $this->counters, $this->externalIds] = $before;
            throw $failure;
        }
    }

    // ---- without asking who: for the applications and for tests ----------------------------------------------------

    /** @return array<string, mixed> */
    public function row(string $model, int $id): array
    {
        return $this->rows[$model][$id] ?? throw new FakeOdooDoesNotKnow("There is no {$model} {$id}.");
    }

    public function exists(string $model, int $id): bool
    {
        return isset($this->rows[$model][$id]);
    }

    public function value(string $model, int $id, string $field): mixed
    {
        return $this->row($model, $id)[$field] ?? $this->shape->field($model, $field)?->empty() ?? false;
    }

    /** @param array<string, mixed> $values */
    public function add(string $model, array $values): int
    {
        $id = $this->lastId[$model] = ($this->lastId[$model] ?? 0) + 1;
        $this->rows[$model][$id] = ['id' => $id, 'create_date' => $this->stamp(), 'write_date' => $this->stamp(), ...$values];

        return $id;
    }

    /** @param array<string, mixed> $values */
    public function set(string $model, int $id, array $values): void
    {
        $this->rows[$model][$id] = [...$this->row($model, $id), ...$values, 'write_date' => $this->stamp()];
    }

    public function touch(string $model, int $id): void
    {
        $this->set($model, $id, []);
    }

    public function remove(string $model, int $id): void
    {
        unset($this->rows[$model][$id]);
    }

    /** @param array<string, mixed>|callable(array<string, mixed>): bool $where @return list<int> */
    public function ids(string $model, array|callable $where = []): array
    {
        $fits = is_callable($where) ? $where : static function (array $row) use ($where): bool {
            foreach ($where as $field => $value) {
                if (($row[$field] ?? false) !== $value) {
                    return false;
                }
            }

            return true;
        };

        return array_keys(array_filter($this->rows[$model] ?? [], $fits));
    }

    /** @param array<string, mixed>|callable(array<string, mixed>): bool $where */
    public function first(string $model, array|callable $where): ?int
    {
        return $this->ids($model, $where)[0] ?? null;
    }

    public function next(string $counter): int
    {
        return $this->counters[$counter] = ($this->counters[$counter] ?? 0) + 1;
    }

    public function stamp(): string
    {
        return $this->now->format('Y-m-d H:i:s.u');
    }

    public function today(): string
    {
        return $this->now->format('Y-m-d');
    }

    // ---- as a user, with rights and companies ----------------------------------------------------------------------

    public function mayDo(FakeOdooEnv $env, string $model, string $letter): bool
    {
        return $env->isRoot || str_contains($this->rights[$env->login][$model] ?? '', $letter);
    }

    public function demand(FakeOdooEnv $env, string $model, string $letter): void
    {
        if (!$this->mayDo($env, $model, $letter)) {
            $verb = ['c' => 'create', 'r' => 'access', 'w' => 'modify', 'd' => 'delete'][$letter];
            throw FakeOdooRefusal::right("You are not allowed to {$verb} '{$this->shape->nameOf($model)}' ({$model}) records.\n\nContact your administrator to request access if necessary.");
        }
    }

    /** Whether the companies of the call let the record be seen. */
    public function isSeen(FakeOdooEnv $env, string $model, int $id): bool
    {
        if ($env->isRoot) {
            return true;
        }
        if ($model === 'res.company') {
            return in_array($id, $env->companies, true);
        }
        $companies = $this->companiesOf($model, $id);

        return $companies === [] || array_intersect($companies, $env->companies) !== [];
    }

    /** @return list<int> */
    private function companiesOf(string $model, int $id): array
    {
        if ($this->shape->has($model, 'company_ids') && $model !== 'res.users') {
            return $this->value($model, $id, 'company_ids');
        }
        if (!$this->shape->has($model, 'company_id')) {
            return [];
        }
        $company = $this->raw($model, $id, 'company_id');

        return is_int($company) ? [$company] : [];
    }

    /** @param list<int> $ids */
    private function demandSeen(FakeOdooEnv $env, string $model, array $ids, string $verb): void
    {
        foreach ($ids as $id) {
            if (!$this->isSeen($env, $model, $id)) {
                throw FakeOdooRefusal::right("Uh-oh! Looks like you have stumbled upon some top-secret records.\n\nSorry, {$this->value('res.users', $env->userId, 'name')} (id={$env->userId}) doesn't have '{$verb}' access to:\n- {$this->shape->nameOf($model)} ({$model})\n\nIf you really, really need access, perhaps you can win over your friendly administrator with a batch of freshly baked cookies.");
            }
        }
    }

    /** @param array<string, mixed> $values */
    public function create(FakeOdooEnv $env, string $model, array $values): int
    {
        $this->demand($env, $model, 'c');
        $this->demandFields($model, array_keys($values), 'in');
        $isVariantAlone = $model === 'product.product' && !isset($values['product_tmpl_id']);
        foreach ($this->apps as $app) {
            $standing = $app->standsAlready($env, $model, $values);
            if ($standing !== null) {
                $this->write($env, $model, [$standing], $values);

                return $standing;
            }
            $values += $this->inWholeSeconds($model, $app->defaults($env, $model, $values));
        }
        if ($this->shape->has($model, 'active') && !$this->shape->field($model, 'active')->isWorkedOut && $this->shape->field($model, 'active')->related === null) {
            $values += ['active' => true];
        }
        // What the simulator notes for itself, and defaults of a field that another release has, are kept as they are.
        $notes = array_diff_key($values, $this->shape->fields($model));
        [$own, $elsewhere, $lines] = $this->sort($env, $model, array_diff_key($values, $notes));
        // A variant made by itself has given these to the template that was made for it.
        $elsewhere = $isVariantAlone ? [] : $elsewhere;
        foreach ($this->shape->fields($model) as $name => $field) {
            if ($field->isRequired && !$field->isWorkedOut && $field->related === null && $this->canBeMissing($field) && in_array($own[$name] ?? false, [false, null], true) && !isset($elsewhere[$name])) {
                throw FakeOdooRefusal::invalid("The operation cannot be completed:\n- Create/update: a mandatory field is not set.\nModel: {$model}\nField: {$name}");
            }
        }
        $id = $this->add($model, [...$notes, ...$own, 'create_uid' => $env->userId, 'write_uid' => $env->userId]);
        $this->writeElsewhere($env, $model, $id, $elsewhere);
        $this->writeLines($env, $model, $id, $lines);
        foreach ($this->apps as $app) {
            $app->made($env, $model, $id);
        }
        $this->demandCompany($env, $model, $id);

        return $id;
    }

    /** @param array<string, mixed> $values @return array<string, mixed> */
    private function inWholeSeconds(string $model, array $values): array
    {
        foreach ($values as $name => $value) {
            if (is_string($value) && $this->shape->field($model, $name)?->type === 'datetime') {
                $values[$name] = substr($value, 0, 19);
            }
        }

        return $values;
    }

    private function canBeMissing(FakeOdooField $field): bool
    {
        // The selections and figures that are asked for have a default there; what a caller can really forget is a link or a name.
        return in_array($field->type, ['many2one', 'char', 'date'], true) && !in_array($field->name, ['company_id', 'currency_id', 'move_id', 'country_id', 'tax_group_id', 'resource_id', 'version_id', 'lot_stock_id', 'view_location_id'], true);
    }

    private function demandCompany(FakeOdooEnv $env, string $model, int $id): void
    {
        if ($this->isSeen($env, $model, $id)) {
            return;
        }
        if (!in_array($this->raw($model, $id, 'company_id'), $this->companiesOfUser($env), true)) {
            throw FakeOdooRefusal::right('Access to unauthorized or invalid companies.');
        }
        // 17.0 took an order for the user's second company with only the first in the context; the releases after it refuse.
        if ($this->shape->major() < 18 && $model === 'sale.order' && in_array($this->raw($model, $id, 'company_id'), $this->companiesOfUser($env), true)) {
            return;
        }
        $this->demandSeen($env, $model, [$id], 'create');
    }

    /** @return list<int> */
    public function companiesOfUser(FakeOdooEnv $env): array
    {
        return $this->value('res.users', $env->userId, 'company_ids');
    }

    /** @param list<int> $ids @param array<string, mixed> $values */
    public function write(FakeOdooEnv $env, string $model, array $ids, array $values): bool
    {
        $this->demand($env, $model, 'w');
        $this->demandFields($model, array_keys($values), 'in');
        $this->demandThere($env, $model, $ids);
        $this->demandSeen($env, $model, $ids, 'write');
        foreach ($ids as $id) {
            foreach ($this->apps as $app) {
                $app->beforeChange($env, $model, $id, $values);
            }
            $before = $this->row($model, $id);
            [$own, $elsewhere, $lines] = $this->sort($env, $model, $values, $id);
            $this->set($model, $id, [...$own, 'write_uid' => $env->userId]);
            $this->writeElsewhere($env, $model, $id, $elsewhere);
            $this->writeLines($env, $model, $id, $lines);
            if ($model === 'product.template') {
                // `write_date` of a variant is the later of its own and that of its template.
                array_map(fn (int $variant) => $this->touch('product.product', $variant), $this->ids('product.product', ['product_tmpl_id' => $id]));
            }
            foreach ($this->apps as $app) {
                $app->changed($env, $model, $id, $before, array_keys($values));
            }
        }

        return true;
    }

    /** @param list<int> $ids */
    public function unlink(FakeOdooEnv $env, string $model, array $ids): bool
    {
        $this->demand($env, $model, 'd');
        foreach ($ids as $id) {
            if (!$this->exists($model, $id)) {
                continue;
            }
            $this->demandSeen($env, $model, [$id], 'unlink');
            foreach ($this->apps as $app) {
                $app->beforeDelete($env, $model, $id);
            }
            foreach ($this->shape->fields($model) as $field) {
                if ($field->type === 'one2many' && $field->inverse !== null && $this->shape->field((string) $field->of, $field->inverse)?->isRequired) {
                    foreach ($this->ids((string) $field->of, [$field->inverse => $id]) as $line) {
                        $this->remove((string) $field->of, $line);
                    }
                }
            }
            $this->remove($model, $id);
        }

        return true;
    }

    /**
     * @param list<mixed> $domain
     * @return list<int>
     */
    public function search(FakeOdooEnv $env, string $model, array $domain, int $offset = 0, ?int $limit = null, ?string $order = null): array
    {
        $this->demand($env, $model, 'r');
        if ($env->says('active_test', true) && $this->shape->has($model, 'active') && !str_contains((string) json_encode($domain), '"active"')) {
            $domain = $domain === [] ? [['active', '=', true]] : ['&', ['active', '=', true], ...$this->withAnds($domain)];
        }
        $fits = FakeOdooDomain::read($this, $env, $model, $domain);
        $ids = array_values(array_filter(array_keys($this->rows[$model] ?? []), fn (int $id): bool => $this->isSeen($env, $model, $id) && $fits($id)));
        $ids = $this->ordered($env, $model, $ids, $order);

        return array_slice($ids, $offset, $limit ?: null);
    }

    /** @param list<mixed> $domain @return list<mixed> */
    private function withAnds(array $domain): array
    {
        $open = 1;
        foreach ($domain as $part) {
            $open += $part === '&' || $part === '|' ? 1 : ($part === '!' ? 0 : -1);
        }

        return [...array_fill(0, max(0, -$open), '&'), ...$domain];
    }

    /** @param list<int> $ids @return list<int> */
    private function ordered(FakeOdooEnv $env, string $model, array $ids, ?string $order): array
    {
        $isAskedFor = $order !== null;
        $order ??= $this->shape->orderOf($model);
        $keys = array_map(static fn (string $part): array => [...preg_split('/\s+/', trim($part)), 'asc'], explode(',', $order));
        foreach ($keys as [$field]) {
            $this->demandFields($model, [$field]);
        }
        $values = [];
        foreach ($ids as $id) {
            foreach ($keys as $position => [$field]) {
                $values[$id][$position] = $this->sortedBy($env, $model, $id, $field, $isAskedFor);
            }
        }
        usort($ids, static function (int $left, int $right) use ($values, $keys): int {
            foreach ($keys as $position => [, $direction]) {
                [$one, $other] = [$values[$left][$position], $values[$right][$position]];
                // Nothing stands behind everything, as the database has it: last going up, first going down.
                $difference = $one === null || $other === null ? ($one === null) <=> ($other === null) : (is_string($one) ? strcmp($one, (string) $other) : $one <=> $other);
                if ($difference !== 0) {
                    return strtolower($direction) === 'desc' ? -$difference : $difference;
                }
            }

            return $left <=> $right;
        });

        return $ids;
    }

    private function sortedBy(FakeOdooEnv $env, string $model, int $id, string $name, bool $isAskedFor): mixed
    {
        $field = $this->shape->field($model, $name);
        try {
            $value = $this->get($env->asRoot(), $model, $id, $name);
        } catch (FakeOdooDoesNotKnow $unknown) {
            return $isAskedFor ? throw $unknown : null;
        }

        return $value === false && $field->type !== 'boolean' ? null : $value;
    }

    /**
     * @param list<int> $ids
     * @param list<string> $fields none for all that the simulator knows
     * @return list<array<string, mixed>>
     */
    public function read(FakeOdooEnv $env, string $model, array $ids, array $fields): array
    {
        $this->demand($env, $model, 'r');
        $this->demandFields($model, $fields);
        // Ids that are not there are left out without a word.
        $ids = array_values(array_filter($ids, fn (int $id): bool => $this->exists($model, $id)));
        $this->demandSeen($env, $model, $ids, 'read');
        $all = $fields === [];
        $names = $all ? array_keys($this->shape->fields($model)) : $fields;

        return array_map(function (int $id) use ($env, $model, $names, $all): array {
            $row = ['id' => $id];
            foreach ($names as $name) {
                if ($name === 'id') {
                    continue;
                }
                try {
                    $row[$name] = $this->answered($env, $model, $id, $name);
                } catch (FakeOdooDoesNotKnow $unknown) {
                    // Who asks for everything gets what there is; who asks for a field by name is told that it is not worked out here.
                    if (!$all) {
                        throw $unknown;
                    }
                }
            }

            return $row;
        }, $ids);
    }

    /** A value as it leaves the server: links with their names, moments in whole seconds. */
    private function answered(FakeOdooEnv $env, string $model, int $id, string $name): mixed
    {
        $field = $this->shape->field($model, $name);
        $value = $this->get($env, $model, $id, $name);

        return match (true) {
            $field->type === 'many2one' => is_int($value) ? [$value, $this->label($env, (string) $field->of, $value)] : false,
            $field->isMany() => array_values(array_filter($value, fn (int $other): bool => !$this->shape->hasModel((string) $field->of) || $this->isKnownActive($env, (string) $field->of, $other))),
            $field->type === 'datetime' => is_string($value) ? substr($value, 0, 19) : false,
            $value === null => false,
            default => $value,
        };
    }

    private function isKnownActive(FakeOdooEnv $env, string $model, int $id): bool
    {
        return $this->exists($model, $id) && (!$env->says('active_test', true) || ($this->row($model, $id)['active'] ?? true) !== false);
    }

    public function label(FakeOdooEnv $env, string $model, int $id): string
    {
        if (!$this->exists($model, $id)) {
            return "{$model},{$id}";
        }
        $given = $this->ask($env, $model, $id, 'display_name');
        if (is_string($given) && $given !== FakeOdooApp::NOT_MINE) {
            return $given;
        }
        $name = $this->shape->has($model, 'name') ? $this->get($env->asRoot(), $model, $id, 'name') : false;

        return is_string($name) && $name !== '' ? $name : "{$model},{$id}";
    }

    /** A value as the ORM holds it: ids for links. */
    public function get(FakeOdooEnv $env, string $model, int $id, string $name): mixed
    {
        $field = $this->shape->field($model, $name) ?? throw FakeOdooRefusal::broken("Invalid field '{$name}' on '{$model}'");
        if ($name === 'id') {
            return $id;
        }
        if ($name === 'display_name') {
            return $this->label($env, $model, $id);
        }
        $given = $this->ask($env, $model, $id, $name);
        if ($given !== FakeOdooApp::NOT_MINE) {
            return $given;
        }
        $row = $this->row($model, $id);
        if ($field->isPerCompany) {
            return $row[$name . '@'][$env->company()] ?? $row[$name] ?? $field->empty();
        }
        if ($field->related !== null && !array_key_exists($name, $row)) {
            return $this->follow($env, $model, $id, $field->related);
        }
        if ($field->type === 'one2many' && $field->inverse !== null && !array_key_exists($name, $row)) {
            return $this->shape->hasModel((string) $field->of) ? $this->ids((string) $field->of, [$field->inverse => $id]) : [];
        }
        if (!array_key_exists($name, $row) && $field->isWorkedOut) {
            throw new FakeOdooDoesNotKnow("Odoo works out {$model}.{$name} by itself, and the simulator does not: ask the lab to add it.");
        }

        return $row[$name] ?? $field->empty();
    }

    private function ask(FakeOdooEnv $env, string $model, int $id, string $name): mixed
    {
        foreach ($this->apps as $app) {
            $given = $app->worksOut($env, $model, $id, $name);
            if ($given !== FakeOdooApp::NOT_MINE) {
                return $given;
            }
        }

        return FakeOdooApp::NOT_MINE;
    }

    public function follow(FakeOdooEnv $env, string $model, int $id, string $path): mixed
    {
        [$name, $rest] = array_pad(explode('.', $path, 2), 2, null);
        $value = $this->get($env, $model, $id, $name);
        if ($rest === null) {
            return $value;
        }
        $of = (string) $this->shape->field($model, $name)?->of;

        return is_int($value) ? $this->follow($env, $of, $value, $rest) : ($this->shape->field($of, explode('.', $rest)[0])?->empty() ?? false);
    }

    /** For looking, without a user: the value in the first company of the record. */
    public function raw(string $model, int $id, string $name): mixed
    {
        $stored = $this->row($model, $id);
        if (array_key_exists($name, $stored)) {
            return $stored[$name];
        }

        return $this->get($this->rootEnv(), $model, $id, $name);
    }

    public function rootEnv(?int $company = null): FakeOdooEnv
    {
        $companies = $this->ids('res.company');

        return new FakeOdooEnv('__system__', 1, $company === null ? $companies : [$company], [], true);
    }

    // ---- what is written, checked and sorted -----------------------------------------------------------------------

    /** @param list<string> $names */
    private function demandFields(string $model, array $names, string $word = 'on'): void
    {
        $word = $this->shape->major() < 19 ? 'on model' : $word;
        foreach ($names as $name) {
            if (!is_string($name) || !$this->shape->has($model, $name)) {
                throw FakeOdooRefusal::broken("Invalid field '" . (is_string($name) ? $name : json_encode($name)) . "' {$word} '{$model}'");
            }
        }
    }

    /** @param list<int> $ids */
    public function demandThere(FakeOdooEnv $env, string $model, array $ids): void
    {
        foreach ($ids as $id) {
            if (!$this->exists($model, $id)) {
                throw FakeOdooRefusal::gone($model, $id, $env->userId);
            }
        }
    }

    /**
     * @param array<string, mixed> $values
     * @return array{0: array<string, mixed>, 1: array<string, mixed>, 2: array<string, list<mixed>>} its own, those of the record it stands on, its lines
     */
    private function sort(FakeOdooEnv $env, string $model, array $values, ?int $id = null): array
    {
        [$own, $elsewhere, $lines] = [[], [], []];
        foreach ($values as $name => $value) {
            $field = $this->shape->field($model, $name);
            if ($field->related !== null && $model === 'product.product') {
                $elsewhere[$name] = $value;
            } elseif ($field->type === 'one2many' || ($field->type === 'many2many' && is_array($value) && $field->related === null)) {
                $lines[$name] = is_array($value) ? $value : [];
            } elseif ($field->isPerCompany) {
                $own[$name . '@'] = [$env->company() => $this->checked($model, $field, $value)] + ($id === null ? [] : ($this->row($model, $id)[$name . '@'] ?? []));
            } elseif ($field->related === null || $field->related === '') {
                $own[$name] = $this->checked($model, $field, $value);
            } elseif ($value !== false && $value !== null) {
                $own[$name] = $this->checked($model, $field, $value);
            }
        }

        return [$own, $elsewhere, $lines];
    }

    private function checked(string $model, FakeOdooField $field, mixed $value): mixed
    {
        if ($value === null || $value === false) {
            return $field->type === 'boolean' ? false : $field->empty();
        }

        return match ($field->type) {
            'float', 'monetary' => $this->figure($model, $field, $value),
            'integer' => is_numeric($value) ? (int) $value : throw FakeOdooRefusal::broken("invalid literal for int() with base 10: '{$value}'"),
            'boolean' => (bool) $value,
            'selection' => in_array((string) $value, $field->options, true) ? (string) $value : throw FakeOdooRefusal::broken("Wrong value for {$model}.{$field->name}: '{$value}'"),
            'date' => preg_match('/^\d{4}-\d{2}-\d{2}/', (string) $value) === 1 ? substr((string) $value, 0, 10) : throw FakeOdooRefusal::broken("time data '{$value}' does not match format '%Y-%m-%d'"),
            'datetime' => preg_match('/^\d{4}-\d{2}-\d{2}( \d{2}:\d{2}:\d{2})?$/', (string) $value) === 1 ? (string) $value : throw FakeOdooRefusal::broken("time data '{$value}' does not match format '%Y-%m-%d %H:%M:%S'"),
            'many2one' => $this->link($model, $field, $value),
            'char', 'text', 'html' => is_array($value) ? throw FakeOdooRefusal::broken("Wrong value for {$model}.{$field->name}") : (string) $value,
            default => $value,
        };
    }

    private function figure(string $model, FakeOdooField $field, mixed $value): float
    {
        if (!is_numeric($value)) {
            throw FakeOdooRefusal::broken("could not convert string to float: '" . (is_scalar($value) ? $value : json_encode($value)) . "'");
        }

        // 17.0 rounds a price to the decimals of `Product Price`, two unless somebody raised them; the later releases keep what they were given.
        return $this->shape->major() < 18 && in_array($field->name, ['price_unit', 'list_price', 'standard_price', 'price', 'fixed_price'], true) ? round((float) $value, 2) : (float) $value;
    }

    private function link(string $model, FakeOdooField $field, mixed $value): int
    {
        if (!is_int($value) && !(is_string($value) && ctype_digit($value))) {
            throw FakeOdooRefusal::broken("Wrong value for {$model}.{$field->name}: " . json_encode($value));
        }
        if ($this->shape->hasModel((string) $field->of) && !$this->exists((string) $field->of, (int) $value)) {
            throw $this->brokenLink($model, $field->name);
        }

        return (int) $value;
    }

    private function brokenLink(string $model, string $name): FakeOdooRefusal
    {
        $called = ucfirst(str_replace('_', ' ', (string) preg_replace('/_ids?$/', '', $name)));

        return FakeOdooRefusal::invalid($this->shape->major() >= 19
            ? "The operation cannot be completed: Another model is using the record you are trying to delete.\n\nThe troublemaker is: '{$this->shape->nameOf($model)}' ({$model})\nThanks to the following constraint: '{$called}' ({$name})\nHow about archiving the record instead?"
            : "The operation cannot be completed: another model requires the record being deleted. If possible, archive it instead.\n\nModel: {$this->shape->nameOf($model)} ({$model})\nConstraint: " . str_replace('.', '_', $model) . "_{$name}_fkey");
    }

    /** @param array<string, mixed> $values */
    private function writeElsewhere(FakeOdooEnv $env, string $model, int $id, array $values): void
    {
        if ($values === []) {
            return;
        }
        $onIt = $this->value($model, $id, 'product_tmpl_id');
        if (is_int($onIt)) {
            $this->write($env->asRoot(), 'product.template', [$onIt], $values);
        }
    }

    /** @param array<string, list<mixed>> $lines the commands of Odoo: 0 make, 1 change, 2 delete, 3 let go, 4 add, 5 clear, 6 these and no others */
    private function writeLines(FakeOdooEnv $env, string $model, int $id, array $lines): void
    {
        foreach ($lines as $name => $commands) {
            $field = $this->shape->field($model, $name);
            $of = (string) $field->of;
            $kept = $field->type === 'many2many' ? $this->value($model, $id, $name) : [];
            foreach ($commands as $command) {
                if (!is_array($command)) {
                    $command = [4, $command, 0];
                }
                [$what, $which, $values] = array_pad(array_values($command), 3, 0);
                if ($field->type === 'many2many') {
                    $kept = match ($what) {
                        0 => [...$kept, $this->create($env, $of, (array) $values)],
                        1 => $this->write($env, $of, [$which], (array) $values) ? $kept : $kept,
                        2, 3 => array_values(array_diff($kept, [$which])),
                        4 => array_values(array_unique([...$kept, (int) $which])),
                        5 => [],
                        6 => array_values(array_map('intval', (array) $values)),
                        default => throw FakeOdooRefusal::broken("Wrong command {$what} for {$model}.{$name}"),
                    };
                    $this->demandLinks($env, $model, $name, $of, $kept);

                    continue;
                }
                $inverse = $field->inverse ?? throw new FakeOdooDoesNotKnow("Lines of {$model}.{$name} cannot be written in the simulator.");
                match ($what) {
                    0 => $this->create($env, $of, [...(array) $values, $inverse => $id]),
                    1 => $this->write($env, $of, [$which], (array) $values),
                    2 => $this->unlink($env, $of, [$which]),
                    4 => $this->write($env, $of, [$which], [$inverse => $id]),
                    3, 5 => array_map(fn (int $line) => $this->unlink($env->asRoot(), $of, [$line]), $what === 5 ? $this->ids($of, [$inverse => $id]) : [$which]),
                    6 => array_map(fn (int $line) => $this->write($env, $of, [$line], [$inverse => $id]), array_map('intval', (array) $values)),
                    default => throw FakeOdooRefusal::broken("Wrong command {$what} for {$model}.{$name}"),
                };
            }
            if ($field->type === 'many2many') {
                $this->set($model, $id, [$name => $kept]);
            }
        }
    }

    /** @param list<int> $ids */
    private function demandLinks(FakeOdooEnv $env, string $model, string $name, string $of, array $ids): void
    {
        if (!$this->shape->hasModel($of)) {
            return;
        }
        foreach ($ids as $id) {
            if (!$this->exists($of, $id)) {
                throw $this->brokenLink($model, $name);
            }
        }
        $this->demandSeen($env, $of, $ids, 'read');
    }

    // ---- external ids ----------------------------------------------------------------------------------------------

    /**
     * `load`: rows of text, found again by their external id. The one way to write that has a unique name.
     *
     * @param list<string> $fields
     * @param list<list<string>> $data
     * @return array{ids: list<int>|false, messages: list<array<string, mixed>>, nextrow: int}
     */
    public function load(FakeOdooEnv $env, string $model, array $fields, array $data): array
    {
        $ids = [];
        foreach ($data as $line) {
            $values = array_combine($fields, $line);
            $external = $values['id'] ?? null;
            unset($values['id']);
            if (array_filter(array_keys($values), static fn (string $name): bool => str_contains($name, '/')) !== []) {
                throw new FakeOdooDoesNotKnow('load with links or lines is not simulated.');
            }
            $known = $external === null ? null : ($this->externalIds[$external] ?? null);
            if ($known !== null && $this->exists($known[0], $known[1])) {
                $this->write($env, $model, [$known[1]], $values);
                $ids[] = $known[1];

                continue;
            }
            $ids[] = $id = $this->create($env, $model, $values);
            if ($external !== null) {
                $this->externalIds[$external] = [$model, $id];
            }
        }

        return ['ids' => $ids, 'messages' => [], 'nextrow' => 0];
    }

    // ---- business methods ------------------------------------------------------------------------------------------

    /** @param list<int> $ids @param array<string, mixed> $arguments */
    public function call(FakeOdooEnv $env, string $model, string $method, array $ids, array $arguments): mixed
    {
        foreach ($this->apps as $app) {
            $given = $app->calls($env, $model, $method, $ids, $arguments);
            if ($given !== FakeOdooApp::NOT_MINE) {
                return $given;
            }
        }

        throw $this->shape->method($model, $method) === null
            ? FakeOdooRefusal::noMethod($model, $method)
            : new FakeOdooDoesNotKnow("Odoo {$this->shape->release} has {$model}.{$method}, and the simulator does not: ask the lab to add it.");
    }
}
