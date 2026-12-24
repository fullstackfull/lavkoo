<?php

namespace App\Services\Identity;

use App\Exceptions\IdentityAlreadyHeldException;
use App\Models\User;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One account for one e-mail address and one for one phone number, held by a unique key (A2-01, A2-06).
 *
 * The rule each form asks reads the table and then writes to it, so two requests at one moment both read "nobody" and both write. A key on
 * `users` would stop that and cannot be added to a live table that already holds one duplicate. `customer_registration_claims` has the key
 * already, on the identity: every account owns one row for its address and one for its number, written in the transaction that writes the
 * account, and the second writer of either is refused by the engine.
 *
 * It is asked in the one place every write of a customer passes, the model and its builder ({@see User::save()},
 * {@see \App\Models\Builders\CustomerBuilder}), and not in each of the paths that write one. A row moves when the customer changes the
 * address or the number, and is given back when the account is closed or deleted.
 *
 * An account that was there before may hold no row. A write therefore also asks the two rules the forms ask, so it is refused by an account
 * that holds the identity without a row for it; `gcc:identity:claim-identities` gives each identity's row to the oldest account that holds
 * it. Where a row names an account that no longer holds the identity, because it changed while the switch was off, the row is taken over.
 *
 * Each kind follows the switch of its own rule, `gcc.identity.canonical_email.checked` and `gcc.identity.canonical_phone.checked`. Both ship
 * off, and then, or until the table is there, nothing is asked and nothing is written.
 */
class CustomerIdentityClaims
{
    public const TABLE = 'customer_registration_claims';

    public const EMAIL = 'email';

    public const PHONE = 'phone';

    /** Always in this order, so that two accounts being written never wait for each other's rows crosswise. */
    public const KINDS = [self::EMAIL, self::PHONE];

    /** A longer value, or one the engine's collation could take for another, is kept as its digest. */
    private const LONGEST_KEPT_AS_TYPED = 180;

    /** @var list<string> */
    private const COLUMNS = ['id', self::EMAIL, self::PHONE];

    /**
     * Saves a customer with its identities claimed, all of it or none.
     *
     * @param Closure(): bool $save
     */
    public function whileSaving(User $customer, Closure $save): bool
    {
        $values = $customer->getAttributes();
        $changed = $this->kindsThatChange(
            stored: $customer->exists ? $customer->getRawOriginal() : [],
            values: $customer->exists ? array_intersect_key($values, $customer->getDirty()) : $values,
        );

        if ($changed === []) {
            return $save();
        }

        return DB::transaction(function () use ($customer, $save, $values, $changed): bool {
            $this->refuseWhatIsTaken(kinds: $changed, values: $values, exceptId: $customer->exists ? $customer->getKey() : null);

            if (!$save()) {
                return false;
            }

            $this->claim(accountId: (int) $customer->getKey(), kinds: $changed, values: $values);

            return true;
        });
    }

    /**
     * The same for a write that makes no model: it is given the rows it is about to change.
     *
     * @param Closure(): Collection<int, object> $rows
     * @param array<string, mixed> $values
     * @param Closure(): int $update
     */
    public function whileUpdating(Closure $rows, array $values, Closure $update): int
    {
        if (array_intersect($this->kindsInForce(), array_keys($values)) === []) {
            return $update();
        }

        return DB::transaction(function () use ($rows, $values, $update): int {
            $changes = $rows()->mapWithKeys(fn (object $row): array => [(int) $row->id => $this->kindsThatChange(stored: (array) $row, values: $values)])->filter();

            foreach ($changes as $accountId => $kinds) {
                $this->refuseWhatIsTaken(kinds: $kinds, values: $values, exceptId: $accountId);
            }

            $written = $update();

            foreach ($changes as $accountId => $kinds) {
                $this->claim(accountId: $accountId, kinds: $kinds, values: $values);
            }

            return $written;
        });
    }

    /**
     * Deletes accounts and gives back what they held.
     *
     * @param Closure(): list<int> $accountIds
     */
    public function whileDeleting(Closure $accountIds, Closure $delete): mixed
    {
        if ($this->kindsInForce() === []) {
            return $delete();
        }

        return DB::transaction(function () use ($accountIds, $delete): mixed {
            $ids = $accountIds();
            $deleted = $delete();
            DB::table(self::TABLE)->whereIn('user_id', $ids)->delete();

            return $deleted;
        });
    }

