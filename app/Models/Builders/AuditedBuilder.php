<?php

namespace App\Models\Builders;

use App\Casts\CredentialSet;
use App\Models\BusinessSetting;
use App\Services\AuditLogger;
use App\Services\AuditTrail;
use App\Services\Settings\StoredCredentials;
use App\Services\Staff\SensitiveAdminAction;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Catches the settings writes that raise no model event.
 *
 * The observer beside this one is enough for records the application saves one at a time. Settings
 * are not written that way. `BusinessSetting::where('type', 'mail_config')->update([...])` is a
 * mass update: it never instantiates a model, so `updated` never fires, and an observer on the
 * settings models would record nothing while appearing to work. That pattern is used at roughly a
 * hundred sites — the whole `UpdateClass` trait is built on it — and rewriting them all to save
 * models individually would be a far larger change than the trail is worth.
 *
 * So the builder itself does the recording. Every settings write in the codebase already passes
 * through here, whatever call site issued it, and no call site had to be touched.
 *
 * Reading the rows before writing them costs one extra query per settings save. Settings are saved
 * by an administrator pressing a button, so that is a price nobody will ever notice; it is what
 * makes a previous value available at all.
 *
 * ## The write and its line are ONE action (G-14)
 *
 * Writing the line is not the same as the line being there to read. `AuditLogger::record()` swallows a failure on purpose -- a missing
 * note is better than a refund rolled back for want of one -- so a settings write whose line could not be written went through anyway,
 * leaving the platform's gateway credentials, its mail password or an employee role changed with nothing to say by whom. For a change
 * that decides who may do what, or which gateway takes the money, a change nobody can trace is worse than a change that did not happen.
 *
 * So every statement here is carried out through {@see SensitiveAdminAction::perform()}: one transaction around the write and its line,
 * with the trail marked fail-closed, so a line that cannot be written throws and the write is taken back. This is the one place it
 * belongs, rather than in each of the roughly hundred call sites -- a credential screen written next year is covered without being
 * remembered. `AdminRole` and the two settings models are all three audited here, which is every subject this builder serves.
 *
 * While `gcc.staff.sensitive_actions.recorded` is off -- which is how it ships -- `perform()` opens NO transaction and marks nothing: the
 * statement runs exactly as it does today, the line is still written, and a line that fails is still swallowed. With it ON and
 * `audit_logs` not migrated, every audited settings write is refused, which is the trade the switch names and the same one
 * {@see SensitiveAdminAction::performAndRecord()} already makes. An INSTALLATION is not caught by it: the installer writes the `.env` it
 * runs on from `.env.example`, which carries the switch off.
 */
class AuditedBuilder extends Builder
{
    /**
     * How many affected rows are written out individually.
     *
     * A settings save touches one row, sometimes a handful. A statement that sweeps far more than
     * that is a bulk operation, and a hundred near-identical lines would bury the trail rather than
     * fill it — so those are recorded once, as what they were.
     */
    private const MAX_ROWS = 25;

    public function update(array $values): int
    {
        return $this->asOneAction(function () use ($values): int {
            $before = $this->snapshot();
            $affected = $this->writeTo(rows: $before, values: $values);

            $this->record('updated', $before, $values);

            return $affected;
        });
    }

    public function delete(): mixed
    {
        return $this->asOneAction(function (): mixed {
            $before = $this->snapshot();
            $deleted = parent::delete();

            $this->record('deleted', $before, null);

            return $deleted;
        });
    }

