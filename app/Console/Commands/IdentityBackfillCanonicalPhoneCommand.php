<?php

namespace App\Console\Commands;

use App\Services\Fulfillment\Support\MarketPhone;
use App\Services\Identity\CustomerColumns;
use App\Services\Identity\CustomerPhone;
use App\Services\Identity\DuplicateIdentityReport;
use App\Services\Storefront\StorefrontMarketRows;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Fills `users.canonical_phone` for the accounts that were there before the column was (A2-06, D5).
 *
 * The model writes the column whenever a customer is saved, so this is for everybody who has not been saved since. It reads each number as
 * {@see CustomerPhone::canonical()} does, and a number with no country code in the market named here -- the default storefront without
 * `--market`, because that is where an account nobody has read yet was opened.
 *
 * **A dry run unless `--write` is given.** Either way it says how many accounts share one number, which is the figure to look at before
 * `GCC_CANONICAL_PHONE` is turned on: the switch refuses a new second account and does nothing about the ones that are there.
 *
 * Safe to run again and beside a running store: it fills only an account whose column is empty and whose number is still the one it read,
 * it changes no other column, and an account it cannot read is left empty. It prints counts, and the row ids a merge is done by; never a
 * number.
 */
class IdentityBackfillCanonicalPhoneCommand extends Command
{
    protected $signature = 'gcc:identity:backfill-canonical-phone
        {--write : fill the column (without it nothing is written)}
        {--chunk=1000 : how many accounts are read at a time}
        {--market= : the storefront a number with no country code is read as belonging to (default: the default storefront)}';

    protected $description = 'Fill the canonical phone number of the customer accounts that have none yet, and count the accounts that '
        . 'share one number. A dry run unless --write is given, and prints no number';

    public function handle(CustomerColumns $columns, DuplicateIdentityReport $duplicates, StorefrontMarketRows $markets): int
    {
        $chunk = (string) $this->option('chunk');
        if (preg_match('/^[1-9]\d{0,5}$/', $chunk) !== 1) {
            $this->error('--chunk must be a whole number of at least 1.');

            return self::FAILURE;
        }

        $market = strtoupper(trim((string) ($this->option('market') ?: $markets->defaultCountry())));
        if (MarketPhone::diallingCodeOf($market) === null) {
            $this->error('--market must name a storefront whose phone numbers the configuration describes (gcc.storefronts.phone).');

            return self::FAILURE;
        }

        if (!$columns->has(CustomerColumns::CANONICAL_PHONE)) {
            $this->error('There is no users.canonical_phone column on this connection: run the migrations first.');

            return self::FAILURE;
        }

        $write = (bool) $this->option('write');
        $this->printCounts(counts: $this->fill(market: $market, chunk: (int) $chunk, write: $write), market: $market, written: $write);
        $this->printSharedNumbers($duplicates->sharedPhoneNumbers(servedMarket: $market));

        return self::SUCCESS;
    }

    /** @return array{read: int, filled: int, unjudged: int} */
    private function fill(string $market, int $chunk, bool $write): array
    {
        $counts = ['read' => 0, 'filled' => 0, 'unjudged' => 0];

        DB::table(CustomerColumns::TABLE)
            ->select(['id', 'phone'])
            ->whereNull(CustomerColumns::CANONICAL_PHONE)
            ->whereNotNull('phone')
            ->where('phone', '<>', '')
            ->chunkById($chunk, function ($accounts) use ($market, $write, &$counts): void {
                foreach ($accounts as $account) {
                    $counts['read']++;
                    $canonical = CustomerPhone::canonical($account->phone, $market);

                    if ($canonical === null) {
                        $counts['unjudged']++;

                        continue;
                    }

                    $counts['filled'] += $write ? $this->writeTheNumber(account: $account, canonical: $canonical) : 1;
                }
            });

        return $counts;
    }

    /** Only while the account still holds the number that was read: a customer who changed it in between was read by the model. */
    private function writeTheNumber(object $account, string $canonical): int
    {
        return DB::table(CustomerColumns::TABLE)
            ->where('id', $account->id)
            ->where('phone', $account->phone)
            ->whereNull(CustomerColumns::CANONICAL_PHONE)
            ->update([CustomerColumns::CANONICAL_PHONE => $canonical]);
    }

    /** @param array{read: int, filled: int, unjudged: int} $counts */
    private function printCounts(array $counts, string $market, bool $written): void
    {
        $this->line($written
            ? "Filled, reading a number with no country code as one of {$market}:"
            : "Nothing was written. Reading a number with no country code as one of {$market}, this would have been:");
        $this->table(
            ['accounts with no canonical number yet', $written ? 'filled' : 'would be filled', 'cannot be read by any market, left empty'],
            [[$counts['read'], $counts['filled'], $counts['unjudged']]],
        );
    }

    /** @param array{groups: int, accounts: int, listed: list<list<int>>, unjudged: int} $shared */
    private function printSharedNumbers(array $shared): void
    {
        $this->line("Numbers held by more than one account: {$shared['groups']}, by {$shared['accounts']} accounts in all.");

        foreach ($shared['listed'] as $ids) {
            $this->line('  accounts ' . implode(', ', $ids));
        }

        if ($shared['groups'] > count($shared['listed'])) {
            $this->line('  ... and ' . ($shared['groups'] - count($shared['listed'])) . ' more groups, not listed.');
        }

        $this->line($shared['groups'] === 0
            ? 'GCC_CANONICAL_PHONE can be turned on without an existing account losing its own number to another.'
            : 'Each group is one person or one mistake, and is merged by hand: turning GCC_CANONICAL_PHONE on refuses the next one and '
                . 'leaves these as they are.');
    }
}