    /** The key an identity is claimed under, or null when nothing was typed. */
    public static function keyOf(string $kind, mixed $value): ?string
    {
        $typed = is_scalar($value) ? trim((string) $value) : '';
        $identity = $kind === self::EMAIL
            ? (CustomerEmail::isChecked() ? CustomerEmail::canonical($typed) : null)
            : (CustomerPhone::isChecked() ? CustomerPhone::canonical($typed) : null);

        return self::asAKey(kind: $kind, identity: $identity ?? $typed);
    }

    /**
     * Whether nobody holds this identity although a row says somebody does; the row then belongs to whoever is asking, inside whose
     * transaction this runs.
     */
    public function takeOverIfNobodyHolds(string $key): bool
    {
        $row = DB::table(self::TABLE)->where('identity', $key)->sharedLock()->first();

        if ($row === null || $row->user_id === null || $this->isHeldBy(accountId: (int) $row->user_id, key: $key)) {
            return false;
        }

        DB::table(self::TABLE)->where('identity', $key)->update(['user_id' => null]);

        return true;
    }

    /**
     * Every key an account holds its address and its number under, the one spelling first.
     *
     * @return array<string, list<string>> by kind
     */
    public static function keysOfAccount(object $account): array
    {
        $identities = [
            self::EMAIL => [CustomerEmail::canonical($account->email), $account->email],
            self::PHONE => [CustomerPhone::canonicalOfAccount($account), $account->phone],
        ];
        $keys = [];

        foreach ($identities as $kind => $spellings) {
            $keys[$kind] = array_values(array_unique(array_filter(array_map(
                static fn (mixed $spelling): ?string => self::asAKey(kind: $kind, identity: trim((string) $spelling)),
                $spellings,
            ))));
        }

        return $keys;
    }

    /** @return list<string> the columns an account's keys are read from */
    public static function columns(): array
    {
        return app(CustomerColumns::class)->has(CustomerColumns::CANONICAL_PHONE) ? [...self::COLUMNS, CustomerColumns::CANONICAL_PHONE] : self::COLUMNS;
    }

    private static function asAKey(string $kind, string $identity): ?string
    {
        $identity = mb_strtolower($identity);

        if ($identity === '') {
            return null;
        }

        $isPlain = strlen($identity) <= self::LONGEST_KEPT_AS_TYPED && preg_match('/^[\x21-\x7E ]+$/', $identity) === 1;

        return $kind . ':' . ($isPlain ? $identity : 'sha256-' . hash('sha256', $identity));
    }

    /**
     * Gives one identity to one account that holds it, for the backfill, which runs whatever the switches say. A row that names an account
     * opened later, or one that no longer holds the identity, moves; a row of an older account that holds it stays.
     *
     * @return bool whether the account owns the row now
     */
    public function giveToTheOldest(int $accountId, string $kind, string $key): bool
    {
        return DB::transaction(function () use ($accountId, $kind, $key): bool {
            $account = DB::table(CustomerColumns::TABLE)->where('id', $accountId)->lockForUpdate()->first(self::columns());

            if ($account === null || (self::keysOfAccount($account)[$kind][0] ?? null) !== $key) {
                return false;
            }

            $owner = DB::table(self::TABLE)->where('identity', $key)->lockForUpdate()->value('user_id');

            if ($owner !== null && (int) $owner < $accountId && $this->isHeldBy(accountId: (int) $owner, key: $key)) {
                return false;
            }

            DB::table(self::TABLE)->upsert(['identity' => $key, 'user_id' => $accountId, 'created_at' => now()], ['identity'], ['user_id']);

            return true;
        });
    }

    /** @return list<string> */
    private function kindsInForce(): array
    {
        $checked = array_keys(array_filter([self::EMAIL => CustomerEmail::isChecked(), self::PHONE => CustomerPhone::isChecked()]));

        return $checked === [] || !Schema::hasTable(self::TABLE) ? [] : $checked;
    }

