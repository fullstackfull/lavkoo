<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\WorksOnTheDatabaseItNames;
use App\Services\Identity\CustomerColumns;
use App\Services\Identity\CustomerIdentityClaims;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Gives every e-mail address and every phone number a customer account holds to one account, for the accounts that were there before the
 * register was asked ({@see CustomerIdentityClaims}).
 *
 * Where two accounts hold one identity the OLDEST owns it. The others keep the address and the number they have and go on working; they
 * are printed by id, for a person to merge. Nothing is merged here, because joining two accounts joins two people's money.
 *
 * **A dry run unless `--write` is given.** A run that writes names its database, and on a production installation says so a second time.
 * Safe to run again, and beside a running store: an account is read again under a lock before its row is written. It changes no account, and
 * prints counts and ids; never an address or a number.
 *
 * Run it after `gcc:identity:backfill-canonical-phone --write`, which decides how a number with no country code is read.
 */
class IdentityClaimIdentitiesCommand extends Command
{
    use WorksOnTheDatabaseItNames;

    private const GROUPS_LISTED = 25;

    protected $signature = 'gcc:identity:claim-identities
        {--write : write the rows (without it nothing is written)}
        {--chunk=1000 : how many accounts are read at a time}
        {--connection= : database connection to work on (default: the application default)}
        {--expect-database= : refuse to run unless the connected database has exactly this name; --write needs it}
        {--allow-production : with --write, write although APP_ENV is production}';

    protected $description = 'Give every customer e-mail and phone number to the oldest account that holds it, and list by id the accounts '
        . 'that hold one already given. A dry run unless --write is given, and prints no address and no number';

    public function handle(CustomerIdentityClaims $claims): int
    {
        return $this->onTheDatabaseItNames(fn (): int => $this->work($claims));
    }

    private function work(CustomerIdentityClaims $claims): int
    {
        $chunk = (string) $this->option('chunk');
        $write = (bool) $this->option('write');
        $refusal = match (true) {
            preg_match('/^[1-9]\d{0,5}$/', $chunk) !== 1 => '--chunk must be a whole number of at least 1.',
            $write && app()->isProduction() && !$this->option('allow-production') => 'APP_ENV is production. Pass --allow-production as well to write here; nothing was written.',
            default => $write ? $this->refusalToWriteHere() : $this->refusalOfAnotherDatabase(),
        } ?? (Schema::hasTable(CustomerIdentityClaims::TABLE) ? null : 'There is no ' . CustomerIdentityClaims::TABLE . ' table on this connection: run the migrations first.');

        if ($refusal !== null) {
            $this->error($refusal);

            return self::FAILURE;
        }

        $this->print(found: $this->claimEach(claims: $claims, chunk: (int) $chunk, write: $write), written: $write);

        return self::SUCCESS;
    }

    /** @return array<string, array{accounts: int, owned: int, given: int, shared: array<int, list<int>>}> by kind; `shared` by the oldest account */
    private function claimEach(CustomerIdentityClaims $claims, int $chunk, bool $write): array
    {
        $found = array_fill_keys(CustomerIdentityClaims::KINDS, ['accounts' => 0, 'owned' => 0, 'given' => 0, 'shared' => []]);
        $oldest = [];

        DB::table(CustomerColumns::TABLE)->select(CustomerIdentityClaims::columns())->chunkById($chunk, function ($accounts) use ($claims, $write, &$found, &$oldest): void {
            $keys = $accounts->mapWithKeys(static fn (object $account): array => [(int) $account->id => array_map(
                static fn (array $spellings): ?string => $spellings[0] ?? null,
                CustomerIdentityClaims::keysOfAccount($account),
            )]);
            $owners = DB::table(CustomerIdentityClaims::TABLE)->whereIn('identity', $keys->flatten()->filter()->unique()->values())->pluck('user_id', 'identity');

            foreach ($keys as $accountId => $keyOfKind) {
                foreach (array_filter($keyOfKind) as $kind => $key) {
                    $found[$kind]['accounts']++;
                    $holder = $oldest[$key] ??= $accountId;

                    if ($holder !== $accountId) {
                        $found[$kind]['shared'][$holder][] = $accountId;
                    } elseif ((int) ($owners[$key] ?? 0) === $accountId) {
                        $found[$kind]['owned']++;
                    } else {
                        $found[$kind]['given'] += !$write || $claims->giveToTheOldest(accountId: $accountId, kind: $kind, key: $key) ? 1 : 0;
                    }
                }
            }
        });

        return $found;
    }

    /** @param array<string, array{accounts: int, owned: int, given: int, shared: array<int, list<int>>}> $found */
    private function print(array $found, bool $written): void
    {
        $this->line($written ? 'Written:' : 'Nothing was written. This would have been:');
        $this->table(
            ['identity', 'accounts that hold one', 'owned already', $written ? 'given' : 'would be given', 'held by an older account'],
            array_map(
                static fn (string $kind, array $of): array => [$kind, $of['accounts'], $of['owned'], $of['given'], array_sum(array_map('count', $of['shared']))],
                array_keys($found),
                $found,
            ),
        );

        foreach ($found as $kind => $of) {
            foreach (array_slice($of['shared'], 0, self::GROUPS_LISTED, true) as $holder => $others) {
                $this->line("  {$kind}: account {$holder} owns it, held as well by " . implode(', ', $others));
            }

            if (count($of['shared']) > self::GROUPS_LISTED) {
                $this->line("  {$kind}: ... and " . (count($of['shared']) - self::GROUPS_LISTED) . ' more, not listed.');
            }
        }

        $this->line(array_filter(array_column($found, 'shared')) === []
            ? 'No address and no number is held by two accounts.'
            : 'Each line is one person or one mistake, and is merged by hand. The accounts listed second keep working, and none can be added to them.');
    }
}
