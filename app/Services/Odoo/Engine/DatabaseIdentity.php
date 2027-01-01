<?php

namespace App\Services\Odoo\Engine;

use App\Models\Odoo\OdooConnection;
use App\Models\Odoo\OdooDatabase;
use App\Models\SalesChannelAccount;
use App\Services\Accounting\Odoo\OdooClient;

/**
 * Which Odoo database an account leads to. Not its address and not its key, for both change while the books stay the same, and both may stay while a copy is put in their place.
 *
 * Odoo gives every database a `database.uuid` and a new one to a copy, but shows it to administrators only. Where the account may not read it, the database is known by its
 * address, its name and the second in which its first company was made: a move to another address then waits for a person.
 */
class DatabaseIdentity
{
    public const BY_UUID = 'uuid';

    public const BY_FINGERPRINT = 'fingerprint';

    public const ANOTHER = 'another_database';

    private const MINUTES_BELIEVED = 60;

    public function __construct(private readonly Line $line)
    {
    }

    public static function addressOf(SalesChannelAccount $account): string
    {
        return hash('sha256', strtolower(rtrim(trim((string) $account->setting('base_url', '')), '/')) . '|' . trim((string) $account->setting('database', '')));
    }

    /**
     * Looks at the database and ties the account to it. An account that led to another one until now is held, and nothing is read or written over it before a person says that
     * this is meant.
     *
     * @throws OdooStoppedHere when the server did not say
     */
    public function look(int $accountId): OdooDatabase
    {
        $account = SalesChannelAccount::query()->withoutGlobalScopes()->findOrFail($accountId);
        [$uuid, $fingerprint] = [$this->uuid($accountId), $this->fingerprint($account)];
        $connection = OdooConnection::query()->firstOrCreate(['account_id' => $accountId]);
        $found = array_merge($connection->found ?? [], ['address' => self::addressOf($account), 'fingerprint' => $fingerprint]);

        $known = $connection->database;
        $isSame = $known !== null && ($known->identity === $uuid || (($uuid === null || $known->basis === self::BY_FINGERPRINT) && ($connection->found['fingerprint'] ?? null) === $fingerprint));
        if ($known !== null && !$isSame) {
            $connection->update(['held_because' => self::ANOTHER, 'found' => array_merge($connection->found ?? [], ['instead' => $uuid ?? $fingerprint]), 'looked_at' => now()]);

            throw new OdooStoppedHere(self::ANOTHER);
        }
        $database = $known ?? OdooDatabase::query()->firstOrCreate(
            ['identity' => $uuid ?? $fingerprint],
            ['basis' => $uuid === null ? self::BY_FINGERPRINT : self::BY_UUID, 'name' => $account->setting('database') ?: null],
        );
        $connection->update([
            'database_id' => $database->id, 'found' => $found, 'looked_at' => now(),
            'held_because' => $connection->held_because === self::ANOTHER ? null : $connection->held_because,
        ]);

        return $database;
    }

    /** Looks again where that was longer ago, or where the address was changed since. */
    public function confirm(int $accountId): void
    {
        $connection = OdooConnection::query()->where('account_id', $accountId)->first();
        $account = SalesChannelAccount::query()->withoutGlobalScopes()->find($accountId);
        $isFresh = $account !== null && $connection?->database_id !== null && $connection->held_because === null
            && $connection->looked_at?->gt(now()->subMinutes(self::MINUTES_BELIEVED))
            && ($connection->found['address'] ?? '') === self::addressOf($account);
        if (!$isFresh) {
            $this->look($accountId);
        }
    }

    /** A person says that the account is meant to lead to another database from now on. Scopes of the old one stay with the old one. */
    public function acceptAnother(int $accountId): OdooDatabase
    {
        OdooConnection::query()->where('account_id', $accountId)->update(['database_id' => null, 'held_because' => null]);

        return $this->look($accountId);
    }

    private function uuid(int $accountId): ?string
    {
        $answer = $this->line->call($accountId, static fn (OdooClient $client, SalesChannelAccount $account) => $client->page(
            $account, 'ir.config_parameter', [['key', '=', 'database.uuid']], ['value'], limit: 1,
        ));
        if (!$answer->ok()) {
            return $answer->isRefusal() ? null : throw new OdooStoppedHere(Line::reasonOf($answer));
        }
        $uuid = trim((string) ($answer->records()[0]['value'] ?? ''));

        return $uuid === '' ? null : hash('sha256', 'uuid|' . $uuid);
    }

    private function fingerprint(SalesChannelAccount $account): string
    {
        $answer = $this->line->call((int) $account->id, static fn (OdooClient $client, SalesChannelAccount $account) => $client->page(
            $account, 'res.company', [], ['id', 'create_date'], limit: 1, context: ['active_test' => false],
        ));
        $first = $answer->ok() ? ($answer->records()[0] ?? null) : null;
        if (!is_int($first['id'] ?? null) || !is_string($first['create_date'] ?? null)) {
            throw new OdooStoppedHere($answer->ok() ? 'odoo_shows_no_company' : Line::reasonOf($answer));
        }

        return hash('sha256', 'first|' . self::addressOf($account) . '|' . $first['id'] . '|' . $first['create_date']);
    }
}