    /**
     * An address typed in other capitals, or a number typed in another way, is the same identity and changes nothing.
     *
     * @param array<string, mixed> $stored
     * @param array<string, mixed> $values
     * @return list<string>
     */
    private function kindsThatChange(array $stored, array $values): array
    {
        $written = array_filter(
            self::KINDS,
            static fn (string $kind): bool => array_key_exists($kind, $values) && ($stored === [] || $values[$kind] !== ($stored[$kind] ?? null)),
        );
        $written = $written === [] ? [] : array_intersect($this->kindsInForce(), $written);

        if ($written === []) {
            return [];
        }

        $held = $stored === [] ? [] : self::keysOfAccount((object) ($stored + [self::EMAIL => null, self::PHONE => null]));

        return array_values(array_filter(
            $written,
            static fn (string $kind): bool => self::keyOf($kind, $values[$kind]) !== ($held[$kind][0] ?? null),
        ));
    }

    /**
     * @param list<string> $kinds
     * @param array<string, mixed> $values
     */
    private function refuseWhatIsTaken(array $kinds, array $values, ?int $exceptId): void
    {
        foreach ($kinds as $kind) {
            $holder = $kind === self::EMAIL
                ? CustomerEmail::takenBy($values[$kind], exceptId: $exceptId)
                : CustomerPhone::takenBy($values[$kind], exceptId: $exceptId);

            if ($holder !== null) {
                throw new IdentityAlreadyHeldException(kind: $kind, holderId: $holder);
            }
        }
    }

    /**
     * @param list<string> $kinds
     * @param array<string, mixed> $values
     */
    private function claim(int $accountId, array $kinds, array $values): void
    {
        foreach ($kinds as $kind) {
            $key = self::keyOf($kind, $values[$kind]);

            if ($key !== null) {
                $this->claimOne(accountId: $accountId, kind: $kind, key: $key);
            }

            $this->giveBackTheOthers(accountId: $accountId, kind: $kind, keptKey: $key);
        }
    }

    /**
     * What the account held before under this kind. It is read without a lock and deleted by its id: a delete that looks for the rows of an
     * account locks the place they would stand in even where there are none, which is every account just opened, and the next account's row
     * belongs in that place. Measured on MySQL 8: four accounts opened for one number at one moment, and the engine rolled one of them back.
     */
    private function giveBackTheOthers(int $accountId, string $kind, ?string $keptKey): void
    {
        $others = DB::table(self::TABLE)
            ->where('user_id', $accountId)
            ->where('identity', 'like', $kind . ':%')
            ->when($keptKey !== null, static fn ($rows) => $rows->where('identity', '!=', $keptKey))
            ->pluck('id');

        if ($others->isNotEmpty()) {
            DB::table(self::TABLE)->whereIn('id', $others)->where('user_id', $accountId)->delete();
        }
    }

    /**
     * The row is asked for in a way that waits for its whole owner. A plain insert that is refused leaves a shared lock on the row, and two
     * writers holding one each can neither of them change it: measured, the engine then rolls one of them back.
     */
    private function claimOne(int $accountId, string $kind, string $key): void
    {
        DB::table(self::TABLE)->upsert(
            values: ['identity' => $key, 'user_id' => $accountId, 'created_at' => now()],
            uniqueBy: ['identity'],
            update: ['identity'],
        );
        $owner = DB::table(self::TABLE)->where('identity', $key)->lockForUpdate()->value('user_id');

        if ($owner !== null && (int) $owner === $accountId) {
            return;
        }

        if ($owner !== null && $this->isHeldBy(accountId: (int) $owner, key: $key)) {
            throw new IdentityAlreadyHeldException(kind: $kind, holderId: (int) $owner);
        }

        DB::table(self::TABLE)->where('identity', $key)->update(['user_id' => $accountId]);
    }

    /**
     * Asked without a lock first, because a customer who is changing this very number holds a lock on their row and waits for ours; and then
     * with one, because an account committed after this transaction began to read is not seen by a plain read.
     */
    private function isHeldBy(int $accountId, string $key): bool
    {
        $holds = static function (?object $account) use ($key): bool {
            return $account !== null && in_array($key, array_merge(...array_values(self::keysOfAccount($account))), true);
        };
        $account = DB::table(CustomerColumns::TABLE)->where('id', $accountId)->select(self::columns());

        return $holds($account->first()) || $holds($account->sharedLock()->first());
    }
}