    /**
     * @param  array<mixed>  $values
     */
    public function insert(array $values): bool
    {
        return $this->asOneAction(function () use ($values): bool {
            $inserted = $this->toBase()->insert(
                array_is_list($values)
                    ? array_map(fn (mixed $row): mixed => is_array($row) ? $this->encodedForTheQueryBuilder($row) : $row, $values)
                    : $this->encodedForTheQueryBuilder($values),
            );

            // One row arrives as a flat map of columns, several as a list of them.
            $rows = array_is_list($values) ? $values : [$values];
            foreach (array_slice($rows, 0, self::MAX_ROWS) as $row) {
                $this->write('created', null, is_array($row) ? $row : [], $row);
            }

            return $inserted;
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  array<string, mixed>  $values
     */
    public function updateOrInsert(array $attributes, array|callable $values = []): bool
    {
        return $this->asOneAction(function () use ($attributes, $values): bool {
            $existing = $this->clone()->where($attributes)->first();
            $resolved = is_callable($values) ? $values($existing !== null) : $values;
            $result = $this->toBase()->updateOrInsert($attributes, $this->encodedForTheQueryBuilder(values: $resolved, named: $attributes, stored: $existing));

            $this->write(
                $existing ? 'updated' : 'created',
                $existing ? AuditTrail::summarise(array_intersect_key($existing->getRawOriginal(), $resolved), $existing->getAttributes()['type'] ?? null) : null,
                $resolved,
                $existing?->getAttributes() ?? $attributes,
                $existing?->getKey(),
            );

            return $result;
        });
    }

    /**
     * The statement and its line as one action: a line an administrator's change cannot do without takes the write back with it.
     *
     * Only an administrator's, for the reason {@see \App\Models\Concerns\RecordsEveryChangeAsOneAction} sets out: these statements also
     * reach from a customer's own path and from the installer, and refusing a checkout or an installation because the trail could not be
     * written would be a logging problem turned into an outage. The line is still written in both cases; only the REFUSAL is an
     * administrator's.
     *
     * Resolved from the container per statement rather than held, because a builder is made by Eloquent -- `newEloquentBuilder($query)`
     * takes the query and nothing else -- so there is nowhere to inject it. It is a stateless reader of one config key.
     *
     * @template TResult
     * @param callable(): TResult $statement
     * @return TResult
     */
    private function asOneAction(callable $statement): mixed
    {
        return app(SensitiveAdminAction::class)->performWhenAnAdministratorIsActing($statement);
    }

    /**
     * Whether this statement is a MASS one, which is the only kind this builder records.
     *
     * A model saving or deleting ITSELF issues its statement through this builder too -- `Model::performUpdate()` is
     * `$this->newModelQuery()->where($key, ...)->update($dirty)` -- and that write already raises the model event
     * `App\Observers\AuditTrailObserver` watches. Recording it here as well would put two lines in the trail for one change, each the
     * same change read a different way. The builder of a model's own save carries that model, already existing; the builder of a mass
     * statement carries a fresh instance that exists nowhere, which is the difference between the two.
     */
    private function isAMassStatement(): bool
    {
        return !$this->model->exists;
    }

    /**
     * A settings write goes to the QUERY builder, which binds a value as it is given, while the columns that hold a gateway's or an SMS
     * provider's credentials are ONE value the model casts to an array. An array bound raw is refused -- "Array to string conversion" --
     * so a credential save could not complete at all, on any engine, although the model declares the cast that would have encoded it.
     *
     * So the cast the model declares is applied here, where the write leaves Eloquent. A value that is already text is left exactly as it
     * is, so a caller that encoded the blob itself does not get it encoded twice, and a column with no such cast is never touched.
     *
     * A set of credentials is the one value whose TEXT is not left as it is while the encryption is on (G-16): the software update and the
     * SMS request encode their set themselves, and left alone they would put the credentials back in plain text.
     *
     * @param  array<string, mixed>  $values
     * @param  array<string, mixed>  $named  the columns that say which row it is, where the values do not
     * @param  Model|null  $stored  that row as it lies there
     * @return array<string, mixed>
     */
    private function encodedForTheQueryBuilder(array $values, array $named = [], ?Model $stored = null): array
    {
        $casts = $this->model->getCasts();
        $gateway = $values['key_name'] ?? $named['key_name'] ?? null;

        foreach ($values as $column => $value) {
            $cast = $casts[$column] ?? null;

            if ($cast === CredentialSet::class && is_string($value)) {
                $values[$column] = app(StoredCredentials::class)->encodeText(text: $value, gateway: $gateway, stored: $stored?->getRawOriginal($column));
            } elseif ($cast === CredentialSet::class && is_array($value)) {
                $values[$column] = app(StoredCredentials::class)->encode(set: $value, gateway: $gateway, stored: $stored?->getRawOriginal($column));
            } elseif (is_array($value) && in_array($cast, ['array', 'json', 'object', 'collection'], true)) {
                $values[$column] = json_encode($value);
            }
        }

        $setting = $values['type'] ?? $named['type'] ?? null;
        if ($this->model instanceof BusinessSetting && is_array($values['value'] ?? null)) {
            $values['value'] = json_encode($values['value']);
        }
        if ($this->model instanceof BusinessSetting && array_key_exists('value', $values) && in_array($setting, StoredCredentials::SETTINGS, true)) {
            $values['value'] = app(StoredCredentials::class)->asSaved(stored: $stored?->getRawOriginal('value'), asked: $values['value'], named: $setting);
        }

        return $values;
    }

    /**
     * The statement itself. Where it changes keys, each row is written by itself: what a key becomes depends on what lies in its own row.
     *
     * @param \Illuminate\Support\Collection<int, Model> $rows
     * @param array<string, mixed> $values
     */
    private function writeTo(\Illuminate\Support\Collection $rows, array $values): int
    {
        if ($rows->count() < 2 || $rows->count() > self::MAX_ROWS || !$this->mayHoldAKey(values: $values)) {
            return parent::update($this->encodedForTheQueryBuilder(values: $values, named: $this->nameOf(row: $rows->first()), stored: $rows->containsOneItem() ? $rows->first() : null));
        }

        return $rows->sum(fn (Model $row): int => $this->model->newQuery()->toBase()->where($row->getKeyName(), $row->getKey())
            ->update($this->addUpdatedAtColumn($this->encodedForTheQueryBuilder(values: $values, named: $this->nameOf(row: $row), stored: $row))));
    }

    /** @param array<string, mixed> $values */
    private function mayHoldAKey(array $values): bool
    {
        return array_intersect(array_keys($values), $this->model instanceof BusinessSetting ? ['value'] : StoredCredentials::COLUMNS) !== [];
    }

    /** @return array{type: ?string, key_name: ?string} */
    private function nameOf(?Model $row): array
    {
        return ['type' => $row?->getAttributes()['type'] ?? null, 'key_name' => $row?->getAttributes()['key_name'] ?? null];
    }

    /**
     * The rows this statement is about to change, read before it changes them.
     *
     * @return \Illuminate\Support\Collection<int, Model>
     */
    private function snapshot(): \Illuminate\Support\Collection
    {
        try {
            return $this->clone()->limit(self::MAX_ROWS + 1)->get();
        } catch (\Throwable) {
            return collect();
        }
    }

    /**
     * @param  \Illuminate\Support\Collection<int, Model>  $before
     * @param  array<string, mixed>|null  $values
     */
    private function record(string $event, \Illuminate\Support\Collection $before, ?array $values): void
    {
        if ($before->isEmpty() || !$this->isAMassStatement()) {
            return;
        }

        if ($before->count() > self::MAX_ROWS) {
            $this->write($event, null, $values ?? [], [], null, ['rows' => 'more than ' . self::MAX_ROWS]);

            return;
        }

        foreach ($before as $model) {
            $this->write(
                $event,
                AuditTrail::summarise($values === null ? $model->getAttributes() : array_intersect_key($model->getRawOriginal(), $values), $model->getAttributes()['type'] ?? null),
                $event === 'deleted' ? [] : ($values ?? []),
                $model->getAttributes(),
                $model->getKey(),
            );
        }
    }

    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>  $after
     * @param  array<string, mixed>|Model  $identity
     * @param  array<string, mixed>|null  $extraContext
     */
    private function write(
        string $event,
        ?array $before,
        array $after,
        array|Model $identity,
        int|string|null $key = null,
        ?array $extraContext = null,
    ): void {
        $model = $this->getModel();
        $action = AuditTrail::action($model, $event);

        if ($action === null || !$this->isAMassStatement()) {
            return;
        }

        // Name the row by what a reader recognises — `mail_config`, not id 412. The identity comes
        // from the row itself where one was read, and from the values otherwise.
        $named = $identity instanceof Model ? $identity->getAttributes() : $identity;
        $row = $model->newInstance($named, true);

        app(AuditLogger::class)->record(
            action: $action,
            subject: $key === null ? null : ['type' => get_class($model), 'id' => $key],
            before: $before === [] ? null : $before,
            after: $after === [] ? null : AuditTrail::summarise($after, $named['type'] ?? null),
            context: array_merge(AuditTrail::context($row), $extraContext ?? []) ?: null,
            country: AuditTrail::market($row),
        );
    }
}
